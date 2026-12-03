<?php

declare(strict_types=1);

use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Enums\IncidentPageType;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Shared\Auth\PartnerContext;
use App\Filament\Resources\IncidentPageResource;
use App\Filament\Resources\IncidentPageResource\Pages\CompareIncidentPageVersions;
use App\Filament\Resources\IncidentPageResource\Pages\EditIncidentPage;
use App\Filament\Resources\IncidentPageResource\Pages\ListIncidentPageVersions;
use App\Filament\Resources\IncidentPageResource\Pages\ViewIncidentPage;
use App\Filament\Resources\IncidentPageResource\Pages\ViewIncidentPageVersion;
use App\Filament\Resources\IncidentResource;
use App\Filament\Resources\IncidentResource\Pages\ListIncidents;
use App\Filament\Resources\IncidentResource\Pages\ViewIncident;
use App\Filament\Resources\KnowledgeArticleResource;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ListKnowledgeArticles;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\Canary;
use Tests\Support\CanaryRegistry;
use Tests\Support\KnowledgeFixtures;
use Tests\Support\PanelInventory;
use Tests\Support\PartnerMatrix;
use Tests\Support\SecretFixtures;

/*
 * The sub-pages of an incident (INC-03, INC-06; D-08 to D-11, D-19; PD-4): the add dialog and the grouped list on the hub,
 * the view, edit and version screens of a sub-page with the breadcrumb back to its hub, the refusal of a Partner and the
 * panel inventory that opens a resource without an index page. Every text is fictional; secret-shaped samples come only
 * from SecretFixtures, assembled at runtime. Helpers carry the prefix `incidentPages`, because Pest loads every test file
 * into one namespace.
 */

/**
 * Runs the callback without the Partner scope, to read what the tests assert on.
 *
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
function incidentPagesSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

/**
 * The stored article row by id, archived ones included.
 */
function incidentPagesRow(string $id): KnowledgeArticle
{
    return incidentPagesSystem(static fn (): KnowledgeArticle => KnowledgeArticle::query()->withTrashed()->findOrFail($id));
}

/**
 * The stored sub-pages of a hub, archived ones included, oldest first.
 *
 * @return list<KnowledgeArticle>
 */
function incidentPagesOf(string $hubId): array
{
    return incidentPagesSystem(static fn (): array => KnowledgeArticle::query()
        ->withTrashed()
        ->where('kind', ArticleKind::IncidentPage->value)
        ->where('parent_id', $hubId)
        ->orderBy('created_at')
        ->orderBy('id')
        ->get()
        ->all());
}

/**
 * The number of version rows of an article.
 */
function incidentPagesVersionCount(string $id): int
{
    return incidentPagesSystem(static fn (): int => KnowledgeArticleVersion::query()->where('article_id', $id)->count());
}

/**
 * The hub screen of an incident.
 */
function incidentPagesHubPage(KnowledgeArticle $hub): Testable
{
    return Livewire::test(ViewIncident::class, ['record' => $hub->getKey()]);
}

/**
 * The add action in the header of the sub-pages section of the hub (the section sits in the content schema of the page).
 */
function incidentPagesAdd(): TestAction
{
    return TestAction::make('addPage')->schemaComponent('pages', schema: 'content');
}

/**
 * The edit screen of a sub-page.
 */
function incidentPagesEditPage(KnowledgeArticle $page): Testable
{
    return Livewire::test(EditIncidentPage::class, ['record' => $page->getKey()]);
}

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(Canary::admin());
});

it('opens the add dialog with the overview type and its title, and lets the title follow the type until one is typed', function (): void {
    $hub = KnowledgeFixtures::incident(['title' => 'Example dialog incident']);

    incidentPagesHubPage($hub)
        ->mountAction(incidentPagesAdd())
        ->assertActionDataSet(['type' => IncidentPageType::Overview, 'title' => 'Přehled'])
        ->set('mountedActions.0.data.type', 'runbook')
        ->assertSet('mountedActions.0.data.title', 'Runbook')
        ->set('mountedActions.0.data.title', 'Example restart steps')
        ->set('mountedActions.0.data.type', 'tasks')
        ->assertSet('mountedActions.0.data.title', 'Example restart steps');
});

it('adds an empty runbook with the title of its type and opens its edit screen', function (): void {
    $hub = KnowledgeFixtures::incident(['title' => 'Example runbook incident']);

    $component = incidentPagesHubPage($hub)
        ->mountAction(incidentPagesAdd())
        ->set('mountedActions.0.data.type', 'runbook')
        ->callMountedAction()
        ->assertHasNoActionErrors();

    $pages = incidentPagesOf($hub->getKey());

    expect($pages)->toHaveCount(1)
        ->and($pages[0]->kind)->toBe(ArticleKind::IncidentPage)
        ->and($pages[0]->page_type)->toBe(IncidentPageType::Runbook)
        ->and($pages[0]->title)->toBe('Runbook')
        ->and($pages[0]->body_md)->toBe('')
        ->and($pages[0]->parent_id)->toBe($hub->getKey())
        ->and($pages[0]->version_no)->toBe(1);

    $component->assertRedirect(IncidentPageResource::getUrl('edit', ['record' => $pages[0]]));

    expect(IncidentPageResource::getUrl('edit', ['record' => $pages[0]]))->toContain('/incident-pages/');
});

it('keeps a title the Admin typed and allows many pages of one type', function (): void {
    $hub = KnowledgeFixtures::incident(['title' => 'Example repeated incident']);

    foreach (['Example first report', 'Example second report'] as $title) {
        incidentPagesHubPage($hub)
            ->mountAction(incidentPagesAdd())
            ->set('mountedActions.0.data.type', 'report')
            ->set('mountedActions.0.data.title', $title)
            ->callMountedAction()
            ->assertHasNoActionErrors();
    }

    $pages = incidentPagesOf($hub->getKey());

    expect($pages)->toHaveCount(2)
        ->and(array_map(static fn (KnowledgeArticle $page): ?IncidentPageType => $page->page_type, $pages))->toBe([IncidentPageType::Report, IncidentPageType::Report])
        ->and(array_map(static fn (KnowledgeArticle $page): string => $page->title, $pages))->toEqualCanonicalizing(['Example first report', 'Example second report']);
});

it('shows an empty title as a field error under the title and creates nothing', function (): void {
    $hub = KnowledgeFixtures::incident(['title' => 'Example empty title incident']);

    incidentPagesHubPage($hub)
        ->mountAction(incidentPagesAdd())
        ->set('mountedActions.0.data.title', '')
        ->callMountedAction()
        ->assertHasActionErrors(['title']);

    expect(incidentPagesOf($hub->getKey()))->toBe([]);
});

it('saves a body on the edit screen of a sub-page as version 2 through the article save path', function (): void {
    $hub = KnowledgeFixtures::incident(['title' => 'Example saved incident']);
    $page = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Runbook, ['title' => 'Example runbook']);

    incidentPagesEditPage($page)
        ->fillForm(['body' => 'Example restart steps'])
        ->call('save')
        ->assertHasNoFormErrors();

    $stored = incidentPagesRow($page->getKey());

    expect($stored->version_no)->toBe(2)
        ->and($stored->body_md)->toBe('Example restart steps')
        ->and($stored->kind)->toBe(ArticleKind::IncidentPage)
        ->and($stored->parent_id)->toBe($hub->getKey())
        ->and($stored->client_id)->toBeNull()
        ->and($stored->project_id)->toBeNull()
        ->and($stored->folder_id)->toBeNull()
        ->and(incidentPagesVersionCount($page->getKey()))->toBe(2);
});

it('refuses a Blocking secret on the edit screen of a sub-page with the guard callout and stores nothing', function (): void {
    $hub = KnowledgeFixtures::incident(['title' => 'Example guarded incident']);
    $page = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Changes, ['title' => 'Example changes', 'body_md' => 'Example original body']);

    incidentPagesEditPage($page)
        ->fillForm(['body' => SecretFixtures::bodyWith(SecretFixtures::githubToken(), 3)])
        ->call('save')
        ->assertSee('Text obsahuje tajný údaj a nelze ho uložit');

    expect(incidentPagesRow($page->getKey())->body_md)->toBe('Example original body')
        ->and(incidentPagesRow($page->getKey())->version_no)->toBe(1);
});

it('has no client, project, folder or tag field on the edit form of a sub-page', function (): void {
    $hub = KnowledgeFixtures::incident(['title' => 'Example form incident']);
    $page = KnowledgeFixtures::incidentPage($hub);
    $fields = array_keys(incidentPagesEditPage($page)->instance()->form->getFlatFields());

    expect($fields)->toContain('title', 'editor.write.body', 'sensitive')
        ->and($fields)->not->toContain('client_id', 'project_id', 'folder_id', 'tags');
});

it('shows the breadcrumb Incidenty, the hub and the page itself, and the hub link opens the hub', function (): void {
    $hub = KnowledgeFixtures::incident(['title' => 'Example breadcrumb incident']);
    $page = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Runbook, ['title' => 'Example breadcrumb runbook']);

    $breadcrumbs = Livewire::test(ViewIncidentPage::class, ['record' => $page->getKey()])->instance()->getBreadcrumbs();
    $hubUrl = IncidentResource::getUrl('view', ['record' => $hub]);

    expect(array_slice($breadcrumbs, 0, 3, true))->toBe([
        IncidentResource::getUrl('index') => 'Incidenty',
        $hubUrl => $hub->incidentReference().' · Example breadcrumb incident',
        IncidentPageResource::getUrl('view', ['record' => $page]) => 'Example breadcrumb runbook',
    ]);

    $this->get($hubUrl)->assertOk();
    $this->get(IncidentPageResource::getUrl('view', ['record' => $page]))->assertOk()->assertSee('Example breadcrumb incident');
    $this->get(IncidentPageResource::getUrl('edit', ['record' => $page]))->assertOk()->assertSee('Example breadcrumb incident');
});

it('shows the page type and the body on the view screen of a sub-page', function (): void {
    $hub = KnowledgeFixtures::incident(['title' => 'Example view incident']);
    $page = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Monitoring, ['title' => 'Example monitoring page', 'body_md' => 'Example dashboard notes']);

    Livewire::test(ViewIncidentPage::class, ['record' => $page->getKey()])
        ->assertSee('Example monitoring page')
        ->assertSee('Monitoring')
        ->assertSee('Example dashboard notes');
});

it('offers the add action on an active hub and hides it on an archived hub, which still lists its pages', function (): void {
    $active = KnowledgeFixtures::incident(['title' => 'Example active hub']);
    $archived = KnowledgeFixtures::archived(['kind' => ArticleKind::Incident, 'title' => 'Example archived hub']);
    KnowledgeFixtures::incidentPage($archived, IncidentPageType::Report, ['title' => 'Example kept report']);

    incidentPagesHubPage($active)->assertSee('Podstránky')->assertSee('Přidat podstránku')->assertSee('Zatím žádná podstránka');

    incidentPagesHubPage($archived)
        ->assertSee('Podstránky')
        ->assertSee('Example kept report')
        ->assertDontSee('Přidat podstránku');
});

/**
 * The labels of the sub-navigation a page of a sub-page shows.
 *
 * @return list<string>
 */
function incidentPagesSubNavigation(string $page, KnowledgeArticle $record): array
{
    $items = Livewire::test($page, ['record' => $record->getKey()])->instance()->getSubNavigation();

    return array_values(array_map(
        static fn (NavigationItem $item): string => (string) $item->getLabel(),
        array_filter($items, static fn (mixed $item): bool => $item instanceof NavigationItem),
    ));
}

/**
 * Every label of the navigation of the signed-in user: the groups and their items.
 *
 * @return list<string>
 */
function incidentPagesNavigationLabels(): array
{
    $labels = [];

    foreach (Filament::getNavigation() as $group) {
        $label = $group->getLabel();
        $labels[] = $label instanceof Htmlable ? $label->toHtml() : (string) $label;

        foreach ($group->getItems() as $item) {
            $itemLabel = $item->getLabel();
            $labels[] = $itemLabel instanceof Htmlable ? $itemLabel->toHtml() : (string) $itemLabel;
        }
    }

    return $labels;
}

it('groups the sub-pages on the hub by type in the fixed order and by creation time within a type', function (): void {
    $hub = KnowledgeFixtures::incident(['title' => 'Example grouped incident']);
    $tasks = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Tasks, ['title' => 'Example tasks page', 'created_at' => CarbonImmutable::parse('2026-11-01 08:00:00', 'UTC')]);
    $first = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Report, ['title' => 'Example first report', 'created_at' => CarbonImmutable::parse('2026-11-01 08:01:00', 'UTC')]);
    $overview = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Overview, ['title' => 'Example overview page', 'created_at' => CarbonImmutable::parse('2026-11-01 08:02:00', 'UTC')]);
    $second = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Report, ['title' => 'Example second report', 'created_at' => CarbonImmutable::parse('2026-11-01 08:03:00', 'UTC')]);

    $page = incidentPagesHubPage($hub)
        ->assertSeeInOrder(['Example overview page', 'Example first report', 'Example second report', 'Example tasks page']);

    $html = $page->html();
    $positions = array_map(
        static fn (string $type): int|false => strpos($html, 'data-kokpit-incident-page-group="'.$type.'"'),
        ['overview', 'report', 'tasks'],
    );

    expect($positions[0])->toBeInt()
        ->and($positions[1])->toBeGreaterThan($positions[0])
        ->and($positions[2])->toBeGreaterThan($positions[1])
        ->and($html)->not->toContain('data-kokpit-incident-page-group="changes"')
        ->and($html)->not->toContain('data-kokpit-incident-page-group="runbook"');

    foreach ([$tasks, $first, $overview, $second] as $subPage) {
        $page->assertSeeHtml('href="'.IncidentPageResource::getUrl('view', ['record' => $subPage]).'"');
    }
});

it('opens the versions list, one version and the compare screen under the incident-pages URLs with the way back to the hub', function (): void {
    $hub = KnowledgeFixtures::incident(['title' => 'Example history incident']);
    $page = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Report, ['title' => 'Example history report', 'body_md' => 'Example first body']);

    incidentPagesEditPage($page)->fillForm(['body' => 'Example second body'])->call('save')->assertHasNoFormErrors();

    $versions = IncidentPageResource::getUrl('versions', ['record' => $page]);
    $version = IncidentPageResource::getUrl('version', ['record' => $page, 'version' => 1]);
    $compare = IncidentPageResource::getUrl('compare', ['record' => $page, 'from' => 1, 'to' => 2]);

    foreach ([$versions, $version, $compare] as $url) {
        expect($url)->toContain('/incident-pages/');
        $this->get($url)->assertOk()->assertSee('Example history incident');
    }

    $this->get($version)->assertSee('Example first body');

    $breadcrumbs = Livewire::test(ListIncidentPageVersions::class, ['record' => $page->getKey()])->instance()->getBreadcrumbs();

    expect(array_keys($breadcrumbs))->toContain(IncidentResource::getUrl('index'), IncidentResource::getUrl('view', ['record' => $hub]))
        ->and(end($breadcrumbs))->toBe('Verze');
});

it('keeps Zobrazit, Upravit and Verze in the sub-navigation and Verze active on its own screens', function (): void {
    $hub = KnowledgeFixtures::incident(['title' => 'Example navigation incident']);
    $page = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Changes, ['title' => 'Example navigation page']);
    $archived = KnowledgeFixtures::archived([
        'kind' => ArticleKind::IncidentPage,
        'title' => 'Example archived navigation page',
        'parent_id' => $hub->getKey(),
        'parent_kind' => ArticleKind::Incident->value,
        'page_type' => IncidentPageType::Changes,
    ]);

    expect(incidentPagesSubNavigation(ViewIncidentPage::class, $page))->toBe(['Zobrazit', 'Upravit', 'Verze'])
        ->and(incidentPagesSubNavigation(EditIncidentPage::class, $page))->toBe(['Zobrazit', 'Upravit', 'Verze'])
        ->and(incidentPagesSubNavigation(ListIncidentPageVersions::class, $page))->toBe(['Zobrazit', 'Upravit', 'Verze'])
        ->and(incidentPagesSubNavigation(ViewIncidentPage::class, $archived))->toBe(['Zobrazit', 'Verze']);

    expect(ListIncidentPageVersions::getNavigationItemActiveRoutePattern())
        ->toContain(ListIncidentPageVersions::getRouteName())
        ->toContain(ViewIncidentPageVersion::getRouteName())
        ->toContain(CompareIncidentPageVersions::getRouteName())
        ->and(ListIncidentPageVersions::getRouteName())->toContain('.resources.incident-pages.');
});

it('restores a version of a sub-page and lands on the incident-pages version URL', function (): void {
    $hub = KnowledgeFixtures::incident(['title' => 'Example restored incident']);
    $page = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Runbook, ['title' => 'Example restored runbook', 'body_md' => 'Example first steps']);

    incidentPagesEditPage($page)->fillForm(['body' => 'Example second steps'])->call('save')->assertHasNoFormErrors();

    Livewire::test(ViewIncidentPageVersion::class, ['record' => $page->getKey(), 'version' => '1'])
        ->mountAction('restoreVersion')
        ->callMountedAction()
        ->assertRedirect(IncidentPageResource::getUrl('version', ['record' => $page, 'version' => 3]));

    expect(incidentPagesRow($page->getKey())->body_md)->toBe('Example first steps')
        ->and(incidentPagesRow($page->getKey())->version_no)->toBe(3);
});

it('archives and restores a sub-page on its own view screen without touching the hub, and keeps it on the hub with the archived badge', function (): void {
    $hub = KnowledgeFixtures::incident(['title' => 'Example archive incident']);
    $page = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Monitoring, ['title' => 'Example archive monitoring']);

    Livewire::test(ViewIncidentPage::class, ['record' => $page->getKey()])->callAction('archive');

    expect(incidentPagesRow($page->getKey())->trashed())->toBeTrue()
        ->and(incidentPagesRow($hub->getKey())->trashed())->toBeFalse();

    incidentPagesHubPage($hub)->assertSee('Example archive monitoring')->assertSee('Archivováno');

    $this->get(IncidentPageResource::getUrl('view', ['record' => $page]))->assertOk();
    $this->get(IncidentPageResource::getUrl('edit', ['record' => $page]))->assertNotFound();

    Livewire::test(ViewIncidentPage::class, ['record' => $page->getKey()])->callAction('restore');

    expect(incidentPagesRow($page->getKey())->trashed())->toBeFalse();

    incidentPagesHubPage($hub)->assertSee('Example archive monitoring')->assertDontSee('Archivováno');
});

it('does not cascade the archive of a hub to its sub-pages', function (): void {
    $hub = KnowledgeFixtures::incident(['title' => 'Example cascade incident']);
    $page = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Overview, ['title' => 'Example cascade overview']);

    Livewire::test(ViewIncident::class, ['record' => $hub->getKey()])->callAction('archive');

    expect(incidentPagesRow($hub->getKey())->trashed())->toBeTrue()
        ->and(incidentPagesRow($page->getKey())->trashed())->toBeFalse();
});

it('answers 404 for a sub-page under the incident and article URLs and for another kind under the incident-pages URLs', function (): void {
    $hub = KnowledgeFixtures::incident(['title' => 'Example kind incident']);
    $general = KnowledgeFixtures::article(['title' => 'Example kind article']);
    $page = KnowledgeFixtures::incidentPage($hub);

    foreach (['view', 'edit', 'versions'] as $name) {
        $this->get(IncidentResource::getUrl($name, ['record' => $page->getKey()]))->assertNotFound();
        $this->get(KnowledgeArticleResource::getUrl($name, ['record' => $page->getKey()]))->assertNotFound();
        $this->get(IncidentPageResource::getUrl($name, ['record' => $hub->getKey()]))->assertNotFound();
        $this->get(IncidentPageResource::getUrl($name, ['record' => $general->getKey()]))->assertNotFound();
    }
});

it('lists a sub-page in no list and gives it no navigation entry, and the resource has no index or create page', function (): void {
    $hub = KnowledgeFixtures::incident(['title' => 'Example listed incident']);
    $page = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Overview, ['title' => 'Example hidden page']);

    Livewire::test(ListIncidents::class)->assertCanSeeTableRecords([$hub])->assertCanNotSeeTableRecords([$page]);
    Livewire::test(ListKnowledgeArticles::class)->assertCanNotSeeTableRecords([$page]);

    expect(array_keys(IncidentPageResource::getPages()))->toBe(['view', 'edit', 'versions', 'compare', 'version'])
        ->and(IncidentPageResource::canCreate())->toBeFalse()
        ->and(IncidentPageResource::getNavigationItems())->toBe([])
        ->and(incidentPagesNavigationLabels())->not->toContain('Podstránky', 'Podstránka incidentu', 'Incident pages');
});

/**
 * The URLs of every screen of one sub-page.
 *
 * @return array<string, string>
 */
function incidentPagesUrls(KnowledgeArticle $page): array
{
    $record = ['record' => $page->getKey()];

    return [
        'view' => IncidentPageResource::getUrl('view', $record),
        'edit' => IncidentPageResource::getUrl('edit', $record),
        'versions' => IncidentPageResource::getUrl('versions', $record),
        'version 1' => IncidentPageResource::getUrl('version', [...$record, 'version' => 1]),
        'compare' => IncidentPageResource::getUrl('compare', $record),
    ];
}

it('answers a Partner, with and without a client, with 404 on the sub-page view URL and 403 on every other sub-page URL while the Admin opens them and a guest is sent to the login page', function (): void {
    $hub = KnowledgeFixtures::incident(['title' => Canary::canary('incident_page_hub')]);
    $page = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Runbook, [
        'title' => Canary::canary('incident_page_screen'),
        'body_md' => Canary::canary('incident_page_body'),
    ]);
    $urls = incidentPagesUrls($page);

    foreach ($urls as $url) {
        $this->get($url)->assertOk();
    }

    foreach ([Canary::partnerFor(Canary::twoClients()[0]), Canary::partnerFor(null)] as $partner) {
        Auth::forgetGuards();
        $this->actingAs($partner);

        foreach ($urls as $label => $url) {
            $response = $this->get($url);

            // The view screen is on the export path (D-18 as owner-resolved 2026-11-29, PD-23-17): 404 for a
            // non-Admin; every other sub-page screen keeps the project-wide 403.
            // A Partner without a client has no panel access: Filament answers 403 before the page runs.
            if ($label === 'view' && $partner->client_id !== null) {
                $response->assertNotFound();
            } else {
                $response->assertForbidden();
            }

            $content = (string) $response->getContent();

            expect($content)->not->toContain(Canary::canary('incident_page_screen'))
                ->and($content)->not->toContain(Canary::canary('incident_page_body'))
                ->and($content)->not->toContain(Canary::canary('incident_page_hub'));
        }
    }

    Auth::forgetGuards();

    foreach ($urls as $url) {
        $this->get($url)->assertRedirectContains('/login');
    }
});

it('answers a Partner 404 on the mounted sub-page and hub view screens and 403 on every other mounted sub-page screen, and adds no sub-page', function (): void {
    $hub = KnowledgeFixtures::incident(['title' => 'Example guarded hub']);
    $page = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Runbook, ['title' => 'Example guarded page']);

    $this->actingAs(Canary::partnerFor(Canary::twoClients()[0]));

    // The view screens are on the export path (D-18 as owner-resolved 2026-11-29, PD-23-17): 404 for a non-Admin, so
    // the add dialog of the hub can never be opened either.
    Livewire::test(ViewIncidentPage::class, ['record' => $page->getKey()])->assertNotFound();
    Livewire::test(ViewIncident::class, ['record' => $hub->getKey()])->assertNotFound();

    foreach ([EditIncidentPage::class, ListIncidentPageVersions::class, CompareIncidentPageVersions::class] as $screen) {
        Livewire::test($screen, ['record' => $page->getKey()])->assertForbidden();
    }

    Livewire::test(ViewIncidentPageVersion::class, ['record' => $page->getKey(), 'version' => '1'])->assertForbidden();

    expect(incidentPagesOf($hub->getKey()))->toHaveCount(1);
});

it('declares the sub-page resource closed to a Partner in the matrix and observes that for both roles', function (): void {
    $row = PartnerMatrix::panelClasses()[IncidentPageResource::class] ?? null;

    expect($row)->not->toBeNull()
        ->and($row['admin'] ?? null)->toBeTrue()
        ->and($row['partner'] ?? null)->toBeFalse()
        ->and(PanelInventory::observedAccess(IncidentPageResource::class))->toBeTrue();

    Auth::forgetGuards();
    $this->actingAs(Canary::partnerFor(Canary::twoClients()[0]));

    expect(PanelInventory::observedAccess(IncidentPageResource::class))->toBeFalse();
});

it('opens a resource without an index page on the view page of its canary row in the panel inventory', function (): void {
    $canary = Canary::canary('incident_page_inventory');
    $hub = KnowledgeFixtures::incident(['title' => CanaryRegistry::articleTitle(ArticleKind::Incident, $canary)]);
    $page = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Overview, ['title' => CanaryRegistry::articleTitle(ArticleKind::IncidentPage, $canary)]);

    expect(PanelInventory::requestUrl(IncidentPageResource::class, $canary))->toBe(IncidentPageResource::getUrl('view', ['record' => $page->getKey()]))
        ->and(PanelInventory::requestUrl(IncidentResource::class, $canary))->toBe(IncidentResource::getUrl('index'));

    $unknown = new class extends Resource
    {
        /**
         * @return array<string, PageRegistration>
         */
        public static function getPages(): array
        {
            return [];
        }
    };

    expect(static fn (): ?string => PanelInventory::requestUrl($unknown::class, $canary))->toThrow(LogicException::class, 'has no index page');
});
