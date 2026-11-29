<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Models\ClientInvitation;
use App\Domain\Clients\Models\Contact;
use App\Domain\Documents\Actions\AttachDocuments;
use App\Domain\Documents\Enums\DocumentArchiveStatus;
use App\Domain\Documents\Models\Document;
use App\Domain\Documents\Models\DocumentArchive;
use App\Domain\ExchangeRates\Models\ExchangeRate;
use App\Domain\Finance\Enums\TransactionType;
use App\Domain\Finance\Models\Transaction;
use App\Domain\Finance\Models\TransactionCategory;
use App\Domain\Identity\Models\User;
use App\Domain\Invoicing\Enums\InvoiceEmailState;
use App\Domain\Invoicing\Enums\InvoiceItemOrigin;
use App\Domain\Invoicing\Enums\InvoiceKind;
use App\Domain\Invoicing\Enums\InvoiceState;
use App\Domain\Invoicing\Enums\PaymentConfirmationState;
use App\Domain\Invoicing\Enums\PaymentMethod;
use App\Domain\Invoicing\Models\CashReceipt;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Invoicing\Models\InvoiceAdmin;
use App\Domain\Invoicing\Models\InvoiceEmail;
use App\Domain\Invoicing\Models\InvoiceItem;
use App\Domain\Invoicing\Models\InvoiceItemSource;
use App\Domain\Invoicing\Models\InvoicePayment;
use App\Domain\Invoicing\Models\PaymentConfirmation;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Models\IncidentAction;
use App\Domain\Knowledge\Models\IncidentCause;
use App\Domain\Knowledge\Models\IncidentFollowUp;
use App\Domain\Knowledge\Models\IncidentTimelineEntry;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleImage;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Knowledge\Models\KnowledgeArticleVersionImage;
use App\Domain\Knowledge\Models\KnowledgeFolder;
use App\Domain\Knowledge\Models\KnowledgeVersionRedaction;
use App\Domain\Knowledge\Models\RetrospectiveTimeOverview;
use App\Domain\Payments\Enums\CardPaymentReason;
use App\Domain\Payments\Enums\CardPaymentResolution;
use App\Domain\Payments\Enums\CardPaymentType;
use App\Domain\Payments\Enums\PaymentLinkState;
use App\Domain\Payments\Models\CardPayment;
use App\Domain\Payments\Models\PaymentLink;
use App\Domain\Projects\Enums\BillingType;
use App\Domain\Projects\Enums\ProjectStatus;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\ProjectBilling;
use App\Domain\Reports\Enums\ReportExportFormat;
use App\Domain\Reports\Enums\ReportExportStatus;
use App\Domain\Reports\Models\ReportExport;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Activity;
use App\Domain\Shared\Models\Media;
use App\Domain\Shared\Models\SettingsProperty;
use App\Domain\Shared\Models\Tag;
use App\Domain\Shared\Models\WebhookCall;
use App\Domain\Shared\Money\Money;
use App\Domain\Shared\Sequences\SequenceAllocator;
use App\Domain\Shared\Tags\TagType;
use App\Domain\Signal\Models\SignalDayOverride;
use App\Domain\Signal\Models\SignalDeepWorkDay;
use App\Domain\Signal\Models\SignalRecurringTask;
use App\Domain\Signal\Models\SignalSetting;
use App\Domain\Signal\Models\SignalTask;
use App\Domain\Signal\Models\SignalWeeklyGoal;
use App\Domain\Signal\Models\SignalWeeklyRecap;
use App\Domain\Tasks\Actions\AddTaskComment;
use App\Domain\Tasks\Actions\CreateTask;
use App\Domain\Tasks\Enums\TaskBillingType;
use App\Domain\Tasks\Models\Task;
use App\Domain\Tasks\Models\TaskBilling;
use App\Domain\Tasks\Models\TaskChecklistItem;
use App\Domain\Tasks\Models\TaskComment;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Domain\TimeTracking\Support\TimerClock;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\Probes\PackageProbe;

/**
 * One fixture line per PartnerIsolated model (D-04).
 *
 * Each fixture creates one row that carries the given canary string, for the
 * given client where the model has a notion of one. The registry test fails
 * when a PartnerIsolated model has no line, and the route walk and the registry
 * test search every Partner-visible surface for the canary of the other client.
 *
 * Later phases add one line per new PartnerIsolated model (D-04). A model that
 * is closed to Partners (DeniesPartners) carries the canary in a name, payload
 * or description field, which must stay invisible to every Partner anyway.
 */
final class CanaryRegistry
{
    private static ?PackageProbe $host = null;

    private static ?User $plannerOwner = null;

    /** @var array<string, string> canary => its own Monday */
    private static array $signalMondays = [];

    /**
     * The one Admin that owns every Signal fixture row of the current test. The owner scope limits even
     * the Admin to the own rows, so all Signal rows of one test must belong to one Admin, and a test that
     * wants to see them must act as this Admin. Memoised, and reset by prepare() and cleanup() because the
     * test transaction rolls the user back after every test.
     */
    public static function plannerOwner(): User
    {
        return self::$plannerOwner ??= Canary::admin();
    }

    /**
     * A Monday of the canary: the next unused one, counted from a fixed base, so the same canary has the
     * same Monday in every Signal fixture and two canaries never share a day or a week (the unique keys
     * of a day or a week would collide otherwise).
     */
    private static function signalMonday(string $canary): string
    {
        return self::$signalMondays[$canary] ??= CarbonImmutable::parse('2020-01-06')->addWeeks(count(self::$signalMondays))->toDateString();
    }

    /**
     * The Stripe id of the canary payment link, assembled at runtime so no line looks like a real Stripe value.
     */
    private static function stripeLinkId(string $canary): string
    {
        return implode('_', ['plink', $canary]);
    }

    /**
     * The Stripe event id of the canary card payment record, assembled at runtime like the link id.
     */
    private static function stripeEventId(string $canary): string
    {
        return implode('_', ['evt', $canary]);
    }

    /**
     * The id of version 1 of the canary knowledge article (found by title, as the redaction fixture does).
     */
    private static function canaryVersionId(string $canary): string
    {
        return (string) app(PartnerContext::class)->runAsSystem(
            static fn (): mixed => KnowledgeArticleVersion::query()->where('title', $canary)->firstOrFail()->getKey(),
        );
    }

    /**
     * The title of the canary article of one kind (Phase 21, D-19). The general article keeps the bare canary, so
     * every existing lookup by exact title still finds it; every other kind has a title of its own, so no two
     * kinds share one and a lookup by kind plus title is unambiguous.
     */
    public static function articleTitle(ArticleKind $kind, string $canary): string
    {
        return match ($kind) {
            ArticleKind::General => $canary,
            ArticleKind::Incident => $canary.' incident',
            ArticleKind::IncidentPage => $canary.' page',
            ArticleKind::Retrospective => $canary.' retrospective',
        };
    }

    /**
     * The title of one of the four extra general canary articles of a client (Phase 23, D-19): the canary, a space and
     * the state, so no two states share a title and a lookup by exact title is unambiguous. The states are `unshared`,
     * `sensitive`, `archived` and `hidden_project` (written as hidden project). The general canary article itself keeps
     * the bare canary (articleTitle()), so every exact-title lookup of it still finds one row. The body of each of these
     * articles equals its title, so no needle of a state is shared with another state or with the shared article.
     */
    public static function articleStateTitle(string $state, string $canary): string
    {
        return $canary.' '.str_replace('_', ' ', $state);
    }

    /**
     * The file name of the canary image bound to one non-shared article (Phase 23, D-19): the canary, a hyphen, the
     * label and `.png`. The label is one of unshared, sensitive, archived, hidden_project, incident, page and
     * retrospective. The image of the shared general canary article keeps the plain name `canary.png`.
     */
    public static function stateImageName(string $label, string $canary): string
    {
        return $canary.'-'.$label.'.png';
    }

    /**
     * The id of the canary article of one kind, found by kind and the title of articleTitle() in a system run (the
     * article fixture runs before every fixture that needs it).
     */
    public static function canaryArticleId(ArticleKind $kind, string $canary): string
    {
        return (string) app(PartnerContext::class)->runAsSystem(
            static fn (): mixed => KnowledgeArticle::query()
                ->where('kind', $kind->value)
                ->where('title', self::articleTitle($kind, $canary))
                ->firstOrFail()
                ->getKey(),
        );
    }

    /**
     * The strings the Admin must find in the visible rows of a model for one canary: the canary itself
     * for every model that stores text; the Monday of the canary for the models that have a date but
     * no text column (the two Signal day models and the exchange rate); the id of the planner owner for the
     * settings (one row per user, no text column); the id of the canary version for the redaction record
     * (it holds the length of the reason, never a text), and the same for the reference row of an image (it holds
     * ids only). The image row keeps the canary in its file name. The time overview of a retrospective has no
     * text column (whole seconds only), so its needle is the id of the canary retrospective.
     *
     * @param  class-string  $model
     * @return list<string>
     */
    public static function needles(string $model, string $canary): array
    {
        return match ($model) {
            SignalDeepWorkDay::class, SignalDayOverride::class, ExchangeRate::class => [self::signalMonday($canary)],
            PaymentLink::class => [self::stripeLinkId($canary)],
            CardPayment::class => [self::stripeEventId($canary), $canary],
            SignalSetting::class => [(string) self::plannerOwner()->getKey()],
            KnowledgeVersionRedaction::class, KnowledgeArticleVersionImage::class => [self::canaryVersionId($canary)],
            RetrospectiveTimeOverview::class => [self::canaryArticleId(ArticleKind::Retrospective, $canary)],
            default => [$canary],
        };
    }

    /**
     * Creates what the fixtures need inside the test transaction: the canary
     * table, a fake media disk and the probe host for media and activity.
     * Pair every call with cleanup() in afterEach.
     */
    public static function prepare(): void
    {
        self::$plannerOwner = null;
        self::$signalMondays = [];

        Canary::createTable();
        config(['media-library.disk_name' => 'local']);
        Storage::fake('local');

        self::$host = app(PartnerContext::class)->runAsSystem(static fn (): PackageProbe => PackageProbe::provision());
    }

    public static function cleanup(): void
    {
        self::$host = null;
        self::$plannerOwner = null;
        self::$signalMondays = [];
        PackageProbe::restoreMorphMap();
    }

    /**
     * @return array<class-string, Closure(string $clientId, string $canary): void>
     */
    public static function fixtures(): array
    {
        return [
            CanaryRecord::class => static function (string $clientId, string $canary): void {
                Canary::record($clientId, $canary);
            },

            // The client id is the identity every other fixture hangs off, so the
            // fixture writes the canary into the name of the existing client row.
            Client::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($clientId, $canary): void {
                    Client::query()->whereKey($clientId)->firstOrFail()->forceFill(['name' => $canary])->save();
                });
            },

            // The canary is the name of the contact, so a Partner reading any contact
            // field would be caught; the e-mail is a fictional example.com address.
            Contact::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($clientId, $canary): void {
                    $client = Client::query()->whereKey($clientId)->firstOrFail();

                    $client->contacts()->create(['name' => $canary, 'email' => exampleEmail(), 'is_billing' => true]);
                });
            },

            // The canary is the invitee's name, so a Partner reading any invitation
            // field would be caught. The token hash is that of a random token.
            ClientInvitation::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($clientId, $canary): void {
                    $invitation = new ClientInvitation(['name' => $canary, 'email' => exampleEmail()]);
                    $invitation->forceFill([
                        'client_id' => $clientId,
                        'token_hash' => hash('sha256', bin2hex(random_bytes(32))),
                        'expires_at' => now()->addDays(7),
                        'last_sent_at' => now(),
                    ])->save();
                });
            },

            // One client-visible project per client, directly after the Client
            // fixture so later fixtures (tags, project billing) can find it.
            Project::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($clientId, $canary): void {
                    $project = new Project(['name' => $canary, 'key' => Canary::projectKey(), 'client_visible' => true]);
                    $project->forceFill(['client_id' => $clientId])->save();
                });
            },

            // The Admin-only billing row of the canary project of that client (found
            // by name; the Project fixture runs before this one). The canary sits in
            // the internal note, so a Partner reading it would be caught.
            ProjectBilling::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($clientId, $canary): void {
                    $client = Client::query()->whereKey($clientId)->firstOrFail();
                    $project = Project::query()->where('client_id', $clientId)->where('name', $canary)->firstOrFail();

                    $project->billing()->create([
                        'billing_type' => BillingType::Hourly,
                        'hourly_rate' => Money::ofMinor(85000, $client->currency),
                        'internal_note' => $canary,
                    ]);
                });
            },

            // One task in the canary project of that client (found by name; the Project
            // fixture runs before this one), created through the real Action by an
            // Admin. The canary is the title, so a Partner reading it would be caught. The task is in
            // status in_review (Phase 8, UI-SPEC Access contract), so every test that renders the Partner dashboard
            // exercises the "Ke kontrole" highlight path of the open tasks widget.
            Task::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($clientId, $canary): void {
                    $project = Project::query()->where('client_id', $clientId)->where('name', $canary)->firstOrFail();

                    app(CreateTask::class)->handle(Canary::admin(), $project, ['title' => $canary, 'status' => ProjectStatus::InReview->value]);
                });
            },

            // One checklist item on the canary task of that client (found by its project
            // name; the Task fixture runs before this one). The canary is the item text,
            // so a Partner reading it would be caught.
            TaskChecklistItem::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($clientId, $canary): void {
                    $project = Project::query()->where('client_id', $clientId)->where('name', $canary)->firstOrFail();
                    $task = Task::query()->where('project_id', $project->getKey())->firstOrFail();

                    $task->checklistItems()->create(['text' => $canary, 'position' => 1]);
                });
            },

            // The Admin-only billing row of the canary task of that client (found by its
            // project name; the Task fixture runs before this one). The canary sits in the
            // internal note, so a Partner reading any billing field would be caught.
            TaskBilling::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($clientId, $canary): void {
                    $client = Client::query()->whereKey($clientId)->firstOrFail();
                    $project = Project::query()->where('client_id', $clientId)->where('name', $canary)->firstOrFail();
                    $task = Task::query()->where('project_id', $project->getKey())->firstOrFail();

                    $task->billing()->create([
                        'billing_type' => TaskBillingType::Hourly,
                        'hourly_rate' => Money::ofMinor(95000, $client->currency),
                        'internal_note' => $canary,
                    ]);
                });
            },

            // Two comments on the canary task of that client (found by its project name; the
            // Task fixture runs before this one): a visible one and an internal twin, both
            // carrying the canary. A Partner must read exactly the visible one, so the
            // exact-one-row check fails if the internal comment is ever returned.
            TaskComment::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($clientId, $canary): void {
                    $project = Project::query()->where('client_id', $clientId)->where('name', $canary)->firstOrFail();
                    $task = Task::query()->where('project_id', $project->getKey())->firstOrFail();
                    $admin = Canary::admin();

                    app(AddTaskComment::class)->handle($admin, $task, '<p>'.$canary.'</p>');
                    app(AddTaskComment::class)->handle($admin, $task, '<p>'.$canary.'</p>', internal: true);
                });
            },

            // Five files that all carry the canary in their name. The visible file of the canary project of
            // that client (found by name; the Project and TaskComment fixtures run before this one) is attached
            // through the real Action by an Admin. It has four hidden twins that a Partner must never read: a
            // hidden file of the same project, a file of the internal canary comment flagged visible by a system
            // forceFill (the CHECK allows it, only the scope drops it), a client-owned file and an unattached
            // file. The exact-one-row check fails if any twin is ever returned.
            Document::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($clientId, $canary): void {
                    $project = Project::query()->where('client_id', $clientId)->where('name', $canary)->firstOrFail();
                    $task = Task::query()->where('project_id', $project->getKey())->firstOrFail();
                    $internalComment = TaskComment::query()->where('task_id', $task->getKey())->where('is_internal', true)->firstOrFail();
                    $admin = Canary::admin();
                    $attach = app(AttachDocuments::class);
                    $file = static fn (string $suffix) => DocumentFixtures::upload($canary.$suffix.'.txt', 'Fictional file content '.$canary.$suffix);

                    $attach->handle($admin, $project, [$file('')]);
                    $attach->handle($admin, $project, [$file('-hidden')], visibleToClient: false);

                    $attach->handle($admin, $internalComment, [$file('-internal')])
                        ->each(static fn (Document $document) => $document->forceFill(['visible_to_client' => true])->save());

                    $attach->handle($admin, Client::query()->whereKey($clientId)->firstOrFail(), [$file('-client')]);
                    $attach->handle($admin, null, [$file('-unattached')]);
                });
            },

            // One finished time entry of the Admin on the canary project and canary task of
            // that client (found by the project name; the Task fixture runs before this
            // one). The canary is the description, so a Partner reading any entry would be
            // caught: measured time is closed to Partners.
            TimeEntry::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($clientId, $canary): void {
                    $project = Project::query()->where('client_id', $clientId)->where('name', $canary)->firstOrFail();
                    $task = Task::query()->where('project_id', $project->getKey())->firstOrFail();

                    (new TimeEntry(['description' => $canary]))->forceFill([
                        'user_id' => Canary::admin()->getKey(),
                        'client_id' => $clientId,
                        'project_id' => $project->getKey(),
                        'task_id' => $task->getKey(),
                        'started_at' => TimerClock::now()->subHours(2),
                        'ended_at' => TimerClock::now()->subHour(),
                    ])->save();
                });
            },

            // A billing document is Partner-readable once issued, so the fixture writes one issued invoice that
            // carries the canary in the printed note and a draft twin with the same canary. A Partner must read
            // exactly the issued one: the exact-one-row check fails if the draft is ever returned. Both rows are
            // written in the system context with forceFill, the way the Actions write them.
            Invoice::class => static function (string $clientId, string $canary): void {
                self::invoiceDocuments($clientId, $canary);
            },

            // The lines follow their document: the same two documents carry one line each with the canary in
            // the description (the lines go in while the document is a draft, an issued one accepts none). A
            // Partner must read exactly the line of the issued document, never the one of the draft twin.
            InvoiceItem::class => static function (string $clientId, string $canary): void {
                self::invoiceDocuments($clientId, $canary);
            },

            // The Admin-only half of the issued document: the internal note carries the canary, and a Partner must
            // read no row of it, even though the issued invoice itself is the Partner's own (IN-09). The rows are
            // written by the same idempotent helper as the documents, because the Admin-only row and the line
            // source go in while the document is a draft.
            InvoiceAdmin::class => static function (string $clientId, string $canary): void {
                self::invoiceDocuments($clientId, $canary);
            },

            // The generation source of the printed line: the canary sits in the conversion snapshot, and the
            // project is the canary project of the client when the Project fixture ran before.
            InvoiceItemSource::class => static function (string $clientId, string $canary): void {
                self::invoiceDocuments($clientId, $canary);
            },

            // One payment of the issued document; the canary is its note.
            InvoicePayment::class => static function (string $clientId, string $canary): void {
                self::invoiceDocuments($clientId, $canary);
            },

            // The payment link of the issued document; its Stripe id (built from the canary) is what a Partner must
            // never read, and the Admin must find.
            PaymentLink::class => static function (string $clientId, string $canary): void {
                self::invoiceDocuments($clientId, $canary);
            },

            // The record of a Stripe payment that could not be matched, resolved with a note: the Stripe event id (built
            // from the canary) and the note (the canary itself) are what a Partner must never read.
            CardPayment::class => static function (string $clientId, string $canary): void {
                self::invoiceDocuments($clientId, $canary);
            },

            // One queued e-mail of the issued document; the canary is its subject.
            InvoiceEmail::class => static function (string $clientId, string $canary): void {
                self::invoiceDocuments($clientId, $canary);
            },

            // One sent confirmation of the canary payment; the canary is part of its recipient.
            PaymentConfirmation::class => static function (string $clientId, string $canary): void {
                self::invoiceDocuments($clientId, $canary);
            },

            // The cash receipt of the canary payment; the canary is its purpose (the printed text a Partner reads for the
            // own client only).
            CashReceipt::class => static function (string $clientId, string $canary): void {
                self::invoiceDocuments($clientId, $canary);
            },

            // A CNB rate row has no text and no client: the canary is the published day (the Monday of the
            // canary), under a fictional currency code, so two canaries never collide on the unique key of a
            // currency and day. A Partner reading any rate would be caught by that day.
            ExchangeRate::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($canary): void {
                    $now = TimerClock::now();

                    ExchangeRate::query()->insert([
                        'rate_date' => self::signalMonday($canary),
                        'currency' => 'XTS',
                        'unit_amount' => 1,
                        'rate' => '1.5',
                        'fetched_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                });
            },

            // A finance category is Admin-only. The canary is the name of a root expense category (unique per
            // type, so two canaries never collide); a Partner reading any category would be caught by it.
            TransactionCategory::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($canary): void {
                    (new TransactionCategory(['name' => $canary]))->forceFill([
                        'type' => TransactionType::Expense,
                        'depth' => 0,
                    ])->save();
                });
            },

            // A finance transaction is Admin-only. The canary is the counterparty and the description of an
            // expense in the seeded "Software" category, tied to the client of the canary and booked in CZK
            // (identity), written in the system context; a Partner reading any transaction would be caught.
            Transaction::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($clientId, $canary): void {
                    $category = TransactionCategory::query()
                        ->where('type', TransactionType::Expense->value)
                        ->whereNull('parent_id')
                        ->where('name', 'Software')
                        ->sole();

                    (new Transaction(['counterparty' => $canary, 'description' => $canary]))->forceFill([
                        'type' => TransactionType::Expense,
                        'transaction_date' => '2026-10-14',
                        'category_id' => $category->getKey(),
                        'amount' => Money::ofMinor(123450, 'CZK'),
                        'czk_minor' => 123450,
                        'czk_source' => 'identity',
                        'client_id' => $clientId,
                    ])->save();
                });
            },

            // A ZIP archive request belongs to one Admin and is closed to Partners (OwnedByUser + DeniesPartners).
            // The canary is the summary; the row is a finished one with one fictional document id and a fictional
            // path (no object is needed for the scope proof), written in the system context for the one planner
            // owner, because the owner scope limits even an Admin.
            DocumentArchive::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($canary): void {
                    $now = TimerClock::now();

                    (new DocumentArchive(['summary' => $canary, 'document_ids' => [(string) Str::uuid()], 'document_count' => 1, 'total_bytes' => 1024]))
                        ->forceFill([
                            'user_id' => self::plannerOwner()->getKey(),
                            'status' => DocumentArchiveStatus::Ready,
                            'path' => 'document-archives/'.Str::uuid().'.zip',
                            'completed_at' => $now,
                            'expires_at' => $now->addDays(7),
                        ])->save();
                });
            },

            // An export request belongs to one Admin and is closed to Partners (OwnedByUser + DeniesPartners).
            // The canary is the summary ("Zadání"); the row is a finished one with a fictional path, written in
            // the system context for the one planner owner, because the owner scope limits even an Admin.
            ReportExport::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($canary): void {
                    $now = TimerClock::now();

                    (new ReportExport(['format' => ReportExportFormat::Csv, 'summary' => $canary, 'filters' => ['from' => '2020-01-06', 'to' => '2020-01-12']]))
                        ->forceFill([
                            'user_id' => self::plannerOwner()->getKey(),
                            'status' => ReportExportStatus::Ready,
                            'path' => 'report-exports/'.Str::uuid().'.csv',
                            'row_count' => 3,
                            'completed_at' => $now,
                            'expires_at' => $now->addDays(7),
                        ])->save();
                });
            },

            // The planner "Signal" belongs to one Admin and is closed to Partners (OwnedByUser +
            // DeniesPartners). Each fixture writes one row of the Admin that carries the canary in a
            // title or a text field, so a Partner reading any of them would be caught. All rows belong to
            // plannerOwner(), because the owner scope limits even an Admin to the own rows. The day or
            // week is the Monday of the canary, so the two clients of one test never collide on the
            // unique keys of a day or a week.
            SignalTask::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($canary): void {
                    (new SignalTask(['title' => $canary, 'for_date' => self::signalMonday($canary), 'category' => 'main']))
                        ->forceFill(['user_id' => self::plannerOwner()->getKey()])->save();
                });
            },

            SignalRecurringTask::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($canary): void {
                    (new SignalRecurringTask(['title' => $canary, 'category' => 'main', 'weekdays' => [0]]))
                        ->forceFill(['user_id' => self::plannerOwner()->getKey()])->save();
                });
            },

            SignalSetting::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function (): void {
                    if (! SignalSetting::query()->where('user_id', self::plannerOwner()->getKey())->exists()) {
                        (new SignalSetting(['deep_work_weekday_blocks' => 4, 'deep_work_weekend_blocks' => 1]))
                            ->forceFill(['user_id' => self::plannerOwner()->getKey()])->save();
                    }
                });
            },

            SignalDeepWorkDay::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($canary): void {
                    (new SignalDeepWorkDay(['for_date' => self::signalMonday($canary), 'planned' => 3, 'completed' => 1]))
                        ->forceFill(['user_id' => self::plannerOwner()->getKey()])->save();
                });
            },

            SignalDayOverride::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($canary): void {
                    (new SignalDayOverride(['for_date' => self::signalMonday($canary)]))
                        ->forceFill(['user_id' => self::plannerOwner()->getKey()])->save();
                });
            },

            SignalWeeklyGoal::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($canary): void {
                    (new SignalWeeklyGoal(['week_start' => self::signalMonday($canary), 'title' => $canary, 'position' => 1]))
                        ->forceFill(['user_id' => self::plannerOwner()->getKey()])->save();
                });
            },

            SignalWeeklyRecap::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($canary): void {
                    (new SignalWeeklyRecap(['week_start' => self::signalMonday($canary), 'what_went_well' => $canary, 'what_to_change' => $canary]))
                        ->forceFill(['user_id' => self::plannerOwner()->getKey()])->save();
                });
            },

            // The canary sits in the title and body of the article, the title and body of its first version and the
            // name of a root folder. The general canary article of each client is shared with that client
            // (client_visible, Phase 23): it is the one Partner-visible article of its client, and the image fixture
            // below binds the one Partner-visible image to it. Every other row is one visibility state a Partner must
            // never reach (D-19), and each stays hidden for a reason of its own:
            //   - unshared: a general article of the client with the share flag off;
            //   - sensitive: a general article of the client, sensitive and so never shared;
            //   - archived: shared, but archived (deleted_at set), so no Partner scope lets it through;
            //   - hidden_project: shared, but linked to a project of the client that is not client-visible;
            //   - the incident hub, its sub-page and the retrospective: unshared, because the CHECK allows sharing for
            //     kind general only.
            // The version and folder canaries stay deny-all to a Partner. The four general states are written after the
            // existing rows, with articleStateTitle() titles and the title as body, so every lookup by exact title or by
            // the bare canary keeps finding the same row.
            KnowledgeArticle::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($clientId, $canary): void {
                    (new KnowledgeArticle)->forceFill([
                        'kind' => ArticleKind::General,
                        'title' => $canary,
                        'body_md' => $canary,
                        'client_id' => $clientId,
                        'client_visible' => true,
                        'version_no' => 1,
                        'edited_at' => now(),
                    ])->save();

                    // The three other kinds of Phase 21, each with a title of its own (articleTitle()), so the
                    // lookups of the general canary by exact title keep finding the general article only. The
                    // incident hub takes its number from the gap-free series inside one transaction, like the
                    // production create path; its overview sub-page carries no client and no project; the
                    // retrospective belongs to the canary project of the client (found by client and name).
                    DB::transaction(static function () use ($clientId, $canary): void {
                        $hub = (new KnowledgeArticle)->forceFill([
                            'kind' => ArticleKind::Incident,
                            'title' => self::articleTitle(ArticleKind::Incident, $canary),
                            'body_md' => $canary,
                            'client_id' => $clientId,
                            'version_no' => 1,
                            'edited_at' => now(),
                            'incident_number' => app(SequenceAllocator::class)->next('incident:all'),
                            'occurred_at' => now(),
                            'occurred_timezone' => 'Europe/Prague',
                            'severity' => 'sev3',
                            'incident_status' => 'open',
                            'affected_system' => $canary,
                        ]);
                        $hub->save();

                        (new KnowledgeArticle)->forceFill([
                            'kind' => ArticleKind::IncidentPage,
                            'title' => self::articleTitle(ArticleKind::IncidentPage, $canary),
                            'body_md' => $canary,
                            'version_no' => 1,
                            'edited_at' => now(),
                            'parent_id' => $hub->getKey(),
                            'parent_kind' => 'incident',
                            'page_type' => 'overview',
                        ])->save();
                    });

                    $project = Project::query()->where('client_id', $clientId)->where('name', $canary)->firstOrFail();

                    (new KnowledgeArticle)->forceFill([
                        'kind' => ArticleKind::Retrospective,
                        'title' => self::articleTitle(ArticleKind::Retrospective, $canary),
                        'body_md' => $canary,
                        'client_id' => $clientId,
                        'project_id' => $project->getKey(),
                        'version_no' => 1,
                        'edited_at' => now(),
                    ])->save();

                    // The project of the hidden_project state, in the style of the Project fixture but not
                    // client-visible, so a Partner of the client cannot see it or an article linked to it.
                    $hiddenProject = new Project([
                        'name' => self::articleStateTitle('hidden_project', $canary),
                        'key' => Canary::projectKey(),
                        'client_visible' => false,
                    ]);
                    $hiddenProject->forceFill(['client_id' => $clientId])->save();

                    $states = [
                        'unshared' => ['client_visible' => false, 'sensitive' => false],
                        'sensitive' => ['client_visible' => false, 'sensitive' => true],
                        'archived' => ['client_visible' => true, 'sensitive' => false],
                        'hidden_project' => ['client_visible' => true, 'sensitive' => false, 'project_id' => $hiddenProject->getKey()],
                    ];

                    foreach ($states as $state => $attributes) {
                        $title = self::articleStateTitle($state, $canary);

                        $article = (new KnowledgeArticle)->forceFill([
                            'kind' => ArticleKind::General,
                            'title' => $title,
                            'body_md' => $title,
                            'client_id' => $clientId,
                            'version_no' => 1,
                            'edited_at' => now(),
                            ...$attributes,
                        ]);
                        $article->save();

                        if ($state === 'archived') {
                            $article->delete();
                        }
                    }
                });
            },

            // Version 1 of the canary article (found by title; the article fixture runs before this one, like
            // TaskBilling after Task). The author is the one planner owner, so the fixture adds no second Admin.
            // The incident hub, its sub-page and the retrospective get a version 1 of their own, with the title of
            // the article (articleTitle()), so canaryVersionId() (title equal to the canary) still finds the
            // version of the general article only.
            KnowledgeArticleVersion::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($canary): void {
                    $article = KnowledgeArticle::query()->where('title', $canary)->firstOrFail();

                    (new KnowledgeArticleVersion)->forceFill([
                        'article_id' => $article->getKey(),
                        'version_no' => 1,
                        'title' => $canary,
                        'body_md' => $canary,
                        'author_id' => self::plannerOwner()->getKey(),
                    ])->save();

                    foreach ([ArticleKind::Incident, ArticleKind::IncidentPage, ArticleKind::Retrospective] as $kind) {
                        (new KnowledgeArticleVersion)->forceFill([
                            'article_id' => self::canaryArticleId($kind, $canary),
                            'version_no' => 1,
                            'title' => self::articleTitle($kind, $canary),
                            'body_md' => $canary,
                            'author_id' => self::plannerOwner()->getKey(),
                        ])->save();
                    }
                });
            },

            KnowledgeFolder::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($canary): void {
                    (new KnowledgeFolder)->forceFill(['name' => $canary])->save();
                });
            },

            // The redaction record of version 1 of the canary article (found by title; the version fixture runs
            // before this one). The row holds no reason text (OD-1), so the canary cannot sit in a column: the
            // needle is the id of that version (see needles()), found in any Admin or leaked row.
            KnowledgeVersionRedaction::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($canary): void {
                    $version = KnowledgeArticleVersion::query()->where('title', $canary)->firstOrFail();

                    (new KnowledgeVersionRedaction)->forceFill([
                        'version_id' => $version->getKey(),
                        'actor_id' => self::plannerOwner()->getKey(),
                        'scope' => 'whole',
                        'reason_length' => 12,
                    ])->save();
                });
            },

            // A bound image of the canary article (found by title; the article fixture runs before this one), so it
            // is the one Partner-visible image of its client (images follow the article, D-11). The canary sits in
            // the file name, the only text column; no object is stored here, because no test of the canary harness
            // reads the bytes (the route walk puts one in place). The uploader is the one planner owner. Every other
            // knowledge canary of the client (the unshared, sensitive, archived and hidden-project general articles, the
            // incident hub, its sub-page and the retrospective) gets one image of its own, named by stateImageName(), and
            // each of them is hidden from a Partner for the reason of its article (D-19). The archived article is found
            // with withTrashed().
            KnowledgeArticleImage::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($canary): void {
                    $article = KnowledgeArticle::query()->where('title', $canary)->firstOrFail();

                    $bind = static function (string $articleId, string $fileName): void {
                        (new KnowledgeArticleImage)->forceFill([
                            'article_id' => $articleId,
                            'uploaded_by' => self::plannerOwner()->getKey(),
                            'file_name' => $fileName,
                            'mime_type' => 'image/png',
                            'width' => 1,
                            'height' => 1,
                            'size_bytes' => 1,
                            'sha256' => str_repeat('0', 64),
                        ])->save();
                    };

                    $bind((string) $article->getKey(), $canary.'.png');

                    foreach (['unshared', 'sensitive', 'archived', 'hidden_project'] as $state) {
                        $stateArticle = KnowledgeArticle::query()
                            ->withTrashed()
                            ->where('kind', ArticleKind::General->value)
                            ->where('title', self::articleStateTitle($state, $canary))
                            ->firstOrFail();

                        $bind((string) $stateArticle->getKey(), self::stateImageName($state, $canary));
                    }

                    foreach (['incident' => ArticleKind::Incident, 'page' => ArticleKind::IncidentPage, 'retrospective' => ArticleKind::Retrospective] as $label => $kind) {
                        $bind(self::canaryArticleId($kind, $canary), self::stateImageName($label, $canary));
                    }
                });
            },

            // The reference of version 1 of the canary article to that image (found by title and file name; the
            // version and image fixtures run before this one). The row holds ids only, so its needle is the id of
            // the version (see needles()).
            KnowledgeArticleVersionImage::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($canary): void {
                    $version = KnowledgeArticleVersion::query()->where('title', $canary)->firstOrFail();
                    $image = KnowledgeArticleImage::query()->where('file_name', $canary.'.png')->firstOrFail();

                    (new KnowledgeArticleVersionImage)->forceFill([
                        'version_id' => $version->getKey(),
                        'image_id' => $image->getKey(),
                        'article_id' => $version->article_id,
                    ])->save();
                });
            },

            // The structured parts of the canary incident hub of the client (Phase 21, D-19; found by kind and
            // title through canaryArticleId(), the article fixture runs before these). The canary sits in the only
            // free-text column of each row, so a Partner reading any of them would be caught. The kind column of
            // each table is filled by its database default.
            IncidentCause::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($canary): void {
                    (new IncidentCause)->forceFill([
                        'incident_id' => self::canaryArticleId(ArticleKind::Incident, $canary),
                        'state' => 'hypothesis',
                        'text' => $canary,
                    ])->save();
                });
            },

            IncidentTimelineEntry::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($canary): void {
                    (new IncidentTimelineEntry)->forceFill([
                        'incident_id' => self::canaryArticleId(ArticleKind::Incident, $canary),
                        'occurred_at' => now(),
                        'text' => $canary,
                    ])->save();
                });
            },

            IncidentAction::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($canary): void {
                    (new IncidentAction)->forceFill([
                        'incident_id' => self::canaryArticleId(ArticleKind::Incident, $canary),
                        'text' => $canary,
                        'taken_at' => null,
                    ])->save();
                });
            },

            IncidentFollowUp::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($canary): void {
                    (new IncidentFollowUp)->forceFill([
                        'incident_id' => self::canaryArticleId(ArticleKind::Incident, $canary),
                        'title' => $canary,
                        'status' => 'open',
                    ])->save();
                });
            },

            // The stored time overview of the canary retrospective: whole seconds only and no text column, so the
            // needle is the id of the retrospective (see needles()). All seconds are 0, which satisfies the sum
            // check; the estimate is NULL.
            RetrospectiveTimeOverview::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($canary): void {
                    (new RetrospectiveTimeOverview)->forceFill([
                        'retrospective_id' => self::canaryArticleId(ArticleKind::Retrospective, $canary),
                        'worked_seconds' => 0,
                        'billed_seconds' => 0,
                        'unbilled_seconds' => 0,
                        'non_billable_seconds' => 0,
                        'estimate_seconds' => null,
                        'computed_at' => now(),
                    ])->save();
                });
            },

            Media::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($clientId, $canary): void {
                    self::host()
                        ->addMediaFromString('Fictional file content '.$canary)
                        ->usingName($canary)
                        ->usingFileName(strtolower($canary).'.txt')
                        ->withCustomProperties(['client_id' => $clientId])
                        ->toMediaCollection('canary');
                });
            },

            // A project-type tag carrying the canary, attached to the canary
            // Project of that client (found by name; the Project fixture runs
            // before this one). A Partner sees exactly this tag of the own client
            // (D-07) and none of the other client's.
            Tag::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($clientId, $canary): void {
                    $project = Project::query()->where('client_id', $clientId)->where('name', $canary)->firstOrFail();
                    $project->attachTag($canary, TagType::Project->value);
                });
            },

            Activity::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($clientId, $canary): void {
                    activity()->performedOn(self::host())->withProperties(['client_id' => $clientId])->log($canary);
                });
            },

            WebhookCall::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($clientId, $canary): void {
                    /** @var class-string<WebhookCall> $model */
                    $model = config('webhook-client.configs.0.webhook_model');

                    $model::create([
                        'name' => 'default',
                        'url' => 'https://'.implode('.', ['example', 'com']).'/hook',
                        'payload' => ['client_id' => $clientId, 'note' => $canary],
                    ]);
                });
            },

            SettingsProperty::class => static function (string $clientId, string $canary): void {
                app(PartnerContext::class)->runAsSystem(static function () use ($clientId, $canary): void {
                    SettingsProperty::query()->create([
                        'group' => 'canary',
                        'name' => $canary,
                        'payload' => json_encode(['client_id' => $clientId, 'note' => $canary], JSON_THROW_ON_ERROR),
                    ]);
                });
            },
        ];
    }

    /**
     * Writes the fixtures of every registered model for one client.
     */
    public static function seedAll(string $clientId, string $canary): void
    {
        foreach (self::fixtures() as $fixture) {
            $fixture($clientId, $canary);
        }
    }

    /**
     * An issued invoice and a draft twin of the client, both carrying the canary in the printed note. Idempotent
     * per client and canary, so every fixture that needs the documents can call it.
     */
    private static function invoiceDocuments(string $clientId, string $canary): void
    {
        app(PartnerContext::class)->runAsSystem(static function () use ($clientId, $canary): void {
            if (Invoice::query()->where('client_id', $clientId)->where('note', $canary)->exists()) {
                return;
            }

            $draft = static fn (): Invoice => (new Invoice(['note' => $canary]))->forceFill([
                'client_id' => $clientId,
                'kind' => InvoiceKind::Invoice,
                'currency' => 'CZK',
                'language' => 'cs',
                'vat_mode' => 'non_payer',
                'subtotal_minor' => 10000,
                'vat_minor' => 0,
                'total_minor' => 10000,
            ]);

            $line = static fn (Invoice $invoice): InvoiceItem => (new InvoiceItem(['description' => $canary, 'unit' => 'h']))->forceFill([
                'invoice_id' => $invoice->getKey(),
                'position' => 1,
                'quantity' => '2.0000',
                'unit_price_minor' => 5000,
                'line_total_minor' => 10000,
            ]);

            $twin = $draft();
            $twin->save();
            $line($twin)->save();

            $issued = $draft();
            $issued->save();
            $issuedLine = $line($issued);
            $issuedLine->save();

            // The Admin-only rows go in while the document is a draft: an issued document accepts no new child row.
            $projectId = Project::query()->where('client_id', $clientId)->where('name', $canary)->value('id');
            $owner = Canary::admin()->getKey();

            (new InvoiceAdmin(['internal_note' => $canary]))->forceFill([
                'invoice_id' => $issued->getKey(),
                'internal_note_updated_at' => TimerClock::now(),
                'card_payment_enabled' => true,
                'exchange_rate' => '24.5000000000',
                'exchange_unit_amount' => 1,
                'exchange_rate_date' => '2026-10-16',
                'czk_total_minor' => 245000,
            ])->save();

            (new InvoiceItemSource)->forceFill([
                'invoice_item_id' => $issuedLine->getKey(),
                'invoice_id' => $issued->getKey(),
                'origin' => $projectId === null ? InvoiceItemOrigin::Manual : InvoiceItemOrigin::Time,
                'project_id' => $projectId,
                'source_rate_minor' => $projectId === null ? null : 150000,
                'source_rate_currency' => $projectId === null ? null : 'CZK',
                'source_seconds' => $projectId === null ? null : 7200,
                'conversion_snapshot' => ['note' => $canary],
            ])->save();

            (new InvoiceEmail)->forceFill([
                'invoice_id' => $issued->getKey(),
                'recipient' => 'jane@'.implode('.', ['example', 'com']),
                'subject' => $canary,
                'body' => 'Fictional body',
                'state' => InvoiceEmailState::Queued,
                'created_by' => $owner,
            ])->save();

            $issued->forceFill([
                'state' => InvoiceState::Issued,
                'number' => implode('', ['C', (string) random_int(100000, 999999), (string) random_int(1000, 9999)]),
                'variable_symbol' => (string) random_int(1000000, 9999999),
                'issue_date' => '2026-10-01',
                'taxable_supply_date' => '2026-10-01',
                'due_date' => '2026-10-15',
                'supplier_snapshot' => ['name' => 'Example supplier'],
                'customer_snapshot' => ['name' => 'Example customer'],
                'bank_snapshot' => ['account' => 'Example account'],
                'appearance_snapshot' => ['accent' => '#000000'],
                'issued_at' => TimerClock::now(),
            ])->save();

            $payment = (new InvoicePayment(['note' => $canary]))->forceFill([
                'invoice_id' => $issued->getKey(),
                'currency' => 'CZK',
                'amount_minor' => 4000,
                'paid_on' => '2026-10-20',
                // Cash, so that the one canary payment carries a receipt (the database guard of the receipt accepts only a
                // cash payment); no count pins the method, so the payment is switched instead of a second one added.
                'method' => PaymentMethod::Cash,
                'created_by' => $owner,
            ]);
            $payment->save();

            (new CashReceipt)->forceFill([
                'invoice_id' => $issued->getKey(),
                'client_id' => $clientId,
                'invoice_payment_id' => $payment->getKey(),
                'number' => implode('', ['PPD', (string) random_int(100000, 999999), (string) random_int(1000, 9999)]),
                'document_number' => $issued->number,
                'issued_on' => '2026-10-20',
                'received_on' => '2026-10-20',
                'amount_minor' => 4000,
                'currency' => 'CZK',
                'purpose' => $canary,
                'language' => 'cs',
                'supplier_snapshot' => ['name' => 'Example supplier'],
                'customer_snapshot' => ['name' => 'Example customer'],
                'appearance_snapshot' => ['accent' => '#000000'],
            ])->save();

            (new PaymentConfirmation)->forceFill([
                'invoice_payment_id' => $payment->getKey(),
                'invoice_id' => $issued->getKey(),
                'recipient' => implode('@', [$canary, implode('.', ['example', 'com'])]),
                'language' => 'cs',
                'remaining_minor' => 6000,
                'state' => PaymentConfirmationState::Sent,
                'attempts' => 1,
                'sent_at' => TimerClock::now(),
            ])->save();

            // The link is opened pending and activated with the Stripe references, the way the link job will.
            $link = DB::transaction(static fn (): PaymentLink => PaymentLink::open($issued, 6000, Canary::admin()));
            $link->forceFill([
                'state' => PaymentLinkState::Active,
                'stripe_link_id' => self::stripeLinkId($canary),
                'stripe_url' => implode('', ['https://buy.stripe', '.com/', $canary]),
                'activated_at' => TimerClock::now(),
            ])->save();

            // The Stripe payment that could not be matched to the document, closed by the Admin with a note.
            $record = DB::transaction(static fn (): ?CardPayment => CardPayment::recordOnce([
                'type' => CardPaymentType::Unmatched,
                'reason' => CardPaymentReason::Amount,
                'amount_minor' => 7000,
                'currency' => 'CZK',
                'offered_amount_minor' => 6000,
                'offered_currency' => 'CZK',
                'stripe_event_id' => self::stripeEventId($canary),
                'stripe_session_id' => implode('_', ['cs', 'test', $canary]),
                'stripe_payment_intent_id' => implode('_', ['pi', $canary]),
                'stripe_link_id' => self::stripeLinkId($canary),
                'invoice_id' => $issued->getKey(),
                'payment_link_id' => $link->getKey(),
                'received_at' => TimerClock::now(),
            ]));
            $record?->forceFill([
                'resolution' => CardPaymentResolution::Noted,
                'resolved_at' => TimerClock::now(),
                'resolved_by' => $owner,
                'resolution_note' => $canary,
            ])->save();
        });
    }

    private static function host(): PackageProbe
    {
        return self::$host ?? throw new \LogicException('CanaryRegistry::prepare() was not called.');
    }
}
