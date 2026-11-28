<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Client;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Projects\Actions\CreateProject;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Filament\Resources\ProjectResource\Pages\ViewProject;
use App\Filament\Resources\RetrospectiveResource;
use App\Filament\Resources\RetrospectiveResource\Pages\ListRetrospectives;
use App\Filament\Resources\RetrospectiveResource\Pages\ViewRetrospective;
use Filament\Facades\Filament;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;

/*
 * The retrospective screens of the Admin (RETRO-01, RETRO-03, RETRO-04, NAV-01; D-15 to D-19): the create or open button
 * of the project detail, the Retrospektivy list, the view screen with the time overview and its Refresh action, the
 * version screens, the refusal to restore a second live retrospective and the refusal of a Partner. Every name is
 * fictional. Helpers carry the prefix `retrospectiveScreens`, because Pest loads every test file into one namespace.
 */

/**
 * Runs the callback without the Partner scope, to read what the tests assert on.
 *
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
function retrospectiveScreensSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

/**
 * A project written through the domain Action, with an estimate of four hours unless the overrides say otherwise.
 *
 * @param  array<string, mixed>  $overrides
 */
function retrospectiveScreensProject(string $key = 'WEB', ?Client $client = null, array $overrides = []): Project
{
    return retrospectiveScreensSystem(static fn (): Project => app(CreateProject::class)->handle($client ?? Client::factory()->create(), [
        'name' => 'Example web',
        'key' => $key,
        'billing_type' => 'hourly',
        'estimate_hours' => '4',
        ...$overrides,
    ]));
}

/**
 * The project detail page of the Admin.
 */
function retrospectiveScreensProjectPage(Project $project): Testable
{
    return Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()]);
}

/**
 * The live retrospectives of a project, archived ones excluded.
 *
 * @return list<KnowledgeArticle>
 */
function retrospectiveScreensLive(Project $project): array
{
    return retrospectiveScreensSystem(static fn (): array => KnowledgeArticle::query()
        ->where('kind', 'retrospective')
        ->where('project_id', $project->getKey())
        ->get()
        ->all());
}

/**
 * Every label of the navigation of the signed-in user: the groups and their items.
 *
 * @return list<string>
 */
function retrospectiveScreensNavigationLabels(): array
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

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(Canary::admin());
});

it('creates the retrospective from the project detail and lands on it with the four section headings', function (): void {
    $project = retrospectiveScreensProject();

    $page = retrospectiveScreensProjectPage($project)
        ->assertActionVisible('retrospective')
        ->assertSee('Vytvořit retrospektivu')
        ->callAction('retrospective')
        ->assertNotified('Retrospektiva vytvořena');

    $live = retrospectiveScreensLive($project);

    expect($live)->toHaveCount(1);

    $page->assertRedirect(RetrospectiveResource::getUrl('view', ['record' => $live[0]]));

    Livewire::test(ViewRetrospective::class, ['record' => $live[0]->getKey()])
        ->assertSee('Popis a výstup')
        ->assertSee('Co se povedlo')
        ->assertSee('Co jsme se naučili')
        ->assertSee('Co udělat lépe');
});

it('opens the same retrospective when the button is pressed again, also from a second tab', function (): void {
    $project = retrospectiveScreensProject();

    $first = retrospectiveScreensProjectPage($project);
    $second = retrospectiveScreensProjectPage($project);

    $first->callAction('retrospective')->assertNotified('Retrospektiva vytvořena');

    $live = retrospectiveScreensLive($project);
    $url = RetrospectiveResource::getUrl('view', ['record' => $live[0]]);

    // The stale second tab still shows the create wording; pressing it opens the live one.
    $second->callAction('retrospective')
        ->assertNotified('Projekt už má retrospektivu, otevírám ji')
        ->assertRedirect($url);

    retrospectiveScreensProjectPage($project)
        ->assertSee('Otevřít retrospektivu')
        ->callAction('retrospective')
        ->assertRedirect($url);

    expect(retrospectiveScreensLive($project))->toHaveCount(1);
});

it('shows no button for an archived project without a retrospective and the open button for one with a live retrospective', function (): void {
    $without = retrospectiveScreensProject('AAA');
    $with = retrospectiveScreensProject('BBB');
    KnowledgeFixtures::retrospective($with, ['title' => 'Example archived project retrospective']);

    retrospectiveScreensSystem(static function () use ($without, $with): void {
        $without->delete();
        $with->delete();
    });

    retrospectiveScreensProjectPage($without)->assertActionHidden('retrospective');
    retrospectiveScreensProjectPage($with)->assertActionVisible('retrospective')->assertSee('Otevřít retrospektivu');
});

it('lists retrospectives only, with the project, and leaves out articles, incidents and sub-pages', function (): void {
    $project = retrospectiveScreensProject();
    $retrospective = KnowledgeFixtures::retrospective($project, ['title' => 'Example listed retrospective']);
    $general = KnowledgeFixtures::article(['title' => 'Example general article']);
    $incident = KnowledgeFixtures::incident(['title' => 'Example listed incident']);
    $subPage = KnowledgeFixtures::incidentPage($incident);

    $this->get(RetrospectiveResource::getUrl('index'))->assertOk();

    Livewire::test(ListRetrospectives::class)
        ->assertCanSeeTableRecords([$retrospective])
        ->assertCanNotSeeTableRecords([$general, $incident, $subPage])
        ->assertSee('WEB · Example web')
        ->assertSee('Example listed retrospective');
});

it('shows an archived retrospective in the list only with the archived switch', function (): void {
    $active = KnowledgeFixtures::retrospective(retrospectiveScreensProject('AAA'), ['title' => 'Example active retrospective']);
    $other = retrospectiveScreensProject('BBB');
    $archived = KnowledgeFixtures::archived([
        'kind' => ArticleKind::Retrospective,
        'title' => 'Example archived retrospective',
        'client_id' => $other->client_id,
        'project_id' => $other->getKey(),
    ]);

    Livewire::test(ListRetrospectives::class)
        ->assertCanSeeTableRecords([$active])
        ->assertCanNotSeeTableRecords([$archived])
        ->filterTable('show_archived')
        ->assertCanSeeTableRecords([$active, $archived]);
});

it('gives the Admin a Retrospektivy entry', function (): void {
    expect(retrospectiveScreensNavigationLabels())->toContain('Retrospektivy');
});

it('gives a Partner no Retrospektivy entry', function (): void {
    $this->actingAs(Canary::partnerFor(Canary::twoClients()[0]));

    expect(retrospectiveScreensNavigationLabels())->not->toContain('Retrospektivy');
});

it('answers a Partner with 403 on the retrospective URLs and shows nothing of it on the Partner project page', function (): void {
    $client = Client::factory()->create();
    $project = retrospectiveScreensProject('PRT', $client, ['client_visible' => true]);
    $retrospective = KnowledgeFixtures::retrospective($project, ['title' => Canary::canary('retrospective_screen'), 'body_md' => Canary::canary('retrospective_body')]);

    $urls = [
        RetrospectiveResource::getUrl('index'),
        RetrospectiveResource::getUrl('view', ['record' => $retrospective->getKey()]),
        RetrospectiveResource::getUrl('versions', ['record' => $retrospective->getKey()]),
        RetrospectiveResource::getUrl('version', ['record' => $retrospective->getKey(), 'version' => 1]),
        RetrospectiveResource::getUrl('compare', ['record' => $retrospective->getKey()]),
    ];

    foreach ($urls as $url) {
        $this->get($url)->assertOk();
    }

    $this->actingAs(Canary::partnerFor($client->getKey()));

    foreach ($urls as $url) {
        $content = (string) $this->get($url)->assertForbidden()->getContent();

        expect($content)->not->toContain(Canary::canary('retrospective_screen'))
            ->and($content)->not->toContain(Canary::canary('retrospective_body'));
    }

    $page = (string) $this->get(route('filament.admin.resources.my-projects.view', ['record' => $project->id]))->assertOk()->getContent();

    expect(mb_strtolower($page))->not->toContain('retrospektiv')
        ->and($page)->not->toContain(Canary::canary('retrospective_screen'));
});
