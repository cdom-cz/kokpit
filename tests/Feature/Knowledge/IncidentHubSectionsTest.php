<?php

declare(strict_types=1);

use App\Domain\Knowledge\Actions\ChangeIncidentActions;
use App\Domain\Knowledge\Actions\ChangeIncidentCauses;
use App\Domain\Knowledge\Actions\ChangeIncidentFollowUps;
use App\Domain\Knowledge\Actions\ChangeIncidentTimeline;
use App\Domain\Knowledge\Models\IncidentAction;
use App\Domain\Knowledge\Models\IncidentCause;
use App\Domain\Knowledge\Models\IncidentFollowUp;
use App\Domain\Knowledge\Models\IncidentTimelineEntry;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Activity;
use App\Filament\Resources\IncidentResource\Pages\ViewIncident;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentActionsRelationManager;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentCausesRelationManager;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentFollowUpsRelationManager;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentTimelineRelationManager;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;
use Tests\Support\SecretFixtures;

/*
 * The post-mortem sections of the incident hub (INC-02, INC-06; D-01, D-02, D-03, D-06, D-19; planning decisions PD-1
 * and PD-4): the causes, the timeline, the actions taken and the follow-ups, each a section of the hub holding its own
 * table component with an inline add, edit and delete through the row Actions, the screen side of the secret guard on
 * the texts, and the metadata dialog. Every text is fictional; secret-shaped samples come only from SecretFixtures,
 * assembled at runtime. Helpers carry the prefix `incidentHubSections`, because Pest loads every test file into one
 * namespace.
 */

/**
 * Runs the callback without the Partner scope, to read what the tests assert on.
 *
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
function incidentHubSectionsSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

/**
 * A relation manager as the hub embeds it: owner record the hub, page class the hub page.
 *
 * @param  class-string  $manager
 */
function incidentHubSectionsManager(string $manager, KnowledgeArticle $hub): Testable
{
    return Livewire::test($manager, ['ownerRecord' => $hub, 'pageClass' => ViewIncident::class]);
}

/**
 * The text of the mounted dialog's schema (the page html does not carry the modal of an action).
 */
function incidentHubSectionsModalText(Testable $manager): string
{
    return html_entity_decode(strip_tags((string) $manager->instance()->getSchema('mountedActionSchema0')->toHtml()), ENT_QUOTES | ENT_HTML5);
}

/**
 * The stored rows of a model of the entry tables that belong to an incident, oldest first.
 *
 * @param  class-string<Model>  $model
 * @return list<Model>
 */
function incidentHubSectionsRows(string $model, KnowledgeArticle $hub): array
{
    return incidentHubSectionsSystem(static fn (): array => $model::query()
        ->where('incident_id', $hub->getKey())
        ->orderBy('created_at')
        ->orderBy('id')
        ->get()
        ->all());
}

/**
 * The number of activity rows of the hub with the given event.
 */
function incidentHubSectionsEvents(KnowledgeArticle $hub, string $event): int
{
    return incidentHubSectionsSystem(static fn (): int => Activity::query()
        ->where('subject_id', $hub->getKey())
        ->where('event', $event)
        ->count());
}

/**
 * The stored hub row, archived ones included.
 */
function incidentHubSectionsHub(KnowledgeArticle $hub): KnowledgeArticle
{
    return incidentHubSectionsSystem(static fn (): KnowledgeArticle => KnowledgeArticle::query()->withTrashed()->findOrFail($hub->getKey()));
}

/**
 * Archives the hub, as the archive action does.
 */
function incidentHubSectionsArchive(KnowledgeArticle $hub): void
{
    incidentHubSectionsSystem(static function () use ($hub): void {
        $hub->delete();
    });
}

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $this->admin = Canary::admin();
    $this->actingAs($this->admin);
    $this->hub = KnowledgeFixtures::incident(['title' => 'Example hub incident', 'body_md' => 'Example description text']);
});

it('shows the metadata block, the causes section with its rows and then the description in that order', function (): void {
    app(ChangeIncidentCauses::class)->add($this->admin, $this->hub, 'confirmed', 'Example cause on the hub');

    Livewire::test(ViewIncident::class, ['record' => $this->hub->getRouteKey()])
        ->assertSeeInOrder(['Example system', 'Příčiny', 'Popis', 'Example description text'])
        ->assertSeeLivewire(IncidentCausesRelationManager::class);

    // The embedded manager loads its rows lazily, so the rows are read through the manager itself.
    incidentHubSectionsManager(IncidentCausesRelationManager::class, $this->hub)
        ->assertSee('Example cause on the hub')
        ->assertSee('Potvrzená');
});

it('adds, edits and deletes a cause inside the section through the Action', function (): void {
    $manager = incidentHubSectionsManager(IncidentCausesRelationManager::class, $this->hub);

    $manager
        ->callTableAction('create', null, ['state' => 'confirmed', 'text' => 'Example added cause'])
        ->assertNotified('Záznam přidán');

    $rows = incidentHubSectionsRows(IncidentCause::class, $this->hub);

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->text)->toBe('Example added cause')
        ->and($rows[0]->state->value)->toBe('confirmed')
        ->and(incidentHubSectionsEvents($this->hub, 'incident_entry_added'))->toBe(1);

    $manager
        ->callTableAction('edit', $rows[0], ['state' => 'ruled_out', 'text' => 'Example edited cause'])
        ->assertNotified('Záznam uložen');

    $stored = incidentHubSectionsRows(IncidentCause::class, $this->hub)[0];

    expect($stored->text)->toBe('Example edited cause')
        ->and($stored->state->value)->toBe('ruled_out')
        ->and(incidentHubSectionsEvents($this->hub, 'incident_entry_changed'))->toBe(1);

    $manager
        ->callTableAction('delete', $stored)
        ->assertNotified('Záznam smazán');

    expect(incidentHubSectionsRows(IncidentCause::class, $this->hub))->toBe([])
        ->and(incidentHubSectionsEvents($this->hub, 'incident_entry_removed'))->toBe(1)
        ->and(incidentHubSectionsHub($this->hub)->version_no)->toBe(1);
});

it('shows a field error under the dialog field and stores nothing for a blank text', function (): void {
    incidentHubSectionsManager(IncidentCausesRelationManager::class, $this->hub)
        ->callTableAction('create', null, ['state' => 'hypothesis', 'text' => ''])
        ->assertHasTableActionErrors(['text']);

    expect(incidentHubSectionsRows(IncidentCause::class, $this->hub))->toBe([]);
});

it('keeps the dialog open with the typed text when a Blocking secret is refused and names the rule and the line', function (): void {
    $secret = SecretFixtures::awsAccessKey();
    $text = "Example note about the incident\n".$secret;

    $manager = incidentHubSectionsManager(IncidentCausesRelationManager::class, $this->hub)
        ->callTableAction('create', null, ['state' => 'hypothesis', 'text' => $text])
        ->assertTableActionHalted('create');

    $needles = SecretFixtures::needles($secret);
    $html = incidentHubSectionsModalText($manager);

    expect(incidentHubSectionsRows(IncidentCause::class, $this->hub))->toBe([])
        ->and($manager->instance()->refusedEntryHash)->toBeNull()
        ->and($manager->instance()->entryGuardFindings)->toHaveCount(1)
        ->and($manager->instance()->entryGuardFindings[0]['field'])->toBe('text')
        ->and($manager->instance()->entryGuardFindings[0]['line'])->toBe(2)
        ->and($manager->instance()->entryGuardFindings[0]['severity'])->toBe('blocking')
        ->and(json_encode($manager->instance()->entryGuardFindings))->not->toContain($needles[0])
        ->and($html)->toContain('Text obsahuje tajný údaj a nejde uložit')
        ->and($html)->toContain('řádek 2')
        ->and($html)->not->toContain('Uložit i tak a označit incident jako citlivý');

    // Submitting the same text again does not pass either: a Blocking finding is refused whatever the acknowledgment.
    $manager->callMountedTableAction();

    expect(incidentHubSectionsRows(IncidentCause::class, $this->hub))->toBe([]);
});

it('offers a one-time save for an Ambiguous finding that marks the incident sensitive', function (): void {
    $text = "Example note about the incident\n".SecretFixtures::passwordAssignment();

    $manager = incidentHubSectionsManager(IncidentCausesRelationManager::class, $this->hub)
        ->callTableAction('create', null, ['state' => 'hypothesis', 'text' => $text])
        ->assertTableActionHalted('create');

    $html = incidentHubSectionsModalText($manager);

    expect(incidentHubSectionsRows(IncidentCause::class, $this->hub))->toBe([])
        ->and($manager->instance()->refusedEntryHash)->not->toBeNull()
        ->and($html)->toContain('Text může obsahovat tajný údaj')
        ->and($html)->toContain('Uložit i tak a označit incident jako citlivý');

    $manager
        ->fillForm(['acknowledge_secret' => true])
        ->callMountedTableAction()
        ->assertNotified('Záznam přidán');

    expect(incidentHubSectionsRows(IncidentCause::class, $this->hub))->toHaveCount(1)
        ->and(incidentHubSectionsHub($this->hub)->sensitive)->toBeTrue()
        ->and(incidentHubSectionsEvents($this->hub, 'secret_acknowledged'))->toBe(1)
        ->and($manager->instance()->refusedEntryHash)->toBeNull()
        ->and($manager->instance()->entryGuardFindings)->toBe([]);
});

it('does not acknowledge a text that was changed after the refusal', function (): void {
    $first = "Example note about the incident\n".SecretFixtures::passwordAssignment();
    $second = "Example other note\n".SecretFixtures::passwordAssignment();

    $manager = incidentHubSectionsManager(IncidentCausesRelationManager::class, $this->hub)
        ->callTableAction('create', null, ['state' => 'hypothesis', 'text' => $first])
        ->assertTableActionHalted('create');

    $firstHash = $manager->instance()->refusedEntryHash;

    $manager
        ->fillForm(['text' => $second, 'acknowledge_secret' => true])
        ->callMountedTableAction()
        ->assertTableActionHalted('create');

    expect(incidentHubSectionsRows(IncidentCause::class, $this->hub))->toBe([])
        ->and(incidentHubSectionsHub($this->hub)->sensitive)->toBeFalse()
        ->and(incidentHubSectionsEvents($this->hub, 'secret_acknowledged'))->toBe(0)
        ->and($manager->instance()->refusedEntryHash)->not->toBeNull()
        ->and($manager->instance()->refusedEntryHash)->not->toBe($firstHash);
});

it('hides the add, edit and delete actions of an archived incident', function (): void {
    $cause = app(ChangeIncidentCauses::class)->add($this->admin, $this->hub, 'hypothesis', 'Example cause before archiving');

    incidentHubSectionsArchive($this->hub);

    incidentHubSectionsManager(IncidentCausesRelationManager::class, incidentHubSectionsHub($this->hub))
        ->assertSee('Example cause before archiving')
        ->assertTableActionHidden('create')
        ->assertTableActionHidden('edit', $cause)
        ->assertTableActionHidden('delete', $cause);
});

it('refuses a Partner the causes manager', function (): void {
    $this->actingAs(Canary::partnerFor(Canary::twoClients()[0]));

    expect(incidentHubSectionsSystem(fn (): bool => IncidentCausesRelationManager::canViewForRecord($this->hub, ViewIncident::class)))->toBeFalse();

    incidentHubSectionsManager(IncidentCausesRelationManager::class, $this->hub)->assertForbidden();
});

it('lists the sections in the order of the hub: metadata, causes, timeline, actions taken, follow-ups, description', function (): void {
    app(ChangeIncidentCauses::class)->add($this->admin, $this->hub, 'hypothesis', 'Example cause row');
    app(ChangeIncidentTimeline::class)->add($this->admin, $this->hub, '2026-11-27 13:05', 'Example timeline row');
    app(ChangeIncidentActions::class)->add($this->admin, $this->hub, 'Example action row');
    app(ChangeIncidentFollowUps::class)->add($this->admin, $this->hub, 'Example follow-up row', null, null);

    Livewire::test(ViewIncident::class, ['record' => $this->hub->getRouteKey()])
        ->assertSeeInOrder([
            'Example system',
            'Příčiny',
            'Časová osa',
            'Provedené kroky',
            'Následné úkoly',
            'Popis',
            'Example description text',
        ])
        ->assertSeeLivewire(IncidentCausesRelationManager::class)
        ->assertSeeLivewire(IncidentTimelineRelationManager::class)
        ->assertSeeLivewire(IncidentActionsRelationManager::class)
        ->assertSeeLivewire(IncidentFollowUpsRelationManager::class);
});

it('stores a timeline time entered in the incident zone as UTC, lists it with the zone named and orders by time', function (): void {
    $manager = incidentHubSectionsManager(IncidentTimelineRelationManager::class, $this->hub);

    $manager->callTableAction('create', null, ['occurred_at' => '2026-11-27 14:05', 'text' => 'Example later entry'])->assertNotified('Záznam přidán');
    $manager->callTableAction('create', null, ['occurred_at' => '2026-11-27 09:30', 'text' => 'Example earlier entry'])->assertNotified('Záznam přidán');

    $rows = incidentHubSectionsRows(IncidentTimelineEntry::class, $this->hub);
    $byText = collect($rows)->keyBy('text');

    expect($rows)->toHaveCount(2)
        ->and($byText['Example later entry']->occurred_at->utc()->format('Y-m-d H:i'))->toBe('2026-11-27 13:05')
        ->and($byText['Example earlier entry']->occurred_at->utc()->format('Y-m-d H:i'))->toBe('2026-11-27 08:30');

    $manager
        ->assertCanSeeTableRecords([$byText['Example earlier entry'], $byText['Example later entry']], inOrder: true)
        ->assertSee('27. 11. 2026 14:05 (Europe/Prague)')
        ->assertSee('27. 11. 2026 09:30 (Europe/Prague)');
});

it('enters and shows a timeline time in a far zone of the incident', function (): void {
    $hub = KnowledgeFixtures::incident(['title' => 'Example far zone hub', 'occurred_timezone' => 'Pacific/Auckland']);
    $manager = incidentHubSectionsManager(IncidentTimelineRelationManager::class, $hub);

    $manager->callTableAction('create', null, ['occurred_at' => '2026-11-27 14:05', 'text' => 'Example far entry'])->assertNotified('Záznam přidán');

    expect(incidentHubSectionsRows(IncidentTimelineEntry::class, $hub)[0]->occurred_at->utc()->format('Y-m-d H:i'))->toBe('2026-11-27 01:05');

    $manager->assertSee('27. 11. 2026 14:05 (Pacific/Auckland)');
});

it('refuses a blank timeline time with a field error and stores nothing', function (): void {
    incidentHubSectionsManager(IncidentTimelineRelationManager::class, $this->hub)
        ->callTableAction('create', null, ['occurred_at' => null, 'text' => 'Example entry without time'])
        ->assertHasTableActionErrors(['occurred_at']);

    expect(incidentHubSectionsRows(IncidentTimelineEntry::class, $this->hub))->toBe([]);
});

it('adds, edits and deletes a timeline entry through the Action', function (): void {
    $manager = incidentHubSectionsManager(IncidentTimelineRelationManager::class, $this->hub);

    $manager->callTableAction('create', null, ['occurred_at' => '2026-11-27 14:05', 'text' => 'Example entry'])->assertNotified('Záznam přidán');

    $entry = incidentHubSectionsRows(IncidentTimelineEntry::class, $this->hub)[0];

    $manager->callTableAction('edit', $entry, ['occurred_at' => '2026-11-27 15:10', 'text' => 'Example changed entry'])->assertNotified('Záznam uložen');

    $stored = incidentHubSectionsRows(IncidentTimelineEntry::class, $this->hub)[0];

    expect($stored->text)->toBe('Example changed entry')
        ->and($stored->occurred_at->utc()->format('Y-m-d H:i'))->toBe('2026-11-27 14:10');

    $manager->callTableAction('delete', $stored)->assertNotified('Záznam smazán');

    expect(incidentHubSectionsRows(IncidentTimelineEntry::class, $this->hub))->toBe([])
        ->and(incidentHubSectionsEvents($this->hub, 'incident_entry_added'))->toBe(1)
        ->and(incidentHubSectionsEvents($this->hub, 'incident_entry_changed'))->toBe(1)
        ->and(incidentHubSectionsEvents($this->hub, 'incident_entry_removed'))->toBe(1);
});

it('opens a timeline entry for editing with its time in the incident zone', function (): void {
    $entry = app(ChangeIncidentTimeline::class)->add($this->admin, $this->hub, '2026-11-27 13:05', 'Example entry to edit');

    $manager = incidentHubSectionsManager(IncidentTimelineRelationManager::class, $this->hub)->mountTableAction('edit', $entry);

    expect((string) data_get($manager->instance()->mountedActions, '0.data.occurred_at'))->toContain('14:05');
});

it('adds, edits and deletes an action taken with and without a time', function (): void {
    $manager = incidentHubSectionsManager(IncidentActionsRelationManager::class, $this->hub);

    $manager->callTableAction('create', null, ['text' => 'Example step without time'])->assertNotified('Záznam přidán');
    $manager->callTableAction('create', null, ['text' => 'Example step with time', 'taken_at' => '2026-11-27 14:20'])->assertNotified('Záznam přidán');

    $rows = collect(incidentHubSectionsRows(IncidentAction::class, $this->hub))->keyBy('text');

    expect($rows)->toHaveCount(2)
        ->and($rows['Example step without time']->taken_at)->toBeNull()
        ->and($rows['Example step with time']->taken_at->utc()->format('Y-m-d H:i'))->toBe('2026-11-27 13:20');

    $manager
        ->assertCanSeeTableRecords([$rows['Example step with time'], $rows['Example step without time']], inOrder: true)
        ->assertSee('27. 11. 2026 14:20 (Europe/Prague)');

    $manager->callTableAction('edit', $rows['Example step without time'], ['text' => 'Example changed step', 'taken_at' => '2026-11-27 16:00'])->assertNotified('Záznam uložen');

    $changed = collect(incidentHubSectionsRows(IncidentAction::class, $this->hub))->firstWhere('text', 'Example changed step');

    expect($changed->taken_at->utc()->format('Y-m-d H:i'))->toBe('2026-11-27 15:00');

    $manager->callTableAction('delete', $changed)->assertNotified('Záznam smazán');

    expect(incidentHubSectionsRows(IncidentAction::class, $this->hub))->toHaveCount(1);
});

it('adds, edits and deletes a follow-up with title, details, due date and status', function (): void {
    $manager = incidentHubSectionsManager(IncidentFollowUpsRelationManager::class, $this->hub);

    $manager
        ->callTableAction('create', null, ['title' => 'Example follow-up', 'details' => 'Example details', 'due_date' => '2026-12-01', 'status' => 'open'])
        ->assertNotified('Záznam přidán');

    $row = incidentHubSectionsRows(IncidentFollowUp::class, $this->hub)[0];

    expect($row->title)->toBe('Example follow-up')
        ->and($row->details)->toBe('Example details')
        ->and($row->due_date->format('Y-m-d'))->toBe('2026-12-01')
        ->and($row->status->value)->toBe('open');

    $manager->assertSee('Example follow-up')->assertSee('1. 12. 2026')->assertSee('Otevřený');

    $manager
        ->callTableAction('edit', $row, ['title' => 'Example changed follow-up', 'details' => null, 'due_date' => null, 'status' => 'done'])
        ->assertNotified('Záznam uložen');

    $stored = incidentHubSectionsRows(IncidentFollowUp::class, $this->hub)[0];

    expect($stored->title)->toBe('Example changed follow-up')
        ->and($stored->details)->toBeNull()
        ->and($stored->due_date)->toBeNull()
        ->and($stored->status->value)->toBe('done');

    $manager->callTableAction('delete', $stored)->assertNotified('Záznam smazán');

    expect(incidentHubSectionsRows(IncidentFollowUp::class, $this->hub))->toBe([]);
});

it('narrows the follow-ups by status and to the overdue ones', function (): void {
    $yesterday = CarbonImmutable::now('Europe/Prague')->subDay()->format('Y-m-d');
    $tomorrow = CarbonImmutable::now('Europe/Prague')->addDay()->format('Y-m-d');
    $followUps = app(ChangeIncidentFollowUps::class);

    $overdue = $followUps->add($this->admin, $this->hub, 'Example overdue follow-up', null, $yesterday, 'open');
    $doneLate = $followUps->add($this->admin, $this->hub, 'Example done follow-up', null, $yesterday, 'done');
    $upcoming = $followUps->add($this->admin, $this->hub, 'Example upcoming follow-up', null, $tomorrow, 'open');
    $undated = $followUps->add($this->admin, $this->hub, 'Example undated follow-up', null, null, 'open');

    $manager = incidentHubSectionsManager(IncidentFollowUpsRelationManager::class, $this->hub)
        ->assertCanSeeTableRecords([$overdue, $doneLate, $upcoming, $undated]);

    $manager->filterTable('status', 'done')
        ->assertCanSeeTableRecords([$doneLate])
        ->assertCanNotSeeTableRecords([$overdue, $upcoming, $undated]);

    $manager->resetTableFilters()->filterTable('overdue')
        ->assertCanSeeTableRecords([$overdue])
        ->assertCanNotSeeTableRecords([$doneLate, $upcoming, $undated]);
});

it('lists open follow-ups first and by due date', function (): void {
    $followUps = app(ChangeIncidentFollowUps::class);

    $done = $followUps->add($this->admin, $this->hub, 'Example done early', null, '2026-01-10', 'done');
    $later = $followUps->add($this->admin, $this->hub, 'Example open later', null, '2026-03-10', 'open');
    $sooner = $followUps->add($this->admin, $this->hub, 'Example open sooner', null, '2026-02-10', 'open');
    $undated = $followUps->add($this->admin, $this->hub, 'Example open undated', null, null, 'open');

    incidentHubSectionsManager(IncidentFollowUpsRelationManager::class, $this->hub)
        ->assertCanSeeTableRecords([$sooner, $later, $undated, $done], inOrder: true);
});

it('shows a field error for a blank follow-up title and stores nothing', function (): void {
    incidentHubSectionsManager(IncidentFollowUpsRelationManager::class, $this->hub)
        ->callTableAction('create', null, ['title' => '', 'status' => 'open'])
        ->assertHasTableActionErrors(['title']);

    expect(incidentHubSectionsRows(IncidentFollowUp::class, $this->hub))->toBe([]);
});

it('scans the texts of every section and names the field in the finding', function (): void {
    $text = "Example note\n".SecretFixtures::passwordAssignment();

    $timeline = incidentHubSectionsManager(IncidentTimelineRelationManager::class, $this->hub)
        ->callTableAction('create', null, ['occurred_at' => '2026-11-27 14:05', 'text' => $text])
        ->assertTableActionHalted('create');

    $action = incidentHubSectionsManager(IncidentActionsRelationManager::class, $this->hub)
        ->callTableAction('create', null, ['text' => $text])
        ->assertTableActionHalted('create');

    $followUp = incidentHubSectionsManager(IncidentFollowUpsRelationManager::class, $this->hub)
        ->callTableAction('create', null, ['title' => 'Example title', 'details' => $text, 'status' => 'open'])
        ->assertTableActionHalted('create');

    expect($timeline->instance()->entryGuardFindings[0]['field'])->toBe('text')
        ->and($action->instance()->entryGuardFindings[0]['field'])->toBe('text')
        ->and($followUp->instance()->entryGuardFindings[0]['field'])->toBe('details')
        ->and(incidentHubSectionsModalText($followUp))->toContain('Podrobnosti: Možné heslo (password=) — řádek 2')
        ->and(incidentHubSectionsRows(IncidentTimelineEntry::class, $this->hub))->toBe([])
        ->and(incidentHubSectionsRows(IncidentAction::class, $this->hub))->toBe([])
        ->and(incidentHubSectionsRows(IncidentFollowUp::class, $this->hub))->toBe([]);
});

it('hides every action of the three sections on an archived incident', function (): void {
    $timeline = app(ChangeIncidentTimeline::class)->add($this->admin, $this->hub, '2026-11-27 13:05', 'Example archived entry');
    $action = app(ChangeIncidentActions::class)->add($this->admin, $this->hub, 'Example archived step');
    $followUp = app(ChangeIncidentFollowUps::class)->add($this->admin, $this->hub, 'Example archived follow-up', null, null);

    incidentHubSectionsArchive($this->hub);

    $archived = incidentHubSectionsHub($this->hub);

    foreach ([
        [IncidentTimelineRelationManager::class, $timeline],
        [IncidentActionsRelationManager::class, $action],
        [IncidentFollowUpsRelationManager::class, $followUp],
    ] as [$manager, $row]) {
        incidentHubSectionsManager($manager, $archived)
            ->assertTableActionHidden('create')
            ->assertTableActionHidden('edit', $row)
            ->assertTableActionHidden('delete', $row);
    }
});

it('refuses a Partner the timeline, actions taken and follow-ups managers', function (): void {
    $this->actingAs(Canary::partnerFor(Canary::twoClients()[0]));

    foreach ([IncidentTimelineRelationManager::class, IncidentActionsRelationManager::class, IncidentFollowUpsRelationManager::class] as $manager) {
        expect(incidentHubSectionsSystem(fn (): bool => $manager::canViewForRecord($this->hub, ViewIncident::class)))->toBeFalse($manager);

        incidentHubSectionsManager($manager, $this->hub)->assertForbidden();
    }
});

/**
 * The hub page of an incident as the Admin sees it.
 */
function incidentHubSectionsPage(KnowledgeArticle $hub): Testable
{
    return Livewire::test(ViewIncident::class, ['record' => $hub->getRouteKey()]);
}

/**
 * The number of stored versions of the hub.
 */
function incidentHubSectionsVersions(KnowledgeArticle $hub): int
{
    return incidentHubSectionsSystem(static fn (): int => KnowledgeArticleVersion::query()->where('article_id', $hub->getKey())->count());
}

/**
 * The state of a valid details dialog: the stored values of a hub made by the fixture; the overrides win.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function incidentHubSectionsDetails(array $overrides = []): array
{
    return [
        'occurred_timezone' => 'Europe/Prague',
        'occurred_at' => '2026-11-27 14:05',
        'severity' => 'sev3',
        'incident_status' => 'open',
        'affected_system' => 'Example system',
        ...$overrides,
    ];
}

it('opens the details dialog filled with the stored values, the time in the zone of the incident', function (): void {
    $hub = KnowledgeFixtures::incident(['occurred_at' => CarbonImmutable::parse('2026-11-27 13:05', 'UTC'), 'severity' => 'sev2', 'incident_status' => 'resolved', 'affected_system' => 'Example billing']);

    $page = incidentHubSectionsPage($hub)->mountAction('editDetails');
    $state = data_get($page->instance()->mountedActions, '0.data');

    expect($state['occurred_timezone'])->toBe('Europe/Prague')
        ->and((string) $state['occurred_at'])->toContain('14:05')
        ->and($state['severity'])->toBe('sev2')
        ->and($state['incident_status'])->toBe('resolved')
        ->and($state['affected_system'])->toBe('Example billing');
});

it('changes severity and status from the details dialog without a version and without touching the description', function (): void {
    $hub = KnowledgeFixtures::incident(['occurred_at' => CarbonImmutable::parse('2026-11-27 13:05', 'UTC'), 'title' => 'Example details hub', 'body_md' => 'Example description text']);

    incidentHubSectionsPage($hub)
        ->callAction('editDetails', incidentHubSectionsDetails(['severity' => 'sev1', 'incident_status' => 'resolved']))
        ->assertNotified('Údaje incidentu uloženy');

    $stored = incidentHubSectionsHub($hub);

    expect($stored->severity->value)->toBe('sev1')
        ->and($stored->incident_status->value)->toBe('resolved')
        ->and($stored->occurred_at->utc()->format('Y-m-d H:i'))->toBe('2026-11-27 13:05')
        ->and($stored->version_no)->toBe(1)
        ->and($stored->title)->toBe('Example details hub')
        ->and($stored->body_md)->toBe('Example description text')
        ->and(incidentHubSectionsVersions($hub))->toBe(1);
});

it('says nothing changed when the details dialog is submitted with the stored values', function (): void {
    $hub = KnowledgeFixtures::incident(['occurred_at' => CarbonImmutable::parse('2026-11-27 13:05', 'UTC')]);

    incidentHubSectionsPage($hub)
        ->callAction('editDetails', incidentHubSectionsDetails())
        ->assertNotified('Údaje se nezměnily');

    expect(incidentHubSectionsHub($hub)->severity->value)->toBe('sev3');
});

it('shows a field error in the details dialog for an unknown zone and for a blank affected system', function (): void {
    $hub = KnowledgeFixtures::incident(['occurred_at' => CarbonImmutable::parse('2026-11-27 13:05', 'UTC')]);

    incidentHubSectionsPage($hub)
        ->callAction('editDetails', incidentHubSectionsDetails(['occurred_timezone' => 'Mars/Olympus']))
        ->assertHasActionErrors(['occurred_timezone']);

    incidentHubSectionsPage($hub)
        ->callAction('editDetails', incidentHubSectionsDetails(['affected_system' => '']))
        ->assertHasActionErrors(['affected_system']);

    $stored = incidentHubSectionsHub($hub);

    expect($stored->occurred_timezone)->toBe('Europe/Prague')
        ->and($stored->affected_system)->toBe('Example system');
});

it('shows no details action on an archived incident', function (): void {
    $hub = KnowledgeFixtures::incident();

    incidentHubSectionsPage($hub)->assertActionVisible('editDetails');

    incidentHubSectionsArchive($hub);

    incidentHubSectionsPage(incidentHubSectionsHub($hub))->assertActionHidden('editDetails');
});

it('answers a Partner 404 on the hub page, so the details dialog can never be opened', function (): void {
    $this->actingAs(Canary::partnerFor(Canary::twoClients()[0]));

    // The hub is a view screen on the export path (D-18 as owner-resolved 2026-11-29, PD-23-17): 404, not 403.
    incidentHubSectionsPage($this->hub)->assertNotFound();
});
