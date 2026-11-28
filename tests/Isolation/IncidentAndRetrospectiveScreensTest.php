<?php

declare(strict_types=1);

use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Filament\Partner\Resources\PartnerProjectResource;
use App\Filament\Resources\IncidentResource;
use App\Filament\Resources\IncidentResource\Pages\ViewIncident;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentActionsRelationManager;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentCausesRelationManager;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentFollowUpsRelationManager;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentTimelineRelationManager;
use App\Filament\Resources\RetrospectiveResource;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;

/*
 * The screens of incidents and retrospectives are closed to a Partner (D-19, INC-06, RETRO-04; ROADMAP success
 * criterion 5): a 403 (not a 404) on every incident and retrospective URL for a Partner of the very client the data
 * belongs to and for a Partner without a client, each refusal paired with the Admin opening the same URL, a guest sent
 * to the login page, every post-mortem section component of the hub refused when mounted directly, and nothing of a
 * retrospective or an incident on the Partner's own project page. Every text is fictional or a runtime canary.
 * Helpers carry the prefix `incidentAndRetrospectiveScreens`, because Pest loads every test file into one namespace.
 */

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

/**
 * A client-visible project of a fresh client, as the system creates it.
 */
function incidentAndRetrospectiveScreensProject(): Project
{
    return app(PartnerContext::class)->runAsSystem(static fn (): Project => Project::factory()->visible()->create());
}

/**
 * The rows the URLs are built from: an incident hub and a retrospective of the project, both carrying the client of the
 * project and canary texts, and an archived incident. Written by the fixtures, so no user has to be signed in.
 *
 * @return array{project: Project, hub: KnowledgeArticle, archivedHub: KnowledgeArticle, retrospective: KnowledgeArticle}
 */
function incidentAndRetrospectiveScreensRows(): array
{
    $project = incidentAndRetrospectiveScreensProject();

    $hub = KnowledgeFixtures::incident([
        'title' => Canary::canary('incident_screen'),
        'body_md' => Canary::canary('incident_body'),
        'client_id' => $project->client_id,
        'project_id' => $project->getKey(),
    ]);
    $archivedHub = KnowledgeFixtures::archived([
        'kind' => ArticleKind::Incident,
        'title' => Canary::canary('incident_archived_screen'),
        'body_md' => Canary::canary('incident_archived_body'),
        'client_id' => $project->client_id,
    ]);
    $retrospective = KnowledgeFixtures::retrospective($project, [
        'title' => Canary::canary('retrospective_screen'),
        'body_md' => Canary::canary('retrospective_body'),
    ]);

    return ['project' => $project, 'hub' => $hub, 'archivedHub' => $archivedHub, 'retrospective' => $retrospective];
}

/**
 * The URLs of the screens of the incident resource for a live hub, as the Admin opens them.
 *
 * @param  array{project: Project, hub: KnowledgeArticle, archivedHub: KnowledgeArticle, retrospective: KnowledgeArticle}  $rows
 * @return array<string, string>
 */
function incidentAndRetrospectiveScreensIncidentUrls(array $rows): array
{
    $key = $rows['hub']->getKey();

    return [
        'incident list' => IncidentResource::getUrl('index'),
        'incident create' => IncidentResource::getUrl('create'),
        'incident hub' => IncidentResource::getUrl('view', ['record' => $key]),
        'incident edit' => IncidentResource::getUrl('edit', ['record' => $key]),
        'incident versions' => IncidentResource::getUrl('versions', ['record' => $key]),
        'incident version 1' => IncidentResource::getUrl('version', ['record' => $key, 'version' => 1]),
        'incident compare' => IncidentResource::getUrl('compare', ['record' => $key]),
    ];
}

/**
 * The URLs of the screens of the retrospective resource, as the Admin opens them.
 *
 * @param  array{project: Project, hub: KnowledgeArticle, archivedHub: KnowledgeArticle, retrospective: KnowledgeArticle}  $rows
 * @return array<string, string>
 */
function incidentAndRetrospectiveScreensRetrospectiveUrls(array $rows): array
{
    $key = $rows['retrospective']->getKey();

    return [
        'retrospective list' => RetrospectiveResource::getUrl('index'),
        'retrospective view' => RetrospectiveResource::getUrl('view', ['record' => $key]),
        'retrospective versions' => RetrospectiveResource::getUrl('versions', ['record' => $key]),
        'retrospective version 1' => RetrospectiveResource::getUrl('version', ['record' => $key, 'version' => 1]),
        'retrospective compare' => RetrospectiveResource::getUrl('compare', ['record' => $key]),
    ];
}

/**
 * The URLs of an archived incident, which a Partner is refused as well. The Admin gets 404 on its edit URL.
 *
 * @param  array{project: Project, hub: KnowledgeArticle, archivedHub: KnowledgeArticle, retrospective: KnowledgeArticle}  $rows
 * @return array<string, string>
 */
function incidentAndRetrospectiveScreensArchivedUrls(array $rows): array
{
    $key = $rows['archivedHub']->getKey();

    return [
        'archived incident hub' => IncidentResource::getUrl('view', ['record' => $key]),
        'archived incident edit' => IncidentResource::getUrl('edit', ['record' => $key]),
        'archived incident versions' => IncidentResource::getUrl('versions', ['record' => $key]),
        'archived incident version 1' => IncidentResource::getUrl('version', ['record' => $key, 'version' => 1]),
        'archived incident compare' => IncidentResource::getUrl('compare', ['record' => $key]),
    ];
}

it('lets the Admin open every incident and retrospective URL', function (): void {
    $rows = incidentAndRetrospectiveScreensRows();

    $this->actingAs(Canary::admin());

    foreach ([...incidentAndRetrospectiveScreensIncidentUrls($rows), ...incidentAndRetrospectiveScreensRetrospectiveUrls($rows)] as $url) {
        $this->get($url)->assertOk();
    }
});

it('answers a Partner of the client of the data with 403 on every incident and retrospective URL and shows no text of them', function (): void {
    $rows = incidentAndRetrospectiveScreensRows();
    $urls = [
        ...incidentAndRetrospectiveScreensIncidentUrls($rows),
        ...incidentAndRetrospectiveScreensRetrospectiveUrls($rows),
        ...incidentAndRetrospectiveScreensArchivedUrls($rows),
    ];

    $this->actingAs(Canary::partnerFor((string) $rows['project']->client_id));

    foreach ($urls as $label => $url) {
        $content = (string) $this->get($url)->assertForbidden()->getContent();

        expect(str_contains($content, (string) $rows['hub']->incidentReference()))->toBeFalse("{$label} leaks the incident number");

        foreach (['incident_screen', 'incident_body', 'incident_archived_screen', 'incident_archived_body', 'retrospective_screen', 'retrospective_body'] as $name) {
            expect(str_contains($content, 'CANARY_'.$name.'_'))->toBeFalse("{$label} leaks {$name}");
        }
    }
});

it('answers a Partner without a client with 403 on every incident and retrospective URL', function (): void {
    $rows = incidentAndRetrospectiveScreensRows();
    $urls = [
        ...incidentAndRetrospectiveScreensIncidentUrls($rows),
        ...incidentAndRetrospectiveScreensRetrospectiveUrls($rows),
        ...incidentAndRetrospectiveScreensArchivedUrls($rows),
    ];

    $this->actingAs(Canary::partnerFor(null));

    foreach ($urls as $url) {
        $this->get($url)->assertForbidden();
    }
});

it('answers a user without a role with 403 on every incident and retrospective URL', function (): void {
    $rows = incidentAndRetrospectiveScreensRows();
    $urls = [...incidentAndRetrospectiveScreensIncidentUrls($rows), ...incidentAndRetrospectiveScreensRetrospectiveUrls($rows)];

    $this->actingAs(Canary::userWithoutRole((string) $rows['project']->client_id));

    foreach ($urls as $url) {
        $this->get($url)->assertForbidden();
    }
});

it('sends a guest to the login page from every incident and retrospective URL', function (): void {
    $rows = incidentAndRetrospectiveScreensRows();
    $urls = [...incidentAndRetrospectiveScreensIncidentUrls($rows), ...incidentAndRetrospectiveScreensRetrospectiveUrls($rows)];

    foreach ($urls as $url) {
        $this->get($url)->assertRedirectContains('/admin/login');
    }
});

it('refuses a Partner each of the four post-mortem section components of a hub when it is mounted directly', function (): void {
    $rows = incidentAndRetrospectiveScreensRows();
    $managers = [
        IncidentCausesRelationManager::class,
        IncidentTimelineRelationManager::class,
        IncidentActionsRelationManager::class,
        IncidentFollowUpsRelationManager::class,
    ];

    foreach ([Canary::partnerFor((string) $rows['project']->client_id), Canary::partnerFor(null)] as $partner) {
        $this->actingAs($partner);

        foreach ($managers as $manager) {
            expect($manager::canViewForRecord($rows['hub'], ViewIncident::class))->toBeFalse($manager);

            Livewire::test($manager, ['ownerRecord' => $rows['hub'], 'pageClass' => ViewIncident::class])->assertForbidden();
        }
    }

    // The same four open for the Admin.
    $this->actingAs(Canary::admin());

    foreach ($managers as $manager) {
        expect($manager::canViewForRecord($rows['hub'], ViewIncident::class))->toBeTrue($manager);
    }
});

it('shows a Partner nothing of a retrospective, its overview or a linked incident on the own project page', function (): void {
    $rows = incidentAndRetrospectiveScreensRows();

    $this->actingAs(Canary::partnerFor((string) $rows['project']->client_id));

    $page = (string) $this->get(PartnerProjectResource::getUrl('view', ['record' => $rows['project']->getKey()]))->assertOk()->getContent();

    // The project page itself is the Partner's own and opens; only the new rows must be absent.
    foreach ([
        'retrospective_screen',
        'retrospective_body',
        'incident_screen',
        'incident_body',
    ] as $name) {
        expect(str_contains($page, 'CANARY_'.$name.'_'))->toBeFalse("the project page leaks {$name}");
    }

    foreach ([
        'Popis a výstup',
        'Co se povedlo',
        'Co jsme se naučili',
        'Co udělat lépe',
        'Přehled času',
        'Odpracováno',
        'Přepočítat',
        'Vytvořit retrospektivu',
        'Otevřít retrospektivu',
        (string) $rows['hub']->incidentReference(),
    ] as $text) {
        expect(str_contains($page, $text))->toBeFalse("the project page shows {$text}");
    }

    expect(mb_strtolower($page))->not->toContain('retrospektiv');
});
