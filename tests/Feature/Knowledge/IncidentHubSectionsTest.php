<?php

declare(strict_types=1);

use App\Domain\Knowledge\Actions\ChangeIncidentCauses;
use App\Domain\Knowledge\Models\IncidentCause;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Activity;
use App\Filament\Resources\IncidentResource\Pages\ViewIncident;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentCausesRelationManager;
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
        ->assertSeeInOrder(['Example system', 'Příčiny', 'Example cause on the hub', 'Popis', 'Example description text'])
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
