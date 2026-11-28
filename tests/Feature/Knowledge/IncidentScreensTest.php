<?php

declare(strict_types=1);

use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Shared\Auth\PartnerContext;
use App\Filament\Resources\IncidentResource;
use App\Filament\Resources\IncidentResource\Pages\CreateIncident;
use App\Filament\Resources\IncidentResource\Pages\ViewIncident;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\Support\Canary;
use Tests\Support\SecretFixtures;

/*
 * The incident screens of the Admin (INC-01, INC-04, INC-06; D-03 to D-07, PD-4): the create screen with the zone-aware
 * time entry, the hub with the metadata block, the list, the description edit screen, the version screens and the
 * refusal of a Partner. Every text is fictional; secret-shaped samples come only from SecretFixtures, assembled at
 * runtime.
 */

/**
 * Runs the callback without the Partner scope, to read what the tests assert on.
 *
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
function incidentScreensSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

/**
 * The stored incident with the given title, archived ones included.
 */
function incidentScreensByTitle(string $title): KnowledgeArticle
{
    return incidentScreensSystem(static fn (): KnowledgeArticle => KnowledgeArticle::query()->withTrashed()->where('title', $title)->firstOrFail());
}

/**
 * The number of stored incidents, archived ones included.
 */
function incidentScreensCount(): int
{
    return incidentScreensSystem(static fn (): int => KnowledgeArticle::query()->withTrashed()->where('kind', 'incident')->count());
}

/**
 * The state of a valid create form; the overrides win.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function incidentScreensForm(array $overrides = []): array
{
    return [
        'occurred_timezone' => 'Europe/Prague',
        'occurred_at' => '2026-11-27 14:05',
        'severity' => 'sev2',
        'incident_status' => 'open',
        'affected_system' => 'Example billing',
        'title' => 'Example outage',
        'body' => "# Example summary\n\nExample description of the outage.",
        'sensitive' => false,
        ...$overrides,
    ];
}

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(Canary::admin());
});

it('opens the incident list and the create screen for the Admin', function (): void {
    $this->get(IncidentResource::getUrl('index'))->assertOk();
    $this->get(IncidentResource::getUrl('create'))->assertOk();
});

it('creates an incident with the wall time of its zone stored as UTC and opens its hub', function (): void {
    $page = Livewire::test(CreateIncident::class)
        ->fillForm(incidentScreensForm())
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified('Incident INC-0001 vytvořen');

    $incident = incidentScreensByTitle('Example outage');

    $page->assertRedirect(IncidentResource::getUrl('view', ['record' => $incident]));

    expect($incident->incidentReference())->toBe('INC-0001')
        ->and($incident->kind->value)->toBe('incident')
        ->and($incident->occurred_at?->utc()->format('Y-m-d H:i'))->toBe('2026-11-27 13:05')
        ->and($incident->occurred_timezone)->toBe('Europe/Prague')
        ->and($incident->severity?->value)->toBe('sev2')
        ->and($incident->incident_status?->value)->toBe('open')
        ->and($incident->affected_system)->toBe('Example billing')
        ->and($incident->version_no)->toBe(1)
        ->and($incident->folder_id)->toBeNull();

    Livewire::test(ViewIncident::class, ['record' => $incident->getKey()])
        ->assertSee('INC-0001')
        ->assertSee('SEV2')
        ->assertSee('Otevřený')
        ->assertSee('Example billing')
        ->assertSee('27. 11. 2026 14:05 (Europe/Prague)')
        ->assertSee('Example description of the outage.');
});

it('numbers the next incident INC-0002', function (): void {
    Livewire::test(CreateIncident::class)->fillForm(incidentScreensForm(['title' => 'Example first outage']))->call('create')->assertHasNoFormErrors();
    Livewire::test(CreateIncident::class)->fillForm(incidentScreensForm(['title' => 'Example second outage']))->call('create')->assertHasNoFormErrors();

    expect(incidentScreensByTitle('Example first outage')->incidentReference())->toBe('INC-0001')
        ->and(incidentScreensByTitle('Example second outage')->incidentReference())->toBe('INC-0002');
});

it('stores a wall time of a skipped hour and of a far zone as the instant of that zone', function (): void {
    Livewire::test(CreateIncident::class)
        ->fillForm(incidentScreensForm(['title' => 'Example gap outage', 'occurred_at' => '2026-03-29 02:30']))
        ->call('create')
        ->assertHasNoFormErrors();

    Livewire::test(CreateIncident::class)
        ->fillForm(incidentScreensForm(['title' => 'Example far outage', 'occurred_timezone' => 'Pacific/Auckland', 'occurred_at' => '2026-11-27 14:05']))
        ->call('create')
        ->assertHasNoFormErrors();

    // The hour 02:30 does not exist in Prague on that night; the clock jumps to 03:30 summer time, which is 01:30 UTC.
    expect(incidentScreensByTitle('Example gap outage')->occurred_at?->utc()->format('Y-m-d H:i'))->toBe('2026-03-29 01:30')
        // Auckland is thirteen hours ahead of UTC in November.
        ->and(incidentScreensByTitle('Example far outage')->occurred_at?->utc()->format('Y-m-d H:i'))->toBe('2026-11-27 01:05')
        ->and(incidentScreensByTitle('Example far outage')->occurred_timezone)->toBe('Pacific/Auckland');
});

it('refuses a Blocking finding, keeps the form and consumes no number', function (): void {
    $secret = SecretFixtures::githubToken();
    $body = SecretFixtures::bodyWith($secret, 3);

    $page = Livewire::test(CreateIncident::class)
        ->fillForm(incidentScreensForm(['title' => 'Example guarded outage', 'body' => $body]))
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertSee('Text obsahuje tajný údaj a nelze ho uložit')
        ->assertSet('data.title', 'Example guarded outage')
        ->assertSet('data.body', $body)
        ->assertNotNotified();

    expect($page->instance()->canSaveAnyway())->toBeFalse()
        ->and(incidentScreensCount())->toBe(0);

    Livewire::test(CreateIncident::class)->fillForm(incidentScreensForm(['title' => 'Example clean outage']))->call('create')->assertHasNoFormErrors();

    expect(incidentScreensByTitle('Example clean outage')->incidentReference())->toBe('INC-0001');
});

it('saves an Ambiguous finding only through the save-anyway action and marks the incident sensitive', function (): void {
    $body = SecretFixtures::bodyWith(SecretFixtures::passwordAssignment(), 2);

    $page = Livewire::test(CreateIncident::class)
        ->fillForm(incidentScreensForm(['title' => 'Example acknowledged outage', 'body' => $body]))
        ->call('create')
        ->assertSee('Text může obsahovat tajný údaj')
        ->assertNotNotified();

    expect($page->instance()->canSaveAnyway())->toBeTrue()
        ->and(incidentScreensCount())->toBe(0);

    $page->call('saveAnyway')->assertHasNoFormErrors();

    expect(incidentScreensByTitle('Example acknowledged outage')->sensitive)->toBeTrue();
});

it('shows a missing affected system and an unknown zone as field errors under their fields', function (): void {
    Livewire::test(CreateIncident::class)
        ->fillForm(incidentScreensForm(['affected_system' => '']))
        ->call('create')
        ->assertHasFormErrors(['affected_system' => 'required']);

    Livewire::test(CreateIncident::class)
        ->fillForm(incidentScreensForm(['occurred_timezone' => 'Mars/Olympus']))
        ->call('create')
        ->assertHasFormErrors(['occurred_timezone']);

    expect(incidentScreensCount())->toBe(0);
});

it('has the details fields and no folder field on the create form', function (): void {
    $fields = array_keys(Livewire::test(CreateIncident::class)->instance()->form->getFlatFields());

    expect($fields)->toContain('occurred_timezone', 'occurred_at', 'severity', 'incident_status', 'affected_system', 'title', 'body', 'client_id', 'project_id', 'tags')
        ->and($fields)->not->toContain('folder_id');
});
