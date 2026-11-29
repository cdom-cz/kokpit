<?php

declare(strict_types=1);

use App\Domain\Knowledge\Models\KnowledgeArticle;
use Filament\Facades\Filament;
use Illuminate\Contracts\Support\Htmlable;
use Tests\Support\Canary;

/*
 * The Knowledge menu of the Admin panel (NAV-01, D-19; SRCH-01, D-16): the group "Znalosti" holds exactly General
 * knowledge, Incidents, Retrospectives and the search page "Hledání" in that order for the Admin, a Partner sees
 * neither the group nor any of the four entries, and no knowledge resource is globally searchable, so the header search
 * never shows an incident or a retrospective (knowledge is searched on its own page, KnowledgeSearchPage). Helpers carry
 * the prefix `knowledgeNavigation`, because Pest loads every test file into one namespace.
 */

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

/**
 * One navigation label as plain text.
 */
function knowledgeNavigationText(mixed $label): string
{
    return $label instanceof Htmlable ? $label->toHtml() : (string) $label;
}

/**
 * The item labels of the navigation group with the given label, in the order the menu shows them, or null when the
 * signed-in user's menu has no such group.
 *
 * @return list<string>|null
 */
function knowledgeNavigationGroupItems(string $group): ?array
{
    foreach (Filament::getNavigation() as $navigationGroup) {
        if (knowledgeNavigationText($navigationGroup->getLabel()) !== $group) {
            continue;
        }

        $items = [];

        foreach ($navigationGroup->getItems() as $item) {
            $items[] = knowledgeNavigationText($item->getLabel());
        }

        return $items;
    }

    return null;
}

/**
 * Every label of the menu of the signed-in user: the groups and their items.
 *
 * @return list<string>
 */
function knowledgeNavigationAllLabels(): array
{
    $labels = [];

    foreach (Filament::getNavigation() as $group) {
        $labels[] = knowledgeNavigationText($group->getLabel());

        foreach ($group->getItems() as $item) {
            $labels[] = knowledgeNavigationText($item->getLabel());
        }
    }

    return $labels;
}

/**
 * Every resource of the admin panel whose model is the knowledge article, found at runtime so a resource added later
 * is covered without an edit here.
 *
 * @return list<class-string>
 */
function knowledgeNavigationKnowledgeResources(): array
{
    $found = [];

    foreach (Filament::getPanel('admin')->getResources() as $resource) {
        if ($resource::getModel() === KnowledgeArticle::class) {
            $found[] = $resource;
        }
    }

    return $found;
}

it('gives the Admin the Znalosti group with General knowledge, Incidents, Retrospectives and Hledání in that order', function (): void {
    $this->actingAs(Canary::admin());

    expect(knowledgeNavigationGroupItems('Znalosti'))->toBe(['Obecné znalosti', 'Incidenty', 'Retrospektivy', 'Hledání']);
});

it('gives a Partner of a client neither the Znalosti group nor any of its four entries', function (): void {
    $this->actingAs(Canary::partnerFor(Canary::twoClients()[0]));

    $labels = knowledgeNavigationAllLabels();

    expect(knowledgeNavigationGroupItems('Znalosti'))->toBeNull()
        ->and($labels)->not->toContain('Znalosti')
        ->and($labels)->not->toContain('Obecné znalosti')
        ->and($labels)->not->toContain('Incidenty')
        ->and($labels)->not->toContain('Retrospektivy')
        ->and($labels)->not->toContain('Hledání');
});

it('gives a Partner without a client neither the Znalosti group nor any of its four entries', function (): void {
    $this->actingAs(Canary::partnerFor(null));

    $labels = knowledgeNavigationAllLabels();

    expect(knowledgeNavigationGroupItems('Znalosti'))->toBeNull()
        ->and($labels)->not->toContain('Obecné znalosti')
        ->and($labels)->not->toContain('Incidenty')
        ->and($labels)->not->toContain('Retrospektivy')
        ->and($labels)->not->toContain('Hledání');
});

it('finds at least the three knowledge resources of the panel', function (): void {
    expect(count(knowledgeNavigationKnowledgeResources()))->toBeGreaterThanOrEqual(3);
});

it('makes no resource of the knowledge article globally searchable and lets none declare a search flag', function (): void {
    $this->actingAs(Canary::admin());

    foreach (knowledgeNavigationKnowledgeResources() as $resource) {
        $source = (string) file_get_contents((string) (new ReflectionClass($resource))->getFileName());

        expect($resource::canGloballySearch())->toBeFalse($resource)
            ->and(preg_match('/\$isGloballySearchable\b/', $source))->toBe(0, "{$resource} declares its own search flag");
    }
});
