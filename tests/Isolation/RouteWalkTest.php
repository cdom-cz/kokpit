<?php

declare(strict_types=1);

use App\Domain\Documents\Actions\StoreGeneratedDocument;
use App\Domain\Documents\Models\Document;
use App\Domain\Documents\Models\DocumentArchive;
use App\Domain\Documents\Support\DocumentUrl;
use App\Domain\Finance\Models\Transaction;
use App\Domain\Identity\Models\User;
use App\Domain\Invoicing\Models\CashReceipt;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Invoicing\Models\InvoiceAdmin;
use App\Domain\Invoicing\Support\CashReceiptPdfUrl;
use App\Domain\Invoicing\Support\InvoicePdfUrl;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleImage;
use App\Domain\Payments\Models\CardPayment;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Tasks\Models\Task;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Http\Controllers\KnowledgeAttachmentController;
use Filament\Facades\Filament;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\Canary;
use Tests\Support\CanaryRecord;
use Tests\Support\CanaryRegistry;
use Tests\Support\DocumentFixtures;
use Tests\Support\Filament\CanaryRecordResource;
use Tests\Support\Filament\CanaryRecordResource\Pages\ListCanaryRecords;

/*
 * D-04 route walk: Partner A requests every GET route of the panel and no response body,
 * Livewire snapshots included, may contain anything of client B. Record routes are
 * requested with a client B id (expect 403 or 404) and with a client A id (expect 200).
 */

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    CanaryRegistry::prepare();

    [$this->clientA, $this->clientB] = Canary::twoClients();
    $this->canaryA = Canary::canary('client_a');
    $this->canaryB = Canary::canary('client_b');

    CanaryRegistry::seedAll($this->clientA, $this->canaryA);
    CanaryRegistry::seedAll($this->clientB, $this->canaryB);

    $this->recordA = CanaryRecord::query()->where('secret', $this->canaryA)->withoutGlobalScopes()->firstOrFail();
    $this->recordB = CanaryRecord::query()->where('secret', $this->canaryB)->withoutGlobalScopes()->firstOrFail();

    $this->resources = walkedResourceMap($this->recordA->id, $this->recordB->id, $this->canaryA, $this->canaryB);
});

afterEach(function (): void {
    CanaryRegistry::cleanup();
});

/**
 * Every GET route of the admin panel except the guest-only authentication routes
 * (login, which redirects a signed-in user, and the logout POST).
 *
 * @return list<LaravelRoute>
 */
function walkedRoutes(): array
{
    $routes = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        $name = $route->getName() ?? '';

        if (! str_starts_with($name, 'filament.admin.') || ! in_array('GET', $route->methods(), true)) {
            continue;
        }

        if (in_array($name, ['filament.admin.auth.login', 'filament.admin.auth.logout'], true)) {
            continue;
        }

        $routes[] = $route;
    }

    usort($routes, static fn (LaravelRoute $a, LaravelRoute $b): int => strcmp((string) $a->getName(), (string) $b->getName()));

    return $routes;
}

/**
 * The URL of a walked route. A route with a {record} parameter gets the given record id; the file route
 * (a {document} parameter) gets the visible canary document of the requested side ('a' or 'b'), and the archive
 * route (an {archive} parameter) gets the canary ZIP archive of that side, both signed for the signed-in user
 * through DocumentUrl, and the invoice PDF route (an {invoice} parameter) gets the issued canary invoice of that side
 * signed through InvoicePdfUrl, and the cash receipt PDF route (a {cashReceipt} parameter) gets the canary receipt of that
 * side signed through CashReceiptPdfUrl, so that the walk reaches the controller instead of stopping at the signature
 * check, and the knowledge image route (an {attachment} parameter) gets the canary image of that side by its unsigned
 * path. Any other parameter fails the walk so that a new kind of route is looked at on purpose.
 */
function walkedUrl(LaravelRoute $route, string $recordId, string $side = 'a'): string
{
    $parameters = [];

    foreach ($route->parameterNames() as $parameter) {
        if ($parameter === 'document' && $route->getName() === DocumentUrl::ROUTE) {
            $user = auth()->user();

            if (! $user instanceof User) {
                throw new LogicException('The route walk signs the file route for the signed-in user; sign in before walking.');
            }

            return DocumentUrl::download(walkedDocument($side), $user);
        }

        if ($parameter === 'archive' && $route->getName() === DocumentUrl::ARCHIVE_ROUTE) {
            $user = auth()->user();

            if (! $user instanceof User) {
                throw new LogicException('The route walk signs the archive route for the signed-in user; sign in before walking.');
            }

            return DocumentUrl::archive(walkedArchive($side), $user);
        }

        if ($parameter === 'invoice' && $route->getName() === InvoicePdfUrl::ROUTE) {
            $user = auth()->user();

            if (! $user instanceof User) {
                throw new LogicException('The route walk signs the invoice PDF route for the signed-in user; sign in before walking.');
            }

            return InvoicePdfUrl::download(walkedInvoice($side), $user);
        }

        if ($parameter === 'cashReceipt' && $route->getName() === CashReceiptPdfUrl::ROUTE) {
            $user = auth()->user();

            if (! $user instanceof User) {
                throw new LogicException('The route walk signs the cash receipt PDF route for the signed-in user; sign in before walking.');
            }

            return CashReceiptPdfUrl::download(walkedCashReceipt($side), $user);
        }

        // The knowledge image route (filament.admin.knowledge.attachment): the canary image of the side. The route has
        // no signature (D-11), so the path is all there is to fill.
        if ($parameter === 'attachment' && $route->getName() === KnowledgeAttachmentController::ROUTE) {
            return KnowledgeAttachmentController::path(walkedKnowledgeImage($side)->getKey());
        }

        // The knowledge version routes (filament.admin.resources.knowledge-articles.version and the incidents,
        // incident-pages and retrospectives ones): the canary article, incident, sub-page and retrospective have version
        // 1, so the version the walk requests is 1.
        if ($parameter === 'version' && in_array($route->getName(), [
            'filament.admin.resources.knowledge-articles.version',
            'filament.admin.resources.incidents.version',
            'filament.admin.resources.incident-pages.version',
            'filament.admin.resources.retrospectives.version',
        ], true)) {
            $parameters['version'] = '1';

            continue;
        }

        if ($parameter !== 'record') {
            throw new LogicException("The route walk does not know the parameter [{$parameter}] of route [{$route->getName()}]; teach it how to fill it.");
        }

        $parameters['record'] = $recordId;
    }

    return route((string) $route->getName(), $parameters);
}

/**
 * The visible canary document of a side: the file of the canary project that the Document fixture attaches
 * under the canary name (the four hidden twins carry a suffix).
 */
function walkedDocument(string $side): Document
{
    $canary = $side === 'a' ? test()->canaryA : test()->canaryB;

    return app(PartnerContext::class)->runAsSystem(
        static fn (): Document => Document::query()->where('name', $canary.'.txt')->firstOrFail(),
    );
}

/**
 * The canary image of a side: the row whose file name is the canary plus .png. The image fixture stores no object for
 * it, so an Admin who requests it gets 404 from the missing object; a Partner gets 404 from the scoped lookup unless
 * the image belongs to a shared article of the own client (a test that needs the bytes puts an object at storagePath()).
 */
function walkedKnowledgeImage(string $side): KnowledgeArticleImage
{
    $canary = $side === 'a' ? test()->canaryA : test()->canaryB;

    return app(PartnerContext::class)->runAsSystem(
        static fn (): KnowledgeArticleImage => KnowledgeArticleImage::query()->where('file_name', $canary.'.png')->firstOrFail(),
    );
}

/**
 * The issued canary invoice of a side: the one with a number, found by its printed note (the draft twin has none).
 */
function walkedInvoice(string $side): Invoice
{
    $canary = $side === 'a' ? test()->canaryA : test()->canaryB;

    return app(PartnerContext::class)->runAsSystem(
        static fn (): Invoice => Invoice::query()->where('note', $canary)->whereNotNull('number')->firstOrFail(),
    );
}

/**
 * Stores a fictional PDF for the issued canary invoice of a side and links it from the Admin-only row, the way
 * issuing does, so that the route can be served; returns the bytes.
 */
function walkedInvoicePdf(string $side): string
{
    $invoice = walkedInvoice($side);
    $bytes = implode("\n", ['%PDF-1.4', '%fictional '.Str::random(8), '%%EOF', '']);

    app(PartnerContext::class)->runAsSystem(static function () use ($invoice, $bytes): void {
        $document = app(StoreGeneratedDocument::class)->handle(Canary::admin(), $invoice, $bytes, 'faktura-fictional.pdf');

        InvoiceAdmin::query()->where('invoice_id', $invoice->getKey())->firstOrFail()
            ->forceFill(['pdf_document_id' => $document->getKey()])->save();
    });

    return $bytes;
}

/**
 * The canary cash receipt of a side: the one of the canary payment, found by its printed purpose (the canary).
 */
function walkedCashReceipt(string $side): CashReceipt
{
    $canary = $side === 'a' ? test()->canaryA : test()->canaryB;

    return app(PartnerContext::class)->runAsSystem(
        static fn (): CashReceipt => CashReceipt::query()->where('purpose', $canary)->firstOrFail(),
    );
}

/**
 * Stores a fictional PDF for the canary cash receipt of a side and links it from the receipt, the way issuing does, so
 * that the route can be served; returns the bytes.
 */
function walkedCashReceiptPdf(string $side): string
{
    $receipt = walkedCashReceipt($side);
    $bytes = implode("\n", ['%PDF-1.4', '%fictional '.Str::random(8), '%%EOF', '']);

    app(PartnerContext::class)->runAsSystem(static function () use ($receipt, $bytes): void {
        $document = app(StoreGeneratedDocument::class)->handle(Canary::admin(), $receipt, $bytes, 'prijmovy-doklad-fictional.pdf');

        CashReceipt::query()->whereKey($receipt->getKey())->firstOrFail()
            ->forceFill(['pdf_document_id' => $document->getKey()])->save();
    });

    return $bytes;
}

/**
 * The canary ZIP archive of a side: the fixture row whose summary is the canary. Both rows belong to the one
 * planner owner, so only that Admin can ever be served one.
 */
function walkedArchive(string $side): DocumentArchive
{
    $canary = $side === 'a' ? test()->canaryA : test()->canaryB;

    return app(PartnerContext::class)->runAsSystem(
        static fn (): DocumentArchive => DocumentArchive::query()->where('summary', $canary)->firstOrFail(),
    );
}

/**
 * The four Admin view routes that carry the Copy as Markdown for AI action. A non-Admin gets 404 on them, decided
 * before any lookup (D-18, owner resolution of 2026-11-29); every other Admin-only record route keeps the 403.
 *
 * @return list<string>
 */
function walkedExportPathViewRoutes(): array
{
    return [
        'filament.admin.resources.knowledge-articles.view',
        'filament.admin.resources.incidents.view',
        'filament.admin.resources.incident-pages.view',
        'filament.admin.resources.retrospectives.view',
    ];
}

/**
 * Every resource that has record routes: who may open its record routes and the
 * record id to request for each side (client A is the signed-in Partner, client B
 * the other client). The walk fails on a resource that is not listed, so a new
 * resource is looked at on purpose. The Partner resources (`my-projects`, `my-tasks`, `my-invoices` and `my-knowledge`, the
 * last one addressed by the id of the shared general canary article) are listed with `partner => true`. Admin-only resources (`projects`, `clients`, `tasks`, `time-entries`, `transactions`, `invoices`, `card-payments`, `knowledge-articles`, `incidents`, `incident-pages` and `retrospectives`) are listed with `partner => false`: a Partner
 * gets 403 on every route of an Admin-only resource, whatever record is requested, except the four view routes of the
 * export path (`walkedExportPathViewRoutes()`), which answer 404 (D-18: the screens that carry the AI copy action).
 *
 * @return array<string, array{partner: bool, a: string, b: string}>
 */
function walkedResourceMap(string $canaryRecordA, string $canaryRecordB, string $canaryA, string $canaryB): array
{
    $projectId = static fn (string $canary): string => app(PartnerContext::class)->runAsSystem(
        static fn (): string => Project::query()->where('name', $canary)->firstOrFail()->id,
    );

    $clientId = static fn (string $canary): string => app(PartnerContext::class)->runAsSystem(
        static fn (): string => Project::query()->where('name', $canary)->firstOrFail()->client_id,
    );

    // The task canary is the title; a task is addressed by its reference (KEY-N).
    $taskReference = static fn (string $canary): string => app(PartnerContext::class)->runAsSystem(
        static fn (): string => Task::query()->where('title', $canary)->firstOrFail()->reference,
    );

    // The time entry canary is the description.
    $entryId = static fn (string $canary): string => app(PartnerContext::class)->runAsSystem(
        static fn (): string => TimeEntry::query()->where('description', $canary)->firstOrFail()->id,
    );

    // The transaction canary is the counterparty.
    $transactionId = static fn (string $canary): string => app(PartnerContext::class)->runAsSystem(
        static fn (): string => Transaction::query()->where('counterparty', $canary)->firstOrFail()->id,
    );

    // The invoice canary is the printed note; the issued twin is the one with a number (the draft twin has none).
    $invoiceId = static fn (string $canary): string => app(PartnerContext::class)->runAsSystem(
        static fn (): string => Invoice::query()->where('note', $canary)->whereNotNull('number')->firstOrFail()->id,
    );

    // The card payment canary is the resolution note; the record is addressed by its id.
    $cardPaymentId = static fn (string $canary): string => app(PartnerContext::class)->runAsSystem(
        static fn (): string => CardPayment::query()->where('resolution_note', $canary)->firstOrFail()->id,
    );

    // The knowledge article canary is the title; the record is addressed by its id.
    $articleId = static fn (string $canary): string => app(PartnerContext::class)->runAsSystem(
        static fn (): string => KnowledgeArticle::query()->where('title', $canary)->firstOrFail()->id,
    );

    // The incident canary is the article of the kind incident with its own title; the record is addressed by its id.
    $incidentId = static fn (string $canary): string => CanaryRegistry::canaryArticleId(ArticleKind::Incident, $canary);

    // The sub-page canary is the article of the kind incident_page with its own title; the record is addressed by its id.
    $incidentPageId = static fn (string $canary): string => CanaryRegistry::canaryArticleId(ArticleKind::IncidentPage, $canary);

    // The retrospective canary is the article of the kind retrospective with its own title, addressed by its id.
    $retrospectiveId = static fn (string $canary): string => CanaryRegistry::canaryArticleId(ArticleKind::Retrospective, $canary);

    return [
        'canary-records' => ['partner' => true, 'a' => $canaryRecordA, 'b' => $canaryRecordB],
        'my-projects' => ['partner' => true, 'a' => $projectId($canaryA), 'b' => $projectId($canaryB)],
        'projects' => ['partner' => false, 'a' => $projectId($canaryA), 'b' => $projectId($canaryB)],
        'clients' => ['partner' => false, 'a' => $clientId($canaryA), 'b' => $clientId($canaryB)],
        'tasks' => ['partner' => false, 'a' => $taskReference($canaryA), 'b' => $taskReference($canaryB)],
        'time-entries' => ['partner' => false, 'a' => $entryId($canaryA), 'b' => $entryId($canaryB)],
        'transactions' => ['partner' => false, 'a' => $transactionId($canaryA), 'b' => $transactionId($canaryB)],
        'invoices' => ['partner' => false, 'a' => $invoiceId($canaryA), 'b' => $invoiceId($canaryB)],
        'card-payments' => ['partner' => false, 'a' => $cardPaymentId($canaryA), 'b' => $cardPaymentId($canaryB)],
        'knowledge-articles' => ['partner' => false, 'a' => $articleId($canaryA), 'b' => $articleId($canaryB)],
        'incidents' => ['partner' => false, 'a' => $incidentId($canaryA), 'b' => $incidentId($canaryB)],
        'incident-pages' => ['partner' => false, 'a' => $incidentPageId($canaryA), 'b' => $incidentPageId($canaryB)],
        'retrospectives' => ['partner' => false, 'a' => $retrospectiveId($canaryA), 'b' => $retrospectiveId($canaryB)],
        'my-invoices' => ['partner' => true, 'a' => $invoiceId($canaryA), 'b' => $invoiceId($canaryB)],
        'my-tasks' => ['partner' => true, 'a' => $taskReference($canaryA), 'b' => $taskReference($canaryB)],
        'my-knowledge' => ['partner' => true, 'a' => $articleId($canaryA), 'b' => $articleId($canaryB)],
    ];
}

/**
 * The resource slug of a route name such as filament.admin.resources.my-projects.view,
 * or null for a route that does not belong to a resource.
 */
function walkedResourceSlug(LaravelRoute $route): ?string
{
    $name = (string) $route->getName();
    $prefix = 'filament.admin.resources.';

    if (! str_starts_with($name, $prefix)) {
        return null;
    }

    $rest = substr($name, strlen($prefix));

    return substr($rest, 0, (int) strrpos($rest, '.'));
}

/**
 * The record id to request on a record route for the given side ('a' or 'b').
 * An unknown resource throws, like an unknown route parameter does.
 *
 * @param  array<string, array{partner: bool, a: string, b: string}>  $resources
 */
function walkedRecordId(LaravelRoute $route, array $resources, string $side): string
{
    $slug = walkedResourceSlug($route);

    if ($slug === null || ! isset($resources[$slug])) {
        throw new LogicException("The route walk does not know the resource of route [{$route->getName()}]; teach walkedResourceMap() who may open it and which record ids to request.");
    }

    return $resources[$slug][$side];
}

/**
 * Whether a Partner may open the record routes of the resource of this route.
 *
 * @param  array<string, array{partner: bool, a: string, b: string}>  $resources
 */
function walkedPartnerMayOpen(LaravelRoute $route, array $resources): bool
{
    walkedRecordId($route, $resources, 'a');

    return $resources[(string) walkedResourceSlug($route)]['partner'];
}

function walkedHasRecord(LaravelRoute $route): bool
{
    return in_array('record', $route->parameterNames(), true);
}

it('walks at least the dashboard, the canary list and the canary record route', function (): void {
    $names = array_map(static fn (LaravelRoute $route): ?string => $route->getName(), walkedRoutes());

    expect(count($names))->toBeGreaterThanOrEqual(3)
        ->and($names)->toContain('filament.admin.pages.dashboard')
        ->and($names)->toContain('filament.admin.resources.canary-records.index')
        ->and($names)->toContain('filament.admin.resources.canary-records.view')
        ->and($names)->toContain('filament.admin.resources.my-projects.index')
        ->and($names)->toContain('filament.admin.resources.my-projects.view')
        ->and($names)->toContain('filament.admin.files.document')
        ->and($names)->toContain('filament.admin.files.archive')
        ->and($names)->toContain('filament.admin.files.invoice')
        ->and($names)->toContain('filament.admin.files.cash-receipt')
        ->and($names)->toContain(KnowledgeAttachmentController::ROUTE);
});

it('refuses a record route of a resource it does not know, so a new resource is looked at on purpose', function (): void {
    $route = Route::getRoutes()->getByName('filament.admin.resources.my-projects.view');

    expect(static fn () => walkedRecordId($route, ['canary-records' => ['partner' => true, 'a' => 'x', 'b' => 'y']], 'a'))
        ->toThrow(LogicException::class, 'does not know the resource');
});

it('shows Partner A nothing of client B on any panel route', function (): void {
    $this->actingAs(Canary::partnerFor($this->clientA));

    foreach (walkedRoutes() as $route) {
        $url = walkedUrl($route, walkedHasRecord($route) ? walkedRecordId($route, $this->resources, 'b') : $this->recordB->id, 'b');
        $response = $this->get($url);
        $body = $response->getContent();

        expect($response->getStatusCode())->toBeIn([200, 302, 403, 404], "{$url} answered {$response->getStatusCode()}")
            ->and(str_contains((string) $body, $this->canaryB))->toBeFalse("{$url} leaked the client B canary")
            ->and(str_contains((string) $body, $this->clientB))->toBeFalse("{$url} leaked the client B id");

        if (walkedHasRecord($route)) {
            expect($response->getStatusCode())->toBeIn([403, 404], "{$url} must refuse a client B record");
        }
    }
});

it('serves Partner A the record routes of Partner-allowed resources for a client A record and refuses the Admin-only ones with 403, the four export-path view routes with 404', function (): void {
    $this->actingAs(Canary::partnerFor($this->clientA));

    $served = 0;

    foreach (walkedRoutes() as $route) {
        if (! walkedHasRecord($route)) {
            continue;
        }

        $url = walkedUrl($route, walkedRecordId($route, $this->resources, 'a'), 'a');
        $response = $this->get($url);

        if (! walkedPartnerMayOpen($route, $this->resources)) {
            in_array($route->getName(), walkedExportPathViewRoutes(), true)
                ? $response->assertNotFound()
                : $response->assertForbidden();

            continue;
        }

        $response->assertOk();
        expect(str_contains((string) $response->getContent(), $this->canaryA))->toBeTrue("{$url} must show the own canary");
        $served++;
    }

    expect($served)->toBeGreaterThanOrEqual(1);
});

it('finds each of the four export-path view routes in the route table, so a rename fails the walk', function (): void {
    $walked = array_map(static fn (LaravelRoute $route): ?string => $route->getName(), walkedRoutes());

    expect(walkedExportPathViewRoutes())->toHaveCount(4);

    foreach (walkedExportPathViewRoutes() as $name) {
        expect(Route::getRoutes()->getByName($name))->not->toBeNull("route {$name} is gone")
            ->and($walked)->toContain($name);
    }
});

it('shows the own canary on the list page, so the walk sees data', function (): void {
    $this->actingAs(Canary::partnerFor($this->clientA));

    $body = (string) $this->get(route('filament.admin.resources.canary-records.index'))->assertOk()->getContent();

    expect(str_contains($body, $this->canaryA))->toBeTrue()
        ->and(str_contains($body, $this->canaryB))->toBeFalse();
});

it('serves an Admin the client B record that Partner A is refused, so the refusal comes from the scope', function (): void {
    $this->actingAs(Canary::admin());

    $url = route('filament.admin.resources.canary-records.view', ['record' => $this->recordB->id]);
    $body = (string) $this->get($url)->assertOk()->getContent();

    expect(str_contains($body, $this->canaryB))->toBeTrue()
        ->and(str_contains((string) $this->get(route('filament.admin.resources.canary-records.index'))->getContent(), $this->canaryA))->toBeTrue();
});

it('shows a Partner without a client nothing of either client on any panel route', function (): void {
    $this->actingAs(Canary::partnerFor(null));

    foreach (walkedRoutes() as $route) {
        $url = walkedUrl($route, walkedHasRecord($route) ? walkedRecordId($route, $this->resources, 'a') : $this->recordA->id, 'a');
        $response = $this->get($url);
        $body = (string) $response->getContent();

        expect($response->getStatusCode())->toBeIn([200, 302, 403, 404], $url)
            ->and(str_contains($body, $this->canaryA))->toBeFalse("{$url} leaked the client A canary")
            ->and(str_contains($body, $this->canaryB))->toBeFalse("{$url} leaked the client B canary");
    }
});

it('keeps client B records out of the Livewire table of Partner A, searched or not', function (): void {
    $this->actingAs(Canary::partnerFor($this->clientA));

    Livewire::test(ListCanaryRecords::class)
        ->assertCanSeeTableRecords([$this->recordA])
        ->assertCanNotSeeTableRecords([$this->recordB])
        ->searchTable($this->canaryA)
        ->assertCanSeeTableRecords([$this->recordA])
        ->searchTable($this->canaryB)
        ->assertCanNotSeeTableRecords([$this->recordA, $this->recordB]);
});

it('keeps client B records out of global search for Partner A', function (): void {
    $this->actingAs(Canary::partnerFor($this->clientA));

    // Both canaries start with the same prefix, so an unscoped search would return both.
    $titles = CanaryRecordResource::getGlobalSearchResults('CANARY')
        ->map(static fn ($result): string => (string) $result->title)
        ->all();

    // The policy filters the result URL as well; the query itself must already be scoped.
    expect($titles)->toBe([$this->canaryA])
        ->and(CanaryRecordResource::getGlobalSearchEloquentQuery()->count())->toBe(1);

    $this->actingAs(Canary::admin());

    $adminTitles = CanaryRecordResource::getGlobalSearchResults('CANARY')
        ->map(static fn ($result): string => (string) $result->title)
        ->sort()
        ->values()
        ->all();

    expect($adminTitles)->toEqualCanonicalizing([$this->canaryA, $this->canaryB]);
});

it('returns no global search result to a Partner without a client', function (): void {
    $this->actingAs(Canary::partnerFor(null));

    expect(CanaryRecordResource::getGlobalSearchResults('CANARY')->all())->toBe([]);
});

it('refuses the file route for a document of client B to Partner A with a 404 and no trace of client B', function (): void {
    $this->actingAs(Canary::partnerFor($this->clientA));

    $url = walkedUrl(Route::getRoutes()->getByName(DocumentUrl::ROUTE), $this->recordB->id, 'b');
    $response = $this->get($url)->assertNotFound();
    $body = (string) $response->getContent();

    expect(str_contains($body, $this->canaryB))->toBeFalse()
        ->and(str_contains($body, $this->clientB))->toBeFalse();
});

it('serves the Admin the file route for the documents of both clients, so the refusal of Partner A comes from the scope', function (): void {
    $this->actingAs(Canary::admin());

    foreach (['a', 'b'] as $side) {
        $url = walkedUrl(Route::getRoutes()->getByName(DocumentUrl::ROUTE), $this->recordA->id, $side);

        $this->get($url)->assertOk();
    }
});

it('answers a Partner without a client 403 or 404 on the file route and shows nothing of either client', function (): void {
    $this->actingAs(Canary::partnerFor(null));

    foreach (['a', 'b'] as $side) {
        $url = walkedUrl(Route::getRoutes()->getByName(DocumentUrl::ROUTE), $this->recordA->id, $side);
        $response = $this->get($url);
        $body = (string) $response->getContent();

        expect($response->getStatusCode())->toBeIn([403, 404])
            ->and(str_contains($body, $this->canaryA))->toBeFalse()
            ->and(str_contains($body, $this->canaryB))->toBeFalse();
    }
});

it('refuses the archive route for the canary archives to Partner A with a 404 and no trace of either client', function (): void {
    $this->actingAs(Canary::partnerFor($this->clientA));

    foreach (['a', 'b'] as $side) {
        $url = walkedUrl(Route::getRoutes()->getByName(DocumentUrl::ARCHIVE_ROUTE), $this->recordA->id, $side);
        $response = $this->get($url)->assertNotFound();
        $body = (string) $response->getContent();

        expect(str_contains($body, $this->canaryA))->toBeFalse()
            ->and(str_contains($body, $this->canaryB))->toBeFalse()
            ->and(str_contains($body, $this->clientB))->toBeFalse();
    }
});

it('answers a Partner without a client 403 or 404 on the archive route and shows nothing of either client', function (): void {
    $this->actingAs(Canary::partnerFor(null));

    foreach (['a', 'b'] as $side) {
        $url = walkedUrl(Route::getRoutes()->getByName(DocumentUrl::ARCHIVE_ROUTE), $this->recordA->id, $side);
        $response = $this->get($url);
        $body = (string) $response->getContent();

        expect($response->getStatusCode())->toBeIn([403, 404])
            ->and(str_contains($body, $this->canaryA))->toBeFalse()
            ->and(str_contains($body, $this->canaryB))->toBeFalse();
    }
});

it('serves the owning Admin the archive route and refuses a second Admin, so the refusal comes from the owner scope', function (): void {
    $owner = CanaryRegistry::plannerOwner();

    foreach (['a', 'b'] as $side) {
        $this->actingAs($owner);

        $archive = walkedArchive($side);
        Storage::disk()->put((string) $archive->path, 'Fictional archive bytes');

        $this->get(walkedUrl(Route::getRoutes()->getByName(DocumentUrl::ARCHIVE_ROUTE), $this->recordA->id, $side))->assertOk();

        $this->actingAs(Canary::admin());

        $this->get(walkedUrl(Route::getRoutes()->getByName(DocumentUrl::ARCHIVE_ROUTE), $this->recordA->id, $side))->assertNotFound();
    }
});

it('refuses the invoice PDF route for the issued invoice of client B to Partner A with a 404 and no trace of client B', function (): void {
    DocumentFixtures::fakeDisk();
    walkedInvoicePdf('b');

    $this->actingAs(Canary::partnerFor($this->clientA));

    $url = walkedUrl(Route::getRoutes()->getByName(InvoicePdfUrl::ROUTE), $this->recordB->id, 'b');
    $response = $this->get($url)->assertNotFound();
    $body = (string) $response->getContent();

    expect(str_contains($body, $this->canaryB))->toBeFalse()
        ->and(str_contains($body, $this->clientB))->toBeFalse();
});

it('serves Partner A the invoice PDF route for the own issued invoice and the Admin for both clients, so the refusal comes from the scope', function (): void {
    DocumentFixtures::fakeDisk();
    $bytes = ['a' => walkedInvoicePdf('a'), 'b' => walkedInvoicePdf('b')];

    $this->actingAs(Canary::partnerFor($this->clientA));

    $own = $this->get(walkedUrl(Route::getRoutes()->getByName(InvoicePdfUrl::ROUTE), $this->recordA->id, 'a'))->assertOk();

    expect($own->streamedContent())->toBe($bytes['a']);

    $this->actingAs(Canary::admin());

    foreach (['a', 'b'] as $side) {
        $response = $this->get(walkedUrl(Route::getRoutes()->getByName(InvoicePdfUrl::ROUTE), $this->recordA->id, $side))->assertOk();

        expect($response->streamedContent())->toBe($bytes[$side]);
    }
});

it('answers a Partner without a client 403 or 404 on the invoice PDF route and shows nothing of either client', function (): void {
    DocumentFixtures::fakeDisk();
    walkedInvoicePdf('a');
    walkedInvoicePdf('b');

    $this->actingAs(Canary::partnerFor(null));

    foreach (['a', 'b'] as $side) {
        $url = walkedUrl(Route::getRoutes()->getByName(InvoicePdfUrl::ROUTE), $this->recordA->id, $side);
        $response = $this->get($url);
        $body = (string) $response->getContent();

        expect($response->getStatusCode())->toBeIn([403, 404])
            ->and(str_contains($body, $this->canaryA))->toBeFalse()
            ->and(str_contains($body, $this->canaryB))->toBeFalse();
    }
});

it('refuses the cash receipt PDF route for the receipt of client B to Partner A with a 404 and no trace of client B', function (): void {
    DocumentFixtures::fakeDisk();
    walkedCashReceiptPdf('b');

    $this->actingAs(Canary::partnerFor($this->clientA));

    $url = walkedUrl(Route::getRoutes()->getByName(CashReceiptPdfUrl::ROUTE), $this->recordB->id, 'b');
    $response = $this->get($url)->assertNotFound();
    $body = (string) $response->getContent();

    expect(str_contains($body, $this->canaryB))->toBeFalse()
        ->and(str_contains($body, $this->clientB))->toBeFalse();
});

it('serves Partner A the cash receipt PDF route for the own receipt and the Admin for both clients, so the refusal comes from the scope', function (): void {
    DocumentFixtures::fakeDisk();
    $bytes = ['a' => walkedCashReceiptPdf('a'), 'b' => walkedCashReceiptPdf('b')];

    $this->actingAs(Canary::partnerFor($this->clientA));

    $own = $this->get(walkedUrl(Route::getRoutes()->getByName(CashReceiptPdfUrl::ROUTE), $this->recordA->id, 'a'))->assertOk();

    expect($own->streamedContent())->toBe($bytes['a']);

    $this->actingAs(Canary::admin());

    foreach (['a', 'b'] as $side) {
        $response = $this->get(walkedUrl(Route::getRoutes()->getByName(CashReceiptPdfUrl::ROUTE), $this->recordA->id, $side))->assertOk();

        expect($response->streamedContent())->toBe($bytes[$side]);
    }
});

it('answers a Partner without a client 403 or 404 on the cash receipt PDF route and shows nothing of either client', function (): void {
    DocumentFixtures::fakeDisk();
    walkedCashReceiptPdf('a');
    walkedCashReceiptPdf('b');

    $this->actingAs(Canary::partnerFor(null));

    foreach (['a', 'b'] as $side) {
        $url = walkedUrl(Route::getRoutes()->getByName(CashReceiptPdfUrl::ROUTE), $this->recordA->id, $side);
        $response = $this->get($url);
        $body = (string) $response->getContent();

        expect($response->getStatusCode())->toBeIn([403, 404])
            ->and(str_contains($body, $this->canaryA))->toBeFalse()
            ->and(str_contains($body, $this->canaryB))->toBeFalse();
    }
});

it('still refuses a parameter it does not know, so a new kind of route is looked at on purpose', function (): void {
    expect(static fn () => walkedUrl(new LaravelRoute('GET', '/x/{unknown}', []), 'x'))
        ->toThrow(LogicException::class, 'does not know the parameter');
});

it('fills the version parameter of the knowledge, incident, incident sub-page and retrospective version routes only, and still refuses it on any other route', function (): void {
    $route = Route::getRoutes()->getByName('filament.admin.resources.knowledge-articles.version');
    $incidentRoute = Route::getRoutes()->getByName('filament.admin.resources.incidents.version');
    $incidentPageRoute = Route::getRoutes()->getByName('filament.admin.resources.incident-pages.version');
    $retrospectiveRoute = Route::getRoutes()->getByName('filament.admin.resources.retrospectives.version');

    expect($route)->not->toBeNull()
        ->and($incidentRoute)->not->toBeNull()
        ->and($incidentPageRoute)->not->toBeNull()
        ->and($retrospectiveRoute)->not->toBeNull()
        ->and(walkedUrl($route, 'article-id'))->toEndWith('/article-id/versions/1')
        ->and(walkedUrl($incidentRoute, 'incident-id'))->toEndWith('/incident-id/versions/1')
        ->and(walkedUrl($incidentPageRoute, 'incident-page-id'))->toEndWith('/incident-page-id/versions/1')
        ->and(walkedUrl($retrospectiveRoute, 'retrospective-id'))->toEndWith('/retrospective-id/versions/1')
        ->and(static fn () => walkedUrl(new LaravelRoute('GET', '/x/{version}', []), 'x'))
        ->toThrow(LogicException::class, 'does not know the parameter');
});

it('serves the knowledge image route to Partner A for the own shared canary image and refuses client B\'s canary image with a 404 and no trace of client B', function (): void {
    DocumentFixtures::fakeDisk();

    // A one-byte object for the canary image of each side (the row says size_bytes 1), so a refusal can only come
    // from the scoped lookup and a served image from the own shared article (D-11, D-18).
    foreach (['a', 'b'] as $side) {
        Storage::disk()->put(walkedKnowledgeImage($side)->storagePath(), 'x');
    }

    $this->actingAs(Canary::partnerFor($this->clientA));

    $route = Route::getRoutes()->getByName(KnowledgeAttachmentController::ROUTE);

    $this->get(walkedUrl($route, $this->recordA->id, 'a'))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $response = $this->get(walkedUrl($route, $this->recordA->id, 'b'))->assertNotFound();
    $body = (string) $response->getContent();

    expect(str_contains($body, $this->canaryB))->toBeFalse()
        ->and(str_contains($body, $this->clientB))->toBeFalse();
});

it('refuses the knowledge image route to a Partner without a client with a 403 for the canary images of both clients', function (): void {
    DocumentFixtures::fakeDisk();

    foreach (['a', 'b'] as $side) {
        Storage::disk()->put(walkedKnowledgeImage($side)->storagePath(), 'x');
    }

    $this->actingAs(Canary::partnerFor(null));

    foreach (['a', 'b'] as $side) {
        $response = $this->get(walkedUrl(Route::getRoutes()->getByName(KnowledgeAttachmentController::ROUTE), $this->recordA->id, $side))->assertForbidden();
        $body = (string) $response->getContent();

        expect(str_contains($body, $this->canaryA))->toBeFalse()
            ->and(str_contains($body, $this->canaryB))->toBeFalse();
    }
});

it('fills the attachment parameter of the knowledge image route only, and still refuses it on any other route', function (): void {
    $route = Route::getRoutes()->getByName(KnowledgeAttachmentController::ROUTE);

    expect($route)->not->toBeNull()
        ->and(walkedUrl($route, 'x', 'a'))->toEndWith('/knowledge/attachments/'.walkedKnowledgeImage('a')->getKey())
        ->and(walkedUrl($route, 'x', 'b'))->toEndWith('/knowledge/attachments/'.walkedKnowledgeImage('b')->getKey())
        ->and(static fn () => walkedUrl(new LaravelRoute('GET', '/x/{attachment}', []), 'x'))
        ->toThrow(LogicException::class, 'does not know the parameter');
});
