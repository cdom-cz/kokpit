<?php

declare(strict_types=1);

use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Enums\IncidentPageType;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Shared\Auth\PartnerContext;
use App\Filament\Resources\IncidentPageResource;
use App\Filament\Resources\IncidentPageResource\Pages\EditIncidentPage;
use App\Filament\Resources\IncidentPageResource\Pages\ViewIncidentPage;
use App\Filament\Resources\IncidentResource;
use App\Filament\Resources\IncidentResource\Pages\ViewIncident;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;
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
        ->assertActionDataSet(['type' => 'overview', 'title' => 'Přehled'])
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
