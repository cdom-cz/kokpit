<?php

declare(strict_types=1);

use App\Domain\Api\Models\IdempotencyKey;
use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Models\ClientInvitation;
use App\Domain\Clients\Models\Contact;
use App\Domain\Dashboard\Models\DashboardWidgetPreference;
use App\Domain\Documents\Models\Document;
use App\Domain\Documents\Models\DocumentArchive;
use App\Domain\ExchangeRates\Models\ExchangeRate;
use App\Domain\Finance\Models\Transaction;
use App\Domain\Finance\Models\TransactionCategory;
use App\Domain\Identity\Models\OAuthClient;
use App\Domain\Identity\Models\Permission;
use App\Domain\Identity\Models\PersonalAccessToken;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Invoicing\Models\CashReceipt;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Invoicing\Models\InvoiceAdmin;
use App\Domain\Invoicing\Models\InvoiceEmail;
use App\Domain\Invoicing\Models\InvoiceItem;
use App\Domain\Invoicing\Models\InvoiceItemSource;
use App\Domain\Invoicing\Models\InvoicePayment;
use App\Domain\Invoicing\Models\PaymentConfirmation;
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
use App\Domain\Payments\Models\CardPayment;
use App\Domain\Payments\Models\PaymentLink;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\ProjectBilling;
use App\Domain\Reports\Models\ReportExport;
use App\Domain\Shared\Auth\KokpitPolicy;
use App\Domain\Shared\Auth\NotPartnerScoped;
use App\Domain\Shared\Auth\PartnerIsolated;
use App\Domain\Shared\Models\Activity;
use App\Domain\Shared\Models\Media;
use App\Domain\Shared\Models\SettingsProperty;
use App\Domain\Shared\Models\Tag;
use App\Domain\Shared\Models\WebhookCall;
use App\Domain\Shared\Policies\AdminOnlyPolicy;
use App\Domain\Signal\Models\SignalDayOverride;
use App\Domain\Signal\Models\SignalDeepWorkDay;
use App\Domain\Signal\Models\SignalRecurringTask;
use App\Domain\Signal\Models\SignalSetting;
use App\Domain\Signal\Models\SignalTask;
use App\Domain\Signal\Models\SignalWeeklyGoal;
use App\Domain\Signal\Models\SignalWeeklyRecap;
use App\Domain\Tasks\Models\Task;
use App\Domain\Tasks\Models\TaskBilling;
use App\Domain\Tasks\Models\TaskChecklistItem;
use App\Domain\Tasks\Models\TaskComment;
use App\Domain\TimeTracking\Models\TimeEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Tests\Support\CanaryRecord;
use Tests\Support\ModelDeclaration;

/*
 * No model can exist without an isolation decision (D-03): it is either
 * PartnerIsolated (scoped, with a policy on KokpitPolicy) or explicitly
 * #[NotPartnerScoped] with a written reason.
 */

it('finds every model of the application, so the scan cannot pass vacuously', function (): void {
    expect(ModelDeclaration::appModels())->toEqualCanonicalizing([
        Activity::class,
        CashReceipt::class,
        Client::class,
        ClientInvitation::class,
        Contact::class,
        DashboardWidgetPreference::class,
        Document::class,
        DocumentArchive::class,
        ExchangeRate::class,
        IdempotencyKey::class,
        Invoice::class,
        InvoiceAdmin::class,
        InvoiceEmail::class,
        InvoiceItem::class,
        InvoiceItemSource::class,
        InvoicePayment::class,
        IncidentAction::class,
        IncidentCause::class,
        IncidentFollowUp::class,
        IncidentTimelineEntry::class,
        KnowledgeArticle::class,
        KnowledgeArticleImage::class,
        KnowledgeArticleVersion::class,
        KnowledgeArticleVersionImage::class,
        KnowledgeFolder::class,
        KnowledgeVersionRedaction::class,
        RetrospectiveTimeOverview::class,
        PaymentConfirmation::class,
        PaymentLink::class,
        CardPayment::class,
        Media::class,
        OAuthClient::class,
        Permission::class,
        PersonalAccessToken::class,
        Project::class,
        ProjectBilling::class,
        ReportExport::class,
        Role::class,
        SettingsProperty::class,
        Tag::class,
        Task::class,
        TaskBilling::class,
        TaskChecklistItem::class,
        TaskComment::class,
        TimeEntry::class,
        Transaction::class,
        TransactionCategory::class,
        User::class,
        WebhookCall::class,
        SignalDayOverride::class,
        SignalDeepWorkDay::class,
        SignalRecurringTask::class,
        SignalSetting::class,
        SignalTask::class,
        SignalWeeklyGoal::class,
        SignalWeeklyRecap::class,
    ]);
});

it('declares the isolation of every concrete model on the class itself', function (): void {
    $problems = [];

    foreach (ModelDeclaration::appModels() as $class) {
        $problems = [...$problems, ...ModelDeclaration::problems($class)];
    }

    expect($problems)->toBe([]);
});

it('reports a model with neither declaration, with both, and without a reason', function (): void {
    $neither = new class extends Model {};
    $both = new #[NotPartnerScoped(reason: 'authentication reads it')] class extends Model implements PartnerIsolated
    {
        public function constrainForPartner(Builder $query, string $clientId): void {}
    };
    $blank = new #[NotPartnerScoped(reason: '  ')] class extends Model {};
    $fine = new #[NotPartnerScoped(reason: 'authentication reads it')] class extends Model {};
    $inherited = new class extends User {};

    expect(ModelDeclaration::problems($neither::class))->toHaveCount(1)
        ->and(ModelDeclaration::problems($neither::class)[0])->toContain('neither')
        ->and(ModelDeclaration::problems($both::class))->toHaveCount(1)
        ->and(ModelDeclaration::problems($both::class)[0])->toContain('both')
        ->and(ModelDeclaration::problems($blank::class))->toHaveCount(1)
        ->and(ModelDeclaration::problems($blank::class)[0])->toContain('without a reason')
        ->and(ModelDeclaration::problems($fine::class))->toBe([])
        ->and(ModelDeclaration::problems($inherited::class))->toHaveCount(1);
});

it('gives every PartnerIsolated model a policy that extends KokpitPolicy', function (): void {
    $isolated = array_values(array_filter(
        [...ModelDeclaration::appModels(), CanaryRecord::class],
        static fn (string $class): bool => is_subclass_of($class, PartnerIsolated::class),
    ));

    expect($isolated)->toContain(CanaryRecord::class, Client::class, ClientInvitation::class, Contact::class, Document::class, DocumentArchive::class, Project::class, ProjectBilling::class, Task::class, TaskBilling::class, TaskChecklistItem::class, TaskComment::class, TimeEntry::class, Transaction::class, TransactionCategory::class, ExchangeRate::class, ReportExport::class, Media::class, Tag::class, Activity::class, WebhookCall::class, SettingsProperty::class, Invoice::class, InvoiceItem::class, InvoiceAdmin::class, InvoiceItemSource::class, InvoicePayment::class, InvoiceEmail::class, PaymentConfirmation::class, CashReceipt::class, PaymentLink::class, CardPayment::class, SignalDayOverride::class, SignalDeepWorkDay::class, SignalRecurringTask::class, SignalSetting::class, SignalTask::class, SignalWeeklyGoal::class, SignalWeeklyRecap::class, KnowledgeArticle::class, KnowledgeArticleVersion::class, KnowledgeFolder::class, KnowledgeVersionRedaction::class, KnowledgeArticleImage::class, KnowledgeArticleVersionImage::class, IncidentCause::class, IncidentTimelineEntry::class, IncidentAction::class, IncidentFollowUp::class, RetrospectiveTimeOverview::class);

    foreach ($isolated as $class) {
        expect(Gate::getPolicyFor($class))->toBeInstanceOf(KokpitPolicy::class, "no KokpitPolicy for {$class}");
    }
});

it('closes the five package models to Partners with the admin-only policy', function (): void {
    foreach ([Media::class, Tag::class, Activity::class, WebhookCall::class, SettingsProperty::class] as $class) {
        expect(Gate::getPolicyFor($class))->toBeInstanceOf(AdminOnlyPolicy::class);
    }
});

it('declares the five authentication models as not partner scoped, each with a reason', function (): void {
    foreach ([User::class, Role::class, Permission::class, PersonalAccessToken::class, OAuthClient::class] as $class) {
        $attributes = (new ReflectionClass($class))->getAttributes(NotPartnerScoped::class);

        expect($attributes)->toHaveCount(1)
            ->and(trim((string) $attributes[0]->getArguments()['reason']))->not->toBe('')
            ->and(is_subclass_of($class, PartnerIsolated::class))->toBeFalse();
    }
});
