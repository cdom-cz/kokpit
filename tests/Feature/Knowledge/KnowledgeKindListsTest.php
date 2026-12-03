<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Client;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Enums\IncidentPageType;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeFolder;
use App\Domain\Knowledge\Queries\FolderTree;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Filament\Resources\ClientResource\Pages\ViewClient;
use App\Filament\Resources\ClientResource\RelationManagers\ClientKnowledgeRelationManager;
use App\Filament\Resources\IncidentResource\Pages\ListIncidents;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ListKnowledgeArticles;
use App\Filament\Resources\ProjectResource\Pages\ViewProject;
use App\Filament\Resources\ProjectResource\RelationManagers\ProjectKnowledgeRelationManager;
use App\Filament\Resources\RetrospectiveResource\Pages\ListRetrospectives;
use Filament\Facades\Filament;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;

/*
 * Every list of the knowledge center shows only its own kind (D-11, INC-03): the article list only general articles,
 * the incident list only incidents, the retrospective list only retrospectives, the Knowledge tabs of a client and a
 * project and the folder tree only general articles, and a sub-page of an incident appears in none of them. One row
 * of every kind is written for the same client and project where the kind allows it. Every title is fictional and
 * distinct per kind, so an absence is provable. Helpers carry the prefix `knowledgeKindLists`, because Pest loads
 * every test file into one namespace.
 */

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(Canary::admin());
});

/**
 * A client with one project and one row of every kind: a general article in a folder, an incident, a sub-page of that
 * incident and the retrospective of the project. The incident and the retrospective carry the same client and
 * project as the article; the sub-page carries neither (the database forbids it).
 *
 * @return array{client: Client, project: Project, folder: KnowledgeFolder, article: KnowledgeArticle, incident: KnowledgeArticle, page: KnowledgeArticle, retrospective: KnowledgeArticle}
 */
function knowledgeKindListsFixture(): array
{
    [$client, $project] = app(PartnerContext::class)->runAsSystem(static function (): array {
        $client = Client::factory()->create();

        return [$client, Project::factory()->create(['client_id' => $client->id])];
    });

    $folder = KnowledgeFixtures::folder('Example kind folder');

    $article = KnowledgeFixtures::article([
        'kind' => ArticleKind::General,
        'title' => 'Example general row',
        'client_id' => $client->id,
        'project_id' => $project->id,
        'folder_id' => $folder->getKey(),
    ]);
    $incident = KnowledgeFixtures::incident([
        'title' => 'Example incident row',
        'client_id' => $client->id,
        'project_id' => $project->id,
    ]);
    $page = KnowledgeFixtures::incidentPage($incident, IncidentPageType::Runbook, ['title' => 'Example sub-page row']);
    $retrospective = KnowledgeFixtures::retrospective($project, ['title' => 'Example retrospective row']);

    return [
        'client' => $client,
        'project' => $project,
        'folder' => $folder,
        'article' => $article,
        'incident' => $incident,
        'page' => $page,
        'retrospective' => $retrospective,
    ];
}

/**
 * The Knowledge tab of a client as the Admin sees it on the read-only detail page.
 */
function knowledgeKindListsClientTab(Client $client): Testable
{
    return Livewire::test(ClientKnowledgeRelationManager::class, ['ownerRecord' => $client, 'pageClass' => ViewClient::class]);
}

/**
 * The Knowledge tab of a project as the Admin sees it on the read-only detail page.
 */
function knowledgeKindListsProjectTab(Project $project): Testable
{
    return Livewire::test(ProjectKnowledgeRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class]);
}

it('lists on the article list only the general article', function (): void {
    $rows = knowledgeKindListsFixture();

    Livewire::test(ListKnowledgeArticles::class)
        ->assertCanSeeTableRecords([$rows['article']])
        ->assertCanNotSeeTableRecords([$rows['incident'], $rows['page'], $rows['retrospective']])
        ->assertSee('Example general row')
        ->assertDontSee('Example incident row')
        ->assertDontSee('Example sub-page row')
        ->assertDontSee('Example retrospective row');
});

it('lists on the incident list only the incident', function (): void {
    $rows = knowledgeKindListsFixture();

    Livewire::test(ListIncidents::class)
        ->assertCanSeeTableRecords([$rows['incident']])
        ->assertCanNotSeeTableRecords([$rows['article'], $rows['page'], $rows['retrospective']])
        ->assertSee('Example incident row')
        ->assertDontSee('Example general row')
        ->assertDontSee('Example sub-page row')
        ->assertDontSee('Example retrospective row');
});

it('lists on the retrospective list only the retrospective', function (): void {
    $rows = knowledgeKindListsFixture();

    Livewire::test(ListRetrospectives::class)
        ->assertCanSeeTableRecords([$rows['retrospective']])
        ->assertCanNotSeeTableRecords([$rows['article'], $rows['incident'], $rows['page']])
        ->assertSee('Example retrospective row')
        ->assertDontSee('Example general row')
        ->assertDontSee('Example incident row')
        ->assertDontSee('Example sub-page row');
});

it('lists on the Knowledge tab of the client only the general article, though the incident and the retrospective carry the client', function (): void {
    $rows = knowledgeKindListsFixture();

    knowledgeKindListsClientTab($rows['client'])
        ->assertCanSeeTableRecords([$rows['article']])
        ->assertCanNotSeeTableRecords([$rows['incident'], $rows['page'], $rows['retrospective']])
        ->assertDontSee('Example incident row')
        ->assertDontSee('Example sub-page row')
        ->assertDontSee('Example retrospective row');
});

it('lists on the Knowledge tab of the project only the general article, though the incident and the retrospective carry the project', function (): void {
    $rows = knowledgeKindListsFixture();

    knowledgeKindListsProjectTab($rows['project'])
        ->assertCanSeeTableRecords([$rows['article']])
        ->assertCanNotSeeTableRecords([$rows['incident'], $rows['page'], $rows['retrospective']])
        ->assertDontSee('Example incident row')
        ->assertDontSee('Example sub-page row')
        ->assertDontSee('Example retrospective row');
});

it('counts in the folder tree only the general article', function (): void {
    $rows = knowledgeKindListsFixture();

    $tree = FolderTree::load();
    $node = $tree->node((string) $rows['folder']->getKey());

    expect($node)->not->toBeNull()
        ->and($node['count'] ?? null)->toBe(1);
});

it('keeps an archived incident out of the article list and the tabs when the archived switch is on', function (): void {
    $rows = knowledgeKindListsFixture();

    $archivedIncident = KnowledgeFixtures::archived(['kind' => ArticleKind::Incident, 'title' => 'Example archived incident row', 'client_id' => $rows['client']->id, 'project_id' => $rows['project']->id]);

    Livewire::test(ListKnowledgeArticles::class)
        ->filterTable('show_archived')
        ->assertCanSeeTableRecords([$rows['article']])
        ->assertCanNotSeeTableRecords([$archivedIncident, $rows['incident'], $rows['page'], $rows['retrospective']]);

    knowledgeKindListsClientTab($rows['client'])
        ->filterTable('show_archived')
        ->assertCanNotSeeTableRecords([$archivedIncident, $rows['incident'], $rows['page'], $rows['retrospective']]);

    knowledgeKindListsProjectTab($rows['project'])
        ->filterTable('show_archived')
        ->assertCanNotSeeTableRecords([$archivedIncident, $rows['incident'], $rows['page'], $rows['retrospective']]);
});
