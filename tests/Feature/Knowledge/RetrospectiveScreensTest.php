<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Client;
use App\Domain\Knowledge\Actions\CreateRetrospective;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Knowledge\Models\RetrospectiveTimeOverview;
use App\Domain\Projects\Actions\CreateProject;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Filament\Resources\IncidentResource\Pages\ViewIncident;
use App\Filament\Resources\KnowledgeArticleResource;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ViewKnowledgeArticle;
use App\Filament\Resources\ProjectResource\Pages\ViewProject;
use App\Filament\Resources\RetrospectiveResource;
use App\Filament\Resources\RetrospectiveResource\Pages\CompareRetrospectiveVersions;
use App\Filament\Resources\RetrospectiveResource\Pages\ListRetrospectives;
use App\Filament\Resources\RetrospectiveResource\Pages\ListRetrospectiveVersions;
use App\Filament\Resources\RetrospectiveResource\Pages\ViewRetrospective;
use App\Filament\Resources\RetrospectiveResource\Pages\ViewRetrospectiveVersion;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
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
    $this->admin = Canary::admin();
    $this->actingAs($this->admin);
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

it('answers a Partner with 404 on the retrospective view URL and 403 on the other retrospective URLs and shows nothing of it', function (): void {
    $client = Client::factory()->create();
    $project = retrospectiveScreensProject('PRT', $client, ['client_visible' => true]);
    $retrospective = KnowledgeFixtures::retrospective($project, ['title' => Canary::canary('retrospective_screen'), 'body_md' => Canary::canary('retrospective_body')]);

    $urls = [
        'index' => RetrospectiveResource::getUrl('index'),
        'view' => RetrospectiveResource::getUrl('view', ['record' => $retrospective->getKey()]),
        'versions' => RetrospectiveResource::getUrl('versions', ['record' => $retrospective->getKey()]),
        'version' => RetrospectiveResource::getUrl('version', ['record' => $retrospective->getKey(), 'version' => 1]),
        'compare' => RetrospectiveResource::getUrl('compare', ['record' => $retrospective->getKey()]),
    ];

    foreach ($urls as $url) {
        $this->get($url)->assertOk();
    }

    $this->actingAs(Canary::partnerFor($client->getKey()));

    foreach ($urls as $name => $url) {
        $response = $this->get($url);

        // The view screen is on the export path (D-18 as owner-resolved 2026-11-29, PD-23-17): 404 for a non-Admin;
        // every other retrospective screen keeps the project-wide 403.
        if ($name === 'view') {
            $response->assertNotFound();
        } else {
            $response->assertForbidden();
        }

        $content = (string) $response->getContent();

        expect($content)->not->toContain(Canary::canary('retrospective_screen'))
            ->and($content)->not->toContain(Canary::canary('retrospective_body'));
    }
});

it('shows a Partner no retrospective on the project page', function (): void {
    $client = Client::factory()->create();
    $project = retrospectiveScreensProject('PRT', $client, ['client_visible' => true]);
    KnowledgeFixtures::retrospective($project, ['title' => Canary::canary('retrospective_screen'), 'body_md' => Canary::canary('retrospective_body')]);

    $this->actingAs(Canary::partnerFor($client->getKey()));

    $page = (string) $this->get(route('filament.admin.resources.my-projects.view', ['record' => $project->id]))->assertOk()->getContent();

    expect(mb_strtolower($page))->not->toContain('retrospektiv')
        ->and($page)->not->toContain(Canary::canary('retrospective_screen'));
});

/**
 * The stored overview of a retrospective written directly: worked 5:30 (billed 3:30, unbilled 1:15, non-billable 0:45)
 * against an estimate of 4:00, computed one minute ago. The overrides win; they must keep the sums valid.
 *
 * @param  array<string, mixed>  $attributes
 */
function retrospectiveScreensOverview(KnowledgeArticle $retrospective, array $attributes = []): RetrospectiveTimeOverview
{
    return retrospectiveScreensSystem(static function () use ($retrospective, $attributes): RetrospectiveTimeOverview {
        $overview = RetrospectiveTimeOverview::query()->where('retrospective_id', $retrospective->getKey())->first() ?? new RetrospectiveTimeOverview;

        $overview->forceFill([
            'retrospective_id' => $retrospective->getKey(),
            'retrospective_kind' => 'retrospective',
            'worked_seconds' => 19800,
            'billed_seconds' => 12600,
            'unbilled_seconds' => 4500,
            'non_billable_seconds' => 2700,
            'estimate_seconds' => 14400,
            'computed_at' => CarbonImmutable::now()->subMinute(),
            ...$attributes,
        ])->save();

        return $overview;
    });
}

/**
 * The stored overview rows of a retrospective.
 */
function retrospectiveScreensOverviewCount(KnowledgeArticle $retrospective): int
{
    return retrospectiveScreensSystem(static fn (): int => RetrospectiveTimeOverview::query()->where('retrospective_id', $retrospective->getKey())->count());
}

/**
 * The number of stored versions of an article.
 */
function retrospectiveScreensVersionCount(KnowledgeArticle $retrospective): int
{
    return retrospectiveScreensSystem(static fn (): int => KnowledgeArticleVersion::query()->where('article_id', $retrospective->getKey())->count());
}

/**
 * A finished, billable, unbilled entry of the signed-in Admin on the project, from UTC instants.
 */
function retrospectiveScreensEntry(Project $project, string $start, string $end): TimeEntry
{
    return retrospectiveScreensSystem(static fn (): TimeEntry => TimeEntry::factory()->forProject($project)->create([
        'user_id' => test()->admin->id,
        'started_at' => CarbonImmutable::parse($start, 'UTC'),
        'ended_at' => CarbonImmutable::parse($end, 'UTC'),
    ])->refresh());
}

/**
 * The Refresh action of the overview section.
 */
function retrospectiveScreensRefresh(): TestAction
{
    return TestAction::make('refreshOverview')->schemaComponent('overview');
}

it('shows the time overview with the figures, the difference to the estimate, the computation time and its age', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-28 12:00:00', 'UTC'));

    $retrospective = KnowledgeFixtures::retrospective(retrospectiveScreensProject());
    retrospectiveScreensOverview($retrospective);

    Livewire::test(ViewRetrospective::class, ['record' => $retrospective->getKey()])
        ->assertSee('Přehled času')
        ->assertSee('Odpracováno')
        ->assertSee('5:30')
        ->assertSee('Vyfakturováno')
        ->assertSee('3:30')
        ->assertSee('Nevyfakturováno')
        ->assertSee('1:15')
        ->assertSee('Nefakturovatelné')
        ->assertSee('0:45')
        ->assertSee('Odhad')
        ->assertSee('4:00')
        ->assertSee('o 1:30 více')
        ->assertSee('Spočítáno')
        ->assertSee('před 1 minutou')
        ->assertSee('Běžící časovač se započítá do okamžiku výpočtu.');
});

it('says under the estimate and on the estimate in words', function (): void {
    $retrospective = KnowledgeFixtures::retrospective(retrospectiveScreensProject());

    retrospectiveScreensOverview($retrospective, ['estimate_seconds' => 21600]);
    Livewire::test(ViewRetrospective::class, ['record' => $retrospective->getKey()])->assertSee('o 0:30 méně');

    retrospectiveScreensOverview($retrospective, ['estimate_seconds' => 19800]);
    Livewire::test(ViewRetrospective::class, ['record' => $retrospective->getKey()])->assertSee('přesně podle odhadu');
});

it('shows Bez odhadu and no difference line for a project without an estimate', function (): void {
    $retrospective = KnowledgeFixtures::retrospective(retrospectiveScreensProject('WEB', null, ['estimate_hours' => null]));
    retrospectiveScreensOverview($retrospective, ['estimate_seconds' => null]);

    Livewire::test(ViewRetrospective::class, ['record' => $retrospective->getKey()])
        ->assertSee('Bez odhadu')
        ->assertDontSee('Proti odhadu');
});

it('recomputes the overview on Přepočítat without writing a version', function (): void {
    $project = retrospectiveScreensProject();
    $retrospective = app(CreateRetrospective::class)->handle($this->admin, $project)->article;

    expect(retrospectiveScreensVersionCount($retrospective))->toBe(1);

    retrospectiveScreensEntry($project, '2026-10-13 08:00:00', '2026-10-13 09:00:00');

    Livewire::test(ViewRetrospective::class, ['record' => $retrospective->getKey()])
        ->assertActionVisible(retrospectiveScreensRefresh())
        ->callAction(retrospectiveScreensRefresh())
        ->assertNotified('Přehled času přepočítán')
        ->assertSee('1:00');

    $row = retrospectiveScreensSystem(static fn (): RetrospectiveTimeOverview => RetrospectiveTimeOverview::query()->where('retrospective_id', $retrospective->getKey())->sole());

    expect($row->worked_seconds)->toBe(3600)
        ->and($row->unbilled_seconds)->toBe(3600)
        ->and(retrospectiveScreensVersionCount($retrospective))->toBe(1)
        ->and(retrospectiveScreensOverviewCount($retrospective))->toBe(1);
});

it('hides Přepočítat on an archived retrospective', function (): void {
    $project = retrospectiveScreensProject();
    $archived = KnowledgeFixtures::archived([
        'kind' => ArticleKind::Retrospective,
        'title' => 'Example archived overview retrospective',
        'client_id' => $project->client_id,
        'project_id' => $project->getKey(),
    ]);
    retrospectiveScreensOverview($archived);

    Livewire::test(ViewRetrospective::class, ['record' => $archived->getKey()])
        ->assertSee('Přehled času')
        ->assertDontSee('Přepočítat');
});

it('shows no money on the overview and keeps every figure out of the body', function (): void {
    $project = retrospectiveScreensProject();
    $retrospective = app(CreateRetrospective::class)->handle($this->admin, $project)->article;
    retrospectiveScreensEntry($project, '2026-10-13 08:00:00', '2026-10-13 09:00:00');

    $html = Livewire::test(ViewRetrospective::class, ['record' => $retrospective->getKey()])
        ->callAction(retrospectiveScreensRefresh())
        ->html();

    expect($html)->not->toContain('Kč')
        ->and($html)->not->toContain('CZK')
        ->and($html)->not->toContain('EUR')
        ->and($html)->not->toContain('Sazba');

    $stored = retrospectiveScreensSystem(static fn (): KnowledgeArticle => KnowledgeArticle::query()->findOrFail($retrospective->getKey()));

    foreach (['Popis a výstup', 'Co se povedlo', 'Co jsme se naučili', 'Co udělat lépe'] as $heading) {
        expect($stored->body_md)->toContain('## '.$heading);
    }

    expect($stored->body_md)->not->toContain('1:00')
        ->and($stored->body_md)->not->toContain('Odpracováno');
});

it('writes the overview once when a retrospective without one is opened', function (): void {
    $retrospective = KnowledgeFixtures::retrospective(retrospectiveScreensProject());

    expect(retrospectiveScreensOverviewCount($retrospective))->toBe(0);

    Livewire::test(ViewRetrospective::class, ['record' => $retrospective->getKey()])->assertSee('Odpracováno');
    Livewire::test(ViewRetrospective::class, ['record' => $retrospective->getKey()])->assertSee('Odpracováno');

    expect(retrospectiveScreensOverviewCount($retrospective))->toBe(1);
});

it('opens the versions list, one version and the compare screen under the retrospective URLs', function (): void {
    $retrospective = KnowledgeFixtures::retrospective(retrospectiveScreensProject(), ['title' => 'Example history retrospective', 'body_md' => 'Example first body']);
    retrospectiveScreensOverview($retrospective);

    $versions = RetrospectiveResource::getUrl('versions', ['record' => $retrospective]);
    $version = RetrospectiveResource::getUrl('version', ['record' => $retrospective, 'version' => 1]);
    $compare = RetrospectiveResource::getUrl('compare', ['record' => $retrospective]);

    foreach ([$versions, $version, $compare] as $url) {
        expect($url)->toContain('/retrospectives/');
        $this->get($url)->assertOk();
    }

    $this->get($version)->assertSee('Example first body');
});

it('keeps Zobrazit, Upravit and Verze in the sub-navigation and Verze active on its own screens', function (): void {
    $retrospective = KnowledgeFixtures::retrospective(retrospectiveScreensProject());
    retrospectiveScreensOverview($retrospective);

    foreach ([ViewRetrospective::class, ListRetrospectiveVersions::class] as $page) {
        $items = Livewire::test($page, ['record' => $retrospective->getKey()])->instance()->getSubNavigation();
        $labels = array_values(array_map(
            static fn (NavigationItem $item): string => (string) $item->getLabel(),
            array_filter($items, static fn (mixed $item): bool => $item instanceof NavigationItem),
        ));

        expect($labels)->toBe(['Zobrazit', 'Upravit', 'Verze']);
    }

    expect(ListRetrospectiveVersions::getNavigationItemActiveRoutePattern())
        ->toContain(ListRetrospectiveVersions::getRouteName())
        ->toContain(ViewRetrospectiveVersion::getRouteName())
        ->toContain(CompareRetrospectiveVersions::getRouteName())
        ->and(ListRetrospectiveVersions::getRouteName())->toContain('.resources.retrospectives.');
});

/**
 * An archived retrospective A and a live retrospective B of one project, in that order (the one-live index allows it).
 *
 * @return array{0: KnowledgeArticle, 1: KnowledgeArticle}
 */
function retrospectiveScreensArchivedAndLive(): array
{
    $project = retrospectiveScreensProject();
    $archived = KnowledgeFixtures::archived([
        'kind' => ArticleKind::Retrospective,
        'title' => 'Example archived first retrospective',
        'client_id' => $project->client_id,
        'project_id' => $project->getKey(),
    ]);
    $live = KnowledgeFixtures::retrospective($project, ['title' => 'Example live second retrospective']);

    return [$archived, $live];
}

/**
 * Whether the stored row is archived.
 */
function retrospectiveScreensIsArchived(KnowledgeArticle $article): bool
{
    return retrospectiveScreensSystem(static fn (): bool => KnowledgeArticle::query()->withTrashed()->findOrFail($article->getKey())->trashed());
}

it('refuses to restore a retrospective while another is live, from the list row, with a link to the live one', function (): void {
    [$archived, $live] = retrospectiveScreensArchivedAndLive();

    Livewire::test(ListRetrospectives::class)
        ->filterTable('show_archived')
        ->callTableAction('restore', $archived)
        ->assertNotified('Retrospektivu nejde obnovit');

    // The notification link is checked in the browser pass of the phase; here the refusal itself is the contract.
    expect($live->exists)->toBeTrue()
        ->and(retrospectiveScreensIsArchived($archived))->toBeTrue();
});

it('refuses to restore a retrospective while another is live, from the view header', function (): void {
    [$archived] = retrospectiveScreensArchivedAndLive();

    Livewire::test(ViewRetrospective::class, ['record' => $archived->getKey()])
        ->assertActionVisible('restore')
        ->callAction('restore')
        ->assertNotified('Retrospektivu nejde obnovit');

    expect(retrospectiveScreensIsArchived($archived))->toBeTrue();
});

it('restores an archived retrospective when no other is live, and an archived general article as before', function (): void {
    $project = retrospectiveScreensProject();
    $archived = KnowledgeFixtures::archived([
        'kind' => ArticleKind::Retrospective,
        'title' => 'Example restorable retrospective',
        'client_id' => $project->client_id,
        'project_id' => $project->getKey(),
    ]);

    Livewire::test(ViewRetrospective::class, ['record' => $archived->getKey()])
        ->callAction('restore')
        ->assertNotified('Článek byl obnoven');

    expect(retrospectiveScreensIsArchived($archived))->toBeFalse();

    $general = KnowledgeFixtures::archived(['title' => 'Example restorable article']);

    Livewire::test(ViewKnowledgeArticle::class, ['record' => $general->getKey()])
        ->callAction('restore')
        ->assertNotified('Článek byl obnoven');

    expect(retrospectiveScreensIsArchived($general))->toBeFalse();

    $incident = KnowledgeFixtures::archived(['kind' => ArticleKind::Incident, 'title' => 'Example restorable incident']);

    Livewire::test(ViewIncident::class, ['record' => $incident->getKey()])
        ->callAction('restore')
        ->assertNotified('Článek byl obnoven');

    expect(retrospectiveScreensIsArchived($incident))->toBeFalse();
});

it('answers 404 for another kind under the retrospective URLs and for a retrospective under the article URLs', function (): void {
    $retrospective = KnowledgeFixtures::retrospective(retrospectiveScreensProject());
    $general = KnowledgeFixtures::article(['title' => 'Example kind article']);
    $incident = KnowledgeFixtures::incident(['title' => 'Example kind incident']);

    foreach (['view', 'versions'] as $name) {
        $this->get(RetrospectiveResource::getUrl($name, ['record' => $general->getKey()]))->assertNotFound();
        $this->get(RetrospectiveResource::getUrl($name, ['record' => $incident->getKey()]))->assertNotFound();
        $this->get(KnowledgeArticleResource::getUrl($name, ['record' => $retrospective->getKey()]))->assertNotFound();
    }
});
