<?php

declare(strict_types=1);

use App\Domain\Knowledge\Models\KnowledgeArticle;
use Filament\Facades\Filament;
use Illuminate\Contracts\Support\Htmlable;
use Tests\Support\Canary;

/*
 * The Knowledge menu of the Admin panel (NAV-01, D-19; SRCH-01, D-16): the group "Znalosti" holds exactly General
 * knowledge, Incidents, Retrospectives and the search page "Hledání" in that order for the Admin. A Partner sees neither
 * the group nor any of the four entries; the Partner of a client has exactly one item "Znalosti" outside every group
 * (the Partner list of the articles shared with the own client, Phase 23, D-07), a Partner without a client has none.
 * No knowledge resource is globally searchable, so the header search never shows an incident, a retrospective or a
 * shared article (knowledge is searched on its own page, KnowledgeSearchPage). Helpers carry the prefix
 * `knowledgeNavigation`, because Pest loads every test file into one namespace.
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
 * The labels of the navigation items of the signed-in user that sit outside every group, in menu order.
 *
 * @return list<string>
 */
function knowledgeNavigationUngroupedItems(): array
{
    $items = [];

    foreach (Filament::getNavigation() as $group) {
        if (knowledgeNavigationText($group->getLabel() ?? '') !== '') {
            continue;
        }

        foreach ($group->getItems() as $item) {
            $items[] = knowledgeNavigationText($item->getLabel());
        }
    }

    return $items;
}

/**
 * The labels of the navigation groups of the signed-in user (an unlabelled group is left out).
 *
 * @return list<string>
 */
function knowledgeNavigationGroupLabels(): array
{
    $groups = [];

    foreach (Filament::getNavigation() as $group) {
        $label = knowledgeNavigationText($group->getLabel() ?? '');

        if ($label !== '') {
            $groups[] = $label;
        }
    }

    return $groups;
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

it('gives a Partner of a client the one ungrouped Znalosti item and none of the Admin group or its four entries', function (): void {
    $this->actingAs(Canary::partnerFor(Canary::twoClients()[0]));

    $labels = knowledgeNavigationAllLabels();
    $ungrouped = knowledgeNavigationUngroupedItems();

    // The group label and the item label are told apart: the Admin group and the Partner item share the word.
    expect(knowledgeNavigationGroupItems('Znalosti'))->toBeNull()
        ->and(in_array('Znalosti', knowledgeNavigationGroupLabels(), true))->toBeFalse()
        ->and(array_values(array_filter($ungrouped, static fn (string $label): bool => $label === 'Znalosti')))->toHaveCount(1)
        ->and(array_values(array_filter($labels, static fn (string $label): bool => $label === 'Znalosti')))->toHaveCount(1)
        ->and($labels)->not->toContain('Obecné znalosti')
        ->and($labels)->not->toContain('Incidenty')
        ->and($labels)->not->toContain('Retrospektivy')
        ->and($labels)->not->toContain('Hledání');
});

it('gives a Partner without a client no Znalosti item and none of the Admin group or its four entries', function (): void {
    $this->actingAs(Canary::partnerFor(null));

    $labels = knowledgeNavigationAllLabels();

    expect(knowledgeNavigationGroupItems('Znalosti'))->toBeNull()
        ->and(in_array('Znalosti', $labels, true))->toBeFalse()
        ->and($labels)->not->toContain('Obecné znalosti')
        ->and($labels)->not->toContain('Incidenty')
        ->and($labels)->not->toContain('Retrospektivy')
        ->and($labels)->not->toContain('Hledání');
});

it('finds at least the three knowledge resources of the panel', function (): void {
    expect(count(knowledgeNavigationKnowledgeResources()))->toBeGreaterThanOrEqual(3);
});

it('makes no resource of the knowledge article globally searchable for the Admin or a Partner and lets none declare the flag true', function (): void {
    // The Partner resource (Phase 23) names a record title attribute for its breadcrumbs, so it declares the flag
    // explicitly as false; no resource may ever declare it true.
    foreach ([Canary::admin(), Canary::partnerFor(Canary::twoClients()[0])] as $user) {
        $this->actingAs($user);

        foreach (knowledgeNavigationKnowledgeResources() as $resource) {
            $source = (string) file_get_contents((string) (new ReflectionClass($resource))->getFileName());

            expect($resource::canGloballySearch())->toBeFalse($resource)
                ->and(preg_match('/\$isGloballySearchable\s*=\s*+(?!false\b)/', $source))->toBe(0, "{$resource} declares a search flag other than false");
        }
    }
});
