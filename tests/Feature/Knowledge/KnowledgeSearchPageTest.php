<?php

declare(strict_types=1);

use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Queries\KnowledgeSearch;
use App\Domain\Knowledge\Queries\SearchQuery;
use App\Filament\Pages\KnowledgeSearchPage;
use App\Filament\Resources\KnowledgeArticleResource;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;

/*
 * The knowledge search page "Hledání" (SRCH-01, SRCH-02; D-11, D-12, D-13, D-16, D-17): the Admin submits a word and
 * gets the matching knowledge, linked to its own view screen, with the applied text in the URL. A Partner, a user
 * without a role and a guest never reach it. Every title and body below is fictional. Helpers carry the prefix
 * `knowledgeSearchPage`, because Pest loads every test file into one namespace.
 */

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(Canary::admin());
});

/**
 * The one place of this file that calls the search class directly (R-22-01-8).
 *
 * @param  list<ArticleKind>  $kinds
 * @return list<string> the titles of the page, in order
 */
function knowledgeSearchPageHits(string $text, array $kinds = [], int $page = 1): array
{
    $hits = KnowledgeSearch::forViewer()->search(SearchQuery::parse($text, $kinds), $page);

    return array_map(
        static fn ($hit): string => $hit->article->title,
        $hits->items(),
    );
}

/**
 * The general article of the tracer and one that must never show up for the same word.
 *
 * @return array{horse: KnowledgeArticle, other: KnowledgeArticle}
 */
function knowledgeSearchPageCorpus(): array
{
    return [
        'horse' => KnowledgeFixtures::article([
            'title' => 'Příliš žluťoučký kůň',
            'body_md' => 'Rychlá liška skáče přes líné psy.',
        ]),
        'other' => KnowledgeFixtures::article([
            'title' => 'Example unrelated article',
            'body_md' => 'Nothing about the animal here.',
        ]),
    ];
}

/**
 * The ids of the result rows in a rendered page, in order.
 *
 * @return list<string>
 */
function knowledgeSearchPageRowIds(string $html): array
{
    preg_match_all('/wire:key="knowledge-hit-([^"]+)"/', $html, $matches);

    return array_values($matches[1]);
}

describe('the Admin searches', function (): void {
    it('finds the accented article by a word typed without diacritics and links it to its view screen', function (): void {
        $corpus = knowledgeSearchPageCorpus();
        $url = KnowledgeArticleResource::getUrl('view', ['record' => $corpus['horse']]);

        Livewire::test(KnowledgeSearchPage::class)
            ->set('data.q', 'zlutoucky')
            ->call('search')
            ->assertSet('q', 'zlutoucky')
            ->assertSee('Příliš žluťoučký kůň')
            ->assertSeeHtml('href="'.$url.'"')
            ->assertDontSee('Example unrelated article');
    });

    it('keeps the applied text for the URL and shows the same results on a fresh mount with the same query parameter', function (): void {
        $corpus = knowledgeSearchPageCorpus();

        Livewire::withQueryParams(['q' => 'ZLUTOUCKY'])
            ->test(KnowledgeSearchPage::class)
            ->assertSet('q', 'ZLUTOUCKY')
            ->assertSee('Příliš žluťoučký kůň')
            ->assertDontSee('Example unrelated article');

        $html = (string) $this->get(KnowledgeSearchPage::getUrl(['q' => 'zlutoucky']))->assertOk()->getContent();

        expect(knowledgeSearchPageRowIds($html))->toBe([$corpus['horse']->getKey()]);
    });

    it('finds the article through the control search class as well', function (): void {
        knowledgeSearchPageCorpus();

        expect(knowledgeSearchPageHits('zlutoucky'))->toBe(['Příliš žluťoučký kůň']);
    });

    it('renders the page without a query and shows no result list', function (): void {
        knowledgeSearchPageCorpus();

        $html = (string) $this->get(KnowledgeSearchPage::getUrl())->assertOk()->getContent();

        expect(knowledgeSearchPageRowIds($html))->toBe([])
            ->and($html)->toContain('role="search"');
    });
});

describe('who may open the page', function (): void {
    it('refuses a Partner of a client, a Partner without a client and a user without a role the page and its Livewire component', function (): void {
        knowledgeSearchPageCorpus();

        $states = [
            'partner with a client' => fn () => Canary::partnerFor(Canary::twoClients()[0]),
            'partner without a client' => fn () => Canary::partnerFor(null),
            'user without a role' => fn () => Canary::userWithoutRole(null),
        ];

        foreach ($states as $state => $make) {
            $this->actingAs($make());

            $this->get(KnowledgeSearchPage::getUrl(['q' => 'zlutoucky']))->assertForbidden();
            Livewire::test(KnowledgeSearchPage::class)->assertForbidden();
        }
    });

    it('sends a guest to the login', function (): void {
        auth()->forgetGuards();

        $this->get(KnowledgeSearchPage::getUrl(['q' => 'zlutoucky']))->assertRedirect(Filament::getLoginUrl());
    });
});
