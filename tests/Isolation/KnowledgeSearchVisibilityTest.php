<?php

declare(strict_types=1);

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Enums\IncidentPageType;
use App\Domain\Knowledge\Models\IncidentFollowUp;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Queries\KnowledgeSearch;
use App\Domain\Knowledge\Queries\SearchFilters;
use App\Domain\Knowledge\Queries\SearchHeadlines;
use App\Domain\Knowledge\Queries\SearchHit;
use App\Domain\Knowledge\Queries\SearchQuery;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Filament\Pages\KnowledgeSearchPage;
use Filament\Facades\Filament;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Livewire;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;

/*
 * The knowledge search never shows anything the viewer may not open (SRCH-03; D-02, D-17; roadmap success criterion 5).
 * Canary knowledge of every kind is seeded (a general article of each of two clients, an incident hub with a follow-up
 * row of its own, its sub-page, a retrospective, an archived article and an archived hub with a live sub-page). The
 * Admin finds exactly the live ones; a Partner of either client, a Partner without a client and a user without a role
 * get no row, no count, no title and no snippet from the query class, the recent lists, the headline read and the
 * page, and the page answers an existing canary exactly like one that was never stored. Every text is fictional and
 * assembled at runtime by Canary::canary(). Helpers carry the prefix `knowledgeSearchVisibility`, because Pest loads
 * every test file into one namespace.
 */

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

/**
 * Seeds the canary knowledge inside system runs, each text holding a canary of its own (title and body), and returns
 * the canaries and the article ids by label. The labels: general_a, general_b, hub, follow_up (the title of a follow-up
 * row of the hub: the hub is found through it), page (the sub-page of the hub), retrospective, archived (an archived
 * general article), archived_hub_page (the live sub-page of an archived hub) and archived_hub.
 *
 * @return array{canaries: array<string, string>, ids: array<string, string>, clients: array{0: string, 1: string}}
 */
function knowledgeSearchVisibilitySeed(): array
{
    [$clientA, $clientB] = Canary::twoClients();
    $author = Canary::admin();
    $context = app(PartnerContext::class);

    $canaries = [
        'general_a' => Canary::canary('searchalpha'),
        'general_b' => Canary::canary('searchbeta'),
        'hub' => Canary::canary('searchhub'),
        'follow_up' => Canary::canary('searchfollowup'),
        'page' => Canary::canary('searchpage'),
        'retrospective' => Canary::canary('searchretro'),
        'archived' => Canary::canary('searcharchived'),
        'archived_hub' => Canary::canary('searcharchivedhub'),
        'archived_hub_page' => Canary::canary('searchorphan'),
    ];

    $articles = [];
    $articles['general_a'] = KnowledgeFixtures::article(['title' => $canaries['general_a'], 'body_md' => $canaries['general_a'], 'client_id' => $clientA], $author);
    $articles['general_b'] = KnowledgeFixtures::article(['title' => $canaries['general_b'], 'body_md' => $canaries['general_b'], 'client_id' => $clientB], $author);
    $articles['hub'] = KnowledgeFixtures::incident(['title' => $canaries['hub'], 'body_md' => $canaries['hub'], 'client_id' => $clientA], $author);

    // The follow-up row of the hub carries a canary of its own; the database trigger copies it into the search
    // document of the hub, so the hub is found through it (the row text of a hub).
    $context->runAsSystem(static function () use ($articles, $canaries): void {
        (new IncidentFollowUp)->forceFill([
            'incident_id' => $articles['hub']->getKey(),
            'title' => $canaries['follow_up'],
            'status' => 'open',
        ])->save();
    });

    $articles['page'] = KnowledgeFixtures::incidentPage($articles['hub'], IncidentPageType::Overview, ['title' => $canaries['page'], 'body_md' => $canaries['page']]);

    $project = $context->runAsSystem(static fn (): Project => Project::factory()->create(['client_id' => $clientA]));
    $articles['retrospective'] = KnowledgeFixtures::retrospective($project, ['title' => $canaries['retrospective'], 'body_md' => $canaries['retrospective']]);

    // Control for D-02 and PD-22-2: an archived article and a live sub-page of an archived hub are found by no one.
    $articles['archived'] = KnowledgeFixtures::archived(['title' => $canaries['archived'], 'body_md' => $canaries['archived'], 'client_id' => $clientA], $author);
    $articles['archived_hub'] = KnowledgeFixtures::archived(['kind' => ArticleKind::Incident, 'title' => $canaries['archived_hub'], 'body_md' => $canaries['archived_hub'], 'client_id' => $clientA], $author);
    $articles['archived_hub_page'] = KnowledgeFixtures::incidentPage($articles['archived_hub'], IncidentPageType::Report, ['title' => $canaries['archived_hub_page'], 'body_md' => $canaries['archived_hub_page']]);

    return [
        'canaries' => $canaries,
        'ids' => array_map(static fn (KnowledgeArticle $article): string => (string) $article->getKey(), $articles),
        'clients' => [$clientA, $clientB],
    ];
}

/**
 * The labels of the canaries the Admin finds, and the labels nobody finds.
 *
 * @return array{live: list<string>, hidden: list<string>}
 */
function knowledgeSearchVisibilityLabels(): array
{
    return [
        'live' => ['general_a', 'general_b', 'hub', 'page', 'retrospective'],
        'hidden' => ['archived', 'archived_hub', 'archived_hub_page'],
    ];
}

/**
 * The one place of this file that runs the search: every hit of the first page for the typed text, as the signed-in
 * viewer.
 *
 * @return LengthAwarePaginator<int, SearchHit>
 */
function knowledgeSearchVisibilityHits(string $text): LengthAwarePaginator
{
    return KnowledgeSearch::forViewer()->search(SearchQuery::parse($text), SearchFilters::none());
}

/**
 * The ids of the hits of the first page.
 *
 * @param  LengthAwarePaginator<int, SearchHit>  $hits
 * @return list<string>
 */
function knowledgeSearchVisibilityIds(LengthAwarePaginator $hits): array
{
    return array_map(static fn (SearchHit $hit): string => (string) $hit->article->getKey(), array_values($hits->items()));
}

/**
 * The four accounts that must never get a result: a Partner of each client, a Partner without a client and a user
 * without a role (which belongs to client A, so a client column alone would not hide anything from it).
 *
 * @param  array{0: string, 1: string}  $clients
 * @return array<string, User>
 */
function knowledgeSearchVisibilityViewers(array $clients): array
{
    return [
        'Partner of client A' => Canary::partnerFor($clients[0]),
        'Partner of client B' => Canary::partnerFor($clients[1]),
        'Partner without a client' => Canary::partnerFor(null),
        'user without a role' => Canary::userWithoutRole($clients[0]),
    ];
}

it('finds every live canary for the Admin and finds neither archived knowledge nor the sub-page of an archived hub', function (): void {
    $seed = knowledgeSearchVisibilitySeed();
    $labels = knowledgeSearchVisibilityLabels();
    $this->actingAs(Canary::admin());

    foreach ($labels['live'] as $label) {
        $hits = knowledgeSearchVisibilityHits($seed['canaries'][$label]);

        expect($hits->total())->toBe(1, "Admin, {$label}")
            ->and(knowledgeSearchVisibilityIds($hits))->toBe([$seed['ids'][$label]], "Admin, {$label}");
    }

    foreach ($labels['hidden'] as $label) {
        expect(knowledgeSearchVisibilityHits($seed['canaries'][$label])->total())->toBe(0, "Admin, {$label}");
    }

    // The common prefix reaches every live canary and no hidden one.
    $all = knowledgeSearchVisibilityHits('CANARY');
    $expected = array_map(static fn (string $label): string => $seed['ids'][$label], $labels['live']);
    $found = knowledgeSearchVisibilityIds($all);
    sort($expected);
    sort($found);

    expect($all->total())->toBe(count($labels['live']))
        ->and($found)->toBe($expected);
});

it('finds the hub of a follow-up row through the row text and names the section for the Admin', function (): void {
    $seed = knowledgeSearchVisibilitySeed();
    $this->actingAs(Canary::admin());

    $hits = knowledgeSearchVisibilityHits($seed['canaries']['follow_up']);
    $hit = $hits->items()[0] ?? null;

    expect($hits->total())->toBe(1)
        ->and($hit)->toBeInstanceOf(SearchHit::class)
        ->and((string) $hit?->article->getKey())->toBe($seed['ids']['hub'])
        ->and($hit?->matchedSection)->toBe('follow_ups');
});

it('lists the live knowledge in the recent lists for the Admin without sub-pages unless the kind asks for them', function (): void {
    $seed = knowledgeSearchVisibilitySeed();
    $this->actingAs(Canary::admin());

    $recent = KnowledgeSearch::forViewer()->recent(SearchFilters::none());
    $pages = KnowledgeSearch::forViewer()->recent(SearchFilters::fromInput(['kind' => [ArticleKind::IncidentPage->value]]));

    // General A, general B, the hub and the retrospective; the archived ones and every sub-page stay out.
    expect($recent->total())->toBe(4)
        ->and($pages->total())->toBe(1)
        ->and(knowledgeSearchVisibilityIds($pages))->toBe([$seed['ids']['page']]);
});

it('gives a guest, a Partner of either client, a Partner without a client and a user without a role no row and no count', function (): void {
    $seed = knowledgeSearchVisibilitySeed();
    $viewers = knowledgeSearchVisibilityViewers($seed['clients']);
    $labels = knowledgeSearchVisibilityLabels();
    $needles = [...array_values($seed['canaries']), 'CANARY'];

    // A guest first: nobody is signed in yet.
    foreach ($needles as $needle) {
        $hits = knowledgeSearchVisibilityHits($needle);

        expect($hits->total())->toBe(0, "guest, {$needle}")
            ->and($hits->items())->toBe([], "guest, {$needle}");
    }

    // The control: the Admin finds the same needles, so an empty answer below is the rule and not an empty index.
    $this->actingAs(Canary::admin());
    expect(knowledgeSearchVisibilityHits('CANARY')->total())->toBe(count($labels['live']))
        ->and(knowledgeSearchVisibilityHits($seed['canaries']['follow_up'])->total())->toBe(1);

    foreach ($viewers as $name => $viewer) {
        $this->actingAs($viewer);

        foreach ($needles as $needle) {
            $hits = knowledgeSearchVisibilityHits($needle);

            expect($hits->total())->toBe(0, "{$name}, {$needle}")
                ->and($hits->items())->toBe([], "{$name}, {$needle}");
        }

        $recent = KnowledgeSearch::forViewer()->recent(SearchFilters::none());
        $pages = KnowledgeSearch::forViewer()->recent(SearchFilters::fromInput(['kind' => [ArticleKind::IncidentPage->value]]));

        expect($recent->total())->toBe(0, "{$name}, recent")
            ->and($recent->items())->toBe([], "{$name}, recent")
            ->and($pages->total())->toBe(0, "{$name}, recent sub-pages")
            ->and($pages->items())->toBe([], "{$name}, recent sub-pages");
    }
});

it('returns no title and no snippet to any other account when the ids of the Admin are replayed through the headline read', function (): void {
    $seed = knowledgeSearchVisibilitySeed();
    $viewers = knowledgeSearchVisibilityViewers($seed['clients']);
    $labels = knowledgeSearchVisibilityLabels();

    // The ids the Admin's search of the common prefix returns (the live ones), plus the hidden ones: a forged id
    // list must give nothing either.
    $this->actingAs(Canary::admin());
    $adminIds = knowledgeSearchVisibilityIds(knowledgeSearchVisibilityHits('CANARY'));
    $replayIds = array_values(array_unique([...$adminIds, ...array_values($seed['ids'])]));

    // The control: the Admin gets an entry for every live id and none for an archived one.
    $entries = SearchHeadlines::for(KnowledgeArticle::query(), $replayIds, SearchQuery::parse('CANARY'));

    foreach ($labels['live'] as $label) {
        expect(array_key_exists($seed['ids'][$label], $entries))->toBe(true, "Admin, {$label}");
    }

    foreach ($labels['hidden'] as $label) {
        expect(array_key_exists($seed['ids'][$label], $entries))->toBe(false, "Admin, {$label}");
    }

    foreach ($viewers as $name => $viewer) {
        $this->actingAs($viewer);

        foreach ([...array_values($seed['canaries']), 'CANARY'] as $needle) {
            expect(SearchHeadlines::for(KnowledgeArticle::query(), $replayIds, SearchQuery::parse($needle)))->toBe([], "{$name}, {$needle}");
        }
    }
});

it('answers every non-Admin account with 403 on the page and on its component and shows no canary text', function (): void {
    $seed = knowledgeSearchVisibilitySeed();
    $viewers = knowledgeSearchVisibilityViewers($seed['clients']);
    $needles = [...array_values($seed['canaries']), 'CANARY'];

    // A guest is sent to the login page and sees no canary text.
    foreach ($needles as $needle) {
        $response = $this->get(KnowledgeSearchPage::getUrl(['q' => $needle]));
        $response->assertRedirectContains('/admin/login');

        expect(str_contains((string) $response->getContent(), 'CANARY'))->toBe(false, "guest, {$needle}");
    }

    // The control: the Admin opens the page and sees the title of a live canary, on the page and on the component.
    $this->actingAs(Canary::admin());
    $this->get(KnowledgeSearchPage::getUrl(['q' => $seed['canaries']['general_a']]))
        ->assertOk()
        ->assertSee($seed['canaries']['general_a']);
    Livewire::withQueryParams(['q' => $seed['canaries']['general_a']])
        ->test(KnowledgeSearchPage::class)
        ->assertOk()
        ->assertSee($seed['canaries']['general_a']);

    foreach ($viewers as $name => $viewer) {
        $this->actingAs($viewer);

        foreach ($needles as $needle) {
            $response = $this->get(KnowledgeSearchPage::getUrl(['q' => $needle]));
            $response->assertForbidden();

            expect(str_contains((string) $response->getContent(), 'CANARY'))->toBe(false, "{$name}, {$needle}");

            Livewire::withQueryParams(['q' => $needle])->test(KnowledgeSearchPage::class)->assertForbidden();
        }
    }
});

it('answers an existing canary exactly like a canary that was never stored, so the page reveals nothing about existence', function (): void {
    $seed = knowledgeSearchVisibilitySeed();
    $viewers = knowledgeSearchVisibilityViewers($seed['clients']);
    $existing = [...array_values($seed['canaries']), 'CANARY'];
    $unknown = Canary::canary('neverstored');

    foreach ($viewers as $name => $viewer) {
        $this->actingAs($viewer);

        $missing = $this->get(KnowledgeSearchPage::getUrl(['q' => $unknown]));
        $missing->assertForbidden();

        foreach ($existing as $needle) {
            $found = $this->get(KnowledgeSearchPage::getUrl(['q' => $needle]));

            expect($found->getStatusCode())->toBe($missing->getStatusCode(), "{$name}, {$needle}, status")
                ->and((string) $found->getContent())->toBe((string) $missing->getContent(), "{$name}, {$needle}, body");
        }
    }
});
