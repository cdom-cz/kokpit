<?php

declare(strict_types=1);

use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Shared\Auth\PartnerContext;
use App\Filament\Resources\IncidentResource;
use App\Filament\Resources\IncidentResource\Pages\CompareIncidentVersions;
use App\Filament\Resources\IncidentResource\Pages\CreateIncident;
use App\Filament\Resources\IncidentResource\Pages\EditIncident;
use App\Filament\Resources\IncidentResource\Pages\ListIncidents;
use App\Filament\Resources\IncidentResource\Pages\ListIncidentVersions;
use App\Filament\Resources\IncidentResource\Pages\ViewIncident;
use App\Filament\Resources\IncidentResource\Pages\ViewIncidentVersion;
use App\Filament\Resources\KnowledgeArticleResource;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;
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

    expect($fields)->toContain('occurred_timezone', 'occurred_at', 'severity', 'incident_status', 'affected_system', 'title', 'editor.write.body', 'client_id', 'project_id', 'tags')
        ->and($fields)->not->toContain('folder_id');
});

/**
 * The number of version rows of an article.
 */
function incidentScreensVersionCount(string $id): int
{
    return incidentScreensSystem(static fn (): int => KnowledgeArticleVersion::query()->where('article_id', $id)->count());
}

/**
 * The stored article row by id, archived ones included.
 */
function incidentScreensRow(string $id): KnowledgeArticle
{
    return incidentScreensSystem(static fn (): KnowledgeArticle => KnowledgeArticle::query()->withTrashed()->findOrFail($id));
}

/**
 * The edit screen of an incident.
 */
function incidentScreensEditPage(KnowledgeArticle $incident): Testable
{
    return Livewire::test(EditIncident::class, ['record' => $incident->getRouteKey()]);
}

/**
 * The labels of the sub-navigation a page of an incident shows.
 *
 * @return list<string>
 */
function incidentScreensSubNavigation(string $page, KnowledgeArticle $incident): array
{
    $items = Livewire::test($page, ['record' => $incident->getKey()])->instance()->getSubNavigation();

    return array_values(array_map(
        static fn (NavigationItem $item): string => (string) $item->getLabel(),
        array_filter($items, static fn (mixed $item): bool => $item instanceof NavigationItem),
    ));
}

it('lists incidents only, with the number, the time in the own zone, severity, status and affected system', function (): void {
    $far = KnowledgeFixtures::incident([
        'title' => 'Example far incident',
        'occurred_at' => CarbonImmutable::parse('2026-11-27 01:05', 'UTC'),
        'occurred_timezone' => 'Pacific/Auckland',
        'severity' => 'sev1',
        'incident_status' => 'resolved',
        'affected_system' => 'Example far system',
    ]);
    $near = KnowledgeFixtures::incident(['title' => 'Example near incident', 'occurred_at' => CarbonImmutable::parse('2026-11-27 13:05', 'UTC')]);
    $general = KnowledgeFixtures::article(['title' => 'Example general article']);
    $page = KnowledgeFixtures::incidentPage($near);

    Livewire::test(ListIncidents::class)
        ->assertCanSeeTableRecords([$far, $near])
        ->assertCanNotSeeTableRecords([$general, $page])
        ->assertSee($far->incidentReference())
        ->assertSee('Example far incident')
        ->assertSee('27. 11. 2026 14:05 (Pacific/Auckland)')
        ->assertSee('27. 11. 2026 14:05 (Europe/Prague)')
        ->assertSee('SEV1')
        ->assertSee('Vyřešený')
        ->assertSee('Example far system');
});

it('lists the newest occurrence first and narrows the list by severity and status', function (): void {
    $old = KnowledgeFixtures::incident(['title' => 'Example old incident', 'occurred_at' => CarbonImmutable::parse('2026-01-10 08:00', 'UTC'), 'severity' => 'sev4', 'incident_status' => 'closed']);
    $new = KnowledgeFixtures::incident(['title' => 'Example new incident', 'occurred_at' => CarbonImmutable::parse('2026-11-10 08:00', 'UTC'), 'severity' => 'sev1', 'incident_status' => 'open']);

    Livewire::test(ListIncidents::class)
        ->assertCanSeeTableRecords([$new, $old], inOrder: true)
        ->filterTable('severity', 'sev1')
        ->assertCanSeeTableRecords([$new])
        ->assertCanNotSeeTableRecords([$old])
        ->removeTableFilter('severity')
        ->filterTable('incident_status', 'closed')
        ->assertCanSeeTableRecords([$old])
        ->assertCanNotSeeTableRecords([$new]);
});

it('shows an archived incident only with the archived switch', function (): void {
    $active = KnowledgeFixtures::incident(['title' => 'Example active incident']);
    $archived = KnowledgeFixtures::archived(['kind' => ArticleKind::Incident, 'title' => 'Example archived incident']);

    Livewire::test(ListIncidents::class)
        ->assertCanSeeTableRecords([$active])
        ->assertCanNotSeeTableRecords([$archived])
        ->filterTable('show_archived')
        ->assertCanSeeTableRecords([$active, $archived]);
});

it('offers the create action from the header and from the empty state of the list', function (): void {
    $createUrl = IncidentResource::getUrl('create');

    $empty = Livewire::test(ListIncidents::class)->assertSee('Nový incident')->assertSee('Zatím žádný incident');

    expect(substr_count($empty->html(), 'href="'.$createUrl.'"'))->toBe(2);
});

it('saves a new title and description as version 2 and leaves the metadata alone', function (): void {
    $incident = KnowledgeFixtures::incident([
        'title' => 'Example original incident',
        'body_md' => 'Example original description',
        'occurred_at' => CarbonImmutable::parse('2026-11-27 13:05', 'UTC'),
        'severity' => 'sev2',
        'incident_status' => 'open',
        'affected_system' => 'Example billing',
    ]);

    incidentScreensEditPage($incident)
        ->fillForm(['title' => 'Example renamed incident', 'body' => 'Example new description'])
        ->call('save')
        ->assertHasNoFormErrors();

    $stored = incidentScreensRow($incident->getKey());

    expect($stored->version_no)->toBe(2)
        ->and($stored->title)->toBe('Example renamed incident')
        ->and($stored->body_md)->toBe('Example new description')
        ->and($stored->incident_number)->toBe($incident->incident_number)
        ->and($stored->occurred_at?->utc()->format('Y-m-d H:i'))->toBe('2026-11-27 13:05')
        ->and($stored->occurred_timezone)->toBe('Europe/Prague')
        ->and($stored->severity?->value)->toBe('sev2')
        ->and($stored->incident_status?->value)->toBe('open')
        ->and($stored->affected_system)->toBe('Example billing')
        ->and(incidentScreensVersionCount($incident->getKey()))->toBe(2);
});

it('has no metadata field and no folder field on the edit form', function (): void {
    $incident = KnowledgeFixtures::incident(['title' => 'Example form incident']);
    $fields = array_keys(incidentScreensEditPage($incident)->instance()->form->getFlatFields());

    expect($fields)->toContain('title', 'editor.write.body', 'client_id', 'project_id', 'tags', 'sensitive')
        ->and($fields)->not->toContain('folder_id', 'occurred_at', 'occurred_timezone', 'severity', 'incident_status', 'affected_system');
});

it('refuses a stale save of an incident as the general article does', function (): void {
    $incident = KnowledgeFixtures::incident(['title' => 'Example contested incident', 'body_md' => 'Example original description']);

    $first = incidentScreensEditPage($incident);
    $second = incidentScreensEditPage($incident);

    $first->fillForm(['body' => 'Example description A'])->call('save')->assertHasNoFormErrors();
    $second->fillForm(['body' => 'Example description B'])->call('save')->assertNotified('Článek mezitím někdo změnil');

    expect(incidentScreensRow($incident->getKey())->body_md)->toBe('Example description A')
        ->and(incidentScreensRow($incident->getKey())->version_no)->toBe(2);
});

it('opens the versions list, one version and the compare screen under the incident URLs', function (): void {
    $incident = KnowledgeFixtures::incident(['title' => 'Example history incident', 'body_md' => 'Example first description']);

    incidentScreensEditPage($incident)->fillForm(['body' => 'Example second description'])->call('save')->assertHasNoFormErrors();

    $versions = IncidentResource::getUrl('versions', ['record' => $incident]);
    $version = IncidentResource::getUrl('version', ['record' => $incident, 'version' => 1]);
    $compare = IncidentResource::getUrl('compare', ['record' => $incident, 'from' => 1, 'to' => 2]);

    foreach ([$versions, $version, $compare] as $url) {
        expect($url)->toContain('/incidents/');
        $this->get($url)->assertOk();
    }

    $this->get($version)->assertSee('Example first description');
});

it('keeps Zobrazit, Upravit and Verze in the sub-navigation and Verze active on its own screens', function (): void {
    $incident = KnowledgeFixtures::incident(['title' => 'Example navigation incident']);
    $archived = KnowledgeFixtures::archived(['kind' => ArticleKind::Incident, 'title' => 'Example archived navigation incident']);

    expect(incidentScreensSubNavigation(ViewIncident::class, $incident))->toBe(['Zobrazit', 'Upravit', 'Verze'])
        ->and(incidentScreensSubNavigation(EditIncident::class, $incident))->toBe(['Zobrazit', 'Upravit', 'Verze'])
        ->and(incidentScreensSubNavigation(ListIncidentVersions::class, $incident))->toBe(['Zobrazit', 'Upravit', 'Verze'])
        ->and(incidentScreensSubNavigation(ViewIncident::class, $archived))->toBe(['Zobrazit', 'Verze']);

    expect(ListIncidentVersions::getNavigationItemActiveRoutePattern())
        ->toContain(ListIncidentVersions::getRouteName())
        ->toContain(ViewIncidentVersion::getRouteName())
        ->toContain(CompareIncidentVersions::getRouteName())
        ->and(ListIncidentVersions::getRouteName())->toContain('.resources.incidents.');
});

it('restores a version and lands on the incident version URL', function (): void {
    $incident = KnowledgeFixtures::incident(['title' => 'Example restored incident', 'body_md' => 'Example first description']);

    incidentScreensEditPage($incident)->fillForm(['body' => 'Example second description'])->call('save')->assertHasNoFormErrors();

    Livewire::test(ViewIncidentVersion::class, ['record' => $incident->getKey(), 'version' => '1'])
        ->mountAction('restoreVersion')
        ->callMountedAction()
        ->assertRedirect(IncidentResource::getUrl('version', ['record' => $incident, 'version' => 3]));

    expect(incidentScreensRow($incident->getKey())->body_md)->toBe('Example first description')
        ->and(incidentScreensRow($incident->getKey())->version_no)->toBe(3);
});

it('answers 404 for another kind under the incident URLs and for an incident under the article URLs', function (): void {
    $incident = KnowledgeFixtures::incident(['title' => 'Example kind incident']);
    $general = KnowledgeFixtures::article(['title' => 'Example kind article']);
    $page = KnowledgeFixtures::incidentPage($incident);

    foreach (['view', 'edit', 'versions'] as $name) {
        $this->get(IncidentResource::getUrl($name, ['record' => $general->getKey()]))->assertNotFound();
        $this->get(IncidentResource::getUrl($name, ['record' => $page->getKey()]))->assertNotFound();
        $this->get(KnowledgeArticleResource::getUrl($name, ['record' => $incident->getKey()]))->assertNotFound();
    }
});

it('opens an archived incident on its hub and answers 404 on its edit URL', function (): void {
    $archived = KnowledgeFixtures::archived(['kind' => ArticleKind::Incident, 'title' => 'Example archived hub incident']);

    $this->get(IncidentResource::getUrl('view', ['record' => $archived->getKey()]))->assertOk();
    $this->get(IncidentResource::getUrl('edit', ['record' => $archived->getKey()]))->assertNotFound();
});

/**
 * Every label of the navigation of the signed-in user: the groups and their items.
 *
 * @return list<string>
 */
function incidentScreensNavigationLabels(): array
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

/**
 * The URLs of the incident screens of one incident.
 *
 * @return array<string, string>
 */
function incidentScreensUrls(KnowledgeArticle $incident): array
{
    $record = ['record' => $incident->getKey()];

    return [
        'list' => IncidentResource::getUrl('index'),
        'create' => IncidentResource::getUrl('create'),
        'hub' => IncidentResource::getUrl('view', $record),
        'edit' => IncidentResource::getUrl('edit', $record),
        'versions' => IncidentResource::getUrl('versions', $record),
        'version 1' => IncidentResource::getUrl('version', [...$record, 'version' => 1]),
        'compare' => IncidentResource::getUrl('compare', $record),
    ];
}

it('gives the Admin an Incidenty entry', function (): void {
    expect(incidentScreensNavigationLabels())->toContain('Incidenty');
});

it('gives a Partner with a client no Incidenty entry and no Znalosti group, only the one ungrouped Znalosti item of the shared articles', function (): void {
    $this->actingAs(Canary::partnerFor(Canary::twoClients()[0]));

    // Phase 23 (D-04, PD-23-17): a Partner gets exactly one ungrouped item "Znalosti" (the list of the articles shared
    // with the client), never the Admin group of knowledge screens and never an incident entry.
    $groupLabels = [];
    $itemLabels = [];

    foreach (Filament::getNavigation() as $group) {
        $groupLabel = $group->getLabel();
        $groupLabels[] = $groupLabel instanceof Htmlable ? $groupLabel->toHtml() : (string) $groupLabel;

        foreach ($group->getItems() as $item) {
            $itemLabel = $item->getLabel();
            $itemLabels[] = $itemLabel instanceof Htmlable ? $itemLabel->toHtml() : (string) $itemLabel;
        }
    }

    expect($groupLabels)->not->toContain('Znalosti')
        ->and($itemLabels)->not->toContain('Incidenty')
        ->and(array_count_values($itemLabels)['Znalosti'] ?? 0)->toBe(1);
});

it('gives a Partner without a client no Incidenty entry', function (): void {
    $this->actingAs(Canary::partnerFor(null));

    expect(incidentScreensNavigationLabels())->not->toContain('Incidenty');
});

it('answers a Partner, with and without a client, with 404 on the hub URL and 403 on every other incident URL while the Admin opens them', function (): void {
    $urls = incidentScreensUrls(KnowledgeFixtures::incident(['title' => Canary::canary('incident_screen'), 'body_md' => Canary::canary('incident_body')]));

    foreach ($urls as $url) {
        $this->get($url)->assertOk();
    }

    foreach ([Canary::partnerFor(Canary::twoClients()[0]), Canary::partnerFor(null)] as $partner) {
        $this->actingAs($partner);

        foreach ($urls as $label => $url) {
            $response = $this->get($url);

            // The hub is the view screen on the export path (D-18 as owner-resolved 2026-11-29, PD-23-17): 404 for a
            // non-Admin; every other incident screen keeps the project-wide 403.
            // A Partner without a client has no panel access: Filament answers 403 before the page runs.
            if ($label === 'hub' && $partner->client_id !== null) {
                $response->assertNotFound();
            } else {
                $response->assertForbidden();
            }

            $content = (string) $response->getContent();

            expect($content)->not->toContain(Canary::canary('incident_screen'))
                ->and($content)->not->toContain(Canary::canary('incident_body'));
        }
    }
});
