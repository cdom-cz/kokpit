<?php

declare(strict_types=1);

use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Filament\Partner\Resources\PartnerKnowledgeResource;
use App\Filament\Partner\Resources\PartnerKnowledgeResource\Pages\ListPartnerKnowledge;
use App\Http\Controllers\KnowledgeAttachmentController;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;
use Tests\Support\PartnerMatrix;

/*
 * The Znalosti screens of a Partner (Phase 23, SHARE-02, SHARE-03, SHARE-04, D-07 to D-11, D-18): the navigation item,
 * the flat read-only list with its one title filter and the read-only detail with the rendered body and its images,
 * all on the one scoped model query. Every title, body and name is fictional. Helpers carry the prefix
 * `partnerKnowledgeScreens`, because Pest loads every test file into one namespace.
 */

/**
 * A moment as it is stored: UTC, so that the Prague wall clock of the screens is one hour later in winter.
 */
function partnerKnowledgeScreensMoment(string $utc): CarbonImmutable
{
    return CarbonImmutable::parse($utc, 'UTC');
}

/**
 * A project of the client, written in a system run.
 *
 * @param  array<string, mixed>  $attributes
 */
function partnerKnowledgeScreensProject(string $clientId, array $attributes = []): Project
{
    return app(PartnerContext::class)->runAsSystem(static fn (): Project => Project::factory()->create([
        'client_id' => $clientId,
        'key' => Canary::projectKey(),
        'client_visible' => true,
        ...$attributes,
    ]));
}

/**
 * The navigation items of the signed-in user in menu order, with the group label of each ('' for no group).
 *
 * @return list<array{group: string, item: NavigationItem}>
 */
function partnerKnowledgeScreensNavigation(): array
{
    $items = [];

    foreach (Filament::getNavigation() as $group) {
        $label = $group->getLabel();

        foreach ($group->getItems() as $item) {
            $items[] = ['group' => (string) ($label ?? ''), 'item' => $item];
        }
    }

    return $items;
}

/**
 * The labels of the navigation items of the signed-in user in menu order.
 *
 * @return list<string>
 */
function partnerKnowledgeScreensNavigationLabels(): array
{
    return array_map(static fn (array $entry): string => (string) $entry['item']->getLabel(), partnerKnowledgeScreensNavigation());
}

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Storage::fake('local');

    [$this->clientA, $this->clientB] = Canary::twoClients();
    $this->admin = Canary::admin();
    $this->listUrl = route('filament.admin.resources.my-knowledge.index');
});

it('shows a Partner of the client the shared article in the list and its rendered body, date and image in the detail', function (): void {
    $project = partnerKnowledgeScreensProject($this->clientA, ['name' => 'Example launch project']);
    $article = KnowledgeFixtures::shared($this->clientA, [
        'title' => 'Example setup guide',
        'project_id' => $project->getKey(),
        'edited_at' => partnerKnowledgeScreensMoment('2026-11-20 10:00:00'),
    ]);
    $image = KnowledgeFixtures::image($article, $this->admin);
    $article->forceFill(['body_md' => "Example paragraph of the guide.\n\n![example screenshot](kokpit-attachment:{$image->getKey()})"]);
    app(PartnerContext::class)->runAsSystem(static fn (): bool => $article->save());

    $this->actingAs(Canary::partnerFor($this->clientA));

    $this->get($this->listUrl)->assertOk()->assertSee('Example setup guide');

    $html = (string) $this->get(route('filament.admin.resources.my-knowledge.view', ['record' => $article->getKey()]))
        ->assertOk()
        ->assertSee('Example setup guide')
        ->assertSee('Example paragraph of the guide.')
        ->assertSee('Změněno 20. 11. 2026')
        ->assertSee('Projekt: Example launch project')
        ->getContent();

    expect($html)->toContain('src="'.KnowledgeAttachmentController::path($image->getKey()).'"');
});

it('puts Znalosti after Faktury outside every group, always present and without a badge', function (): void {
    $this->actingAs(Canary::partnerFor($this->clientA));

    $labels = partnerKnowledgeScreensNavigationLabels();
    $position = static fn (string $label): int|false => array_search($label, $labels, true);
    $entry = collect(partnerKnowledgeScreensNavigation())->first(static fn (array $row): bool => (string) $row['item']->getLabel() === 'Znalosti');

    expect($position('Znalosti'))->toBeInt()
        ->and($position('Znalosti'))->toBeGreaterThan($position('Moje projekty'))
        ->and($position('Znalosti'))->toBeGreaterThan($position('Moje úkoly'))
        ->and($position('Znalosti'))->toBeGreaterThan($position(__('invoices.partner.navigation')))
        ->and($entry['group'])->toBe('')
        ->and($entry['item']->getBadge())->toBeNull()
        ->and(PartnerKnowledgeResource::getNavigationIcon()->name)->toBe('OutlinedBookOpen');
});

it('gives the Admin no Partner Znalosti item and a 403 on the list URL', function (): void {
    $this->actingAs($this->admin);

    $urls = array_map(static fn (array $entry): string => (string) $entry['item']->getUrl(), partnerKnowledgeScreensNavigation());

    expect(PartnerKnowledgeResource::canAccess())->toBeFalse()
        ->and(array_filter($urls, static fn (string $url): bool => str_contains($url, '/my-knowledge')))->toBe([]);

    $this->get($this->listUrl)->assertForbidden();
});

it('declares the four field surfaces of the resource exactly as the runtime shows them', function (): void {
    $this->actingAs(Canary::partnerFor($this->clientA));

    $declared = PartnerMatrix::partnerFields();
    $table = Livewire::test(ListPartnerKnowledge::class)->instance()->getTable();

    expect(array_map('strval', array_keys($table->getColumns())))->toBe($declared['PartnerKnowledgeResource.table'])
        ->and(array_map('strval', array_keys($table->getFilters(withHidden: true))))->toBe($declared['PartnerKnowledgeResource.filters'])
        ->and($declared['PartnerKnowledgeResource.infolist'])->toBe([])
        ->and($declared['PartnerKnowledgeResource.form'])->toBe([]);
});
