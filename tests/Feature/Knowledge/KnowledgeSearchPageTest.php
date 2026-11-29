<?php

declare(strict_types=1);

use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Queries\KnowledgeSearch;
use App\Domain\Knowledge\Queries\SearchQuery;
use App\Filament\Pages\KnowledgeSearchPage;
use App\Filament\Resources\IncidentPageResource;
use App\Filament\Resources\IncidentResource;
use App\Filament\Resources\KnowledgeArticleResource;
use App\Filament\Resources\RetrospectiveResource;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;
use Tests\Support\KnowledgeSearchCorpus;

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

/**
 * The rendered HTML of the page for a query and a page number.
 */
function knowledgeSearchPageHtml(string $q, int $page = 1): string
{
    $parameters = $page > 1 ? ['q' => $q, 'page' => $page] : ['q' => $q];

    return (string) test()->get(KnowledgeSearchPage::getUrl($parameters))->assertOk()->getContent();
}

/**
 * The titles of the panel header search for a term, over every category.
 *
 * @return list<string>
 */
function knowledgeSearchPageGlobalTitles(string $term): array
{
    $results = Filament::getCurrentOrDefaultPanel()->getGlobalSearchProvider()?->getResults($term);
    $titles = [];

    foreach ($results?->getCategories() ?? [] as $items) {
        foreach ($items as $item) {
            $titles[] = (string) $item->title;
        }
    }

    return $titles;
}

describe('where a result opens', function (): void {
    it('links each kind to the view screen of its own resource', function (): void {
        $corpus = KnowledgeSearchCorpus::allKinds('Example zeta');
        $html = knowledgeSearchPageHtml('Example zeta');

        $expected = [
            'general article' => KnowledgeArticleResource::getUrl('view', ['record' => $corpus['general']]),
            'incident hub' => IncidentResource::getUrl('view', ['record' => $corpus['hub']]),
            'incident sub-page' => IncidentPageResource::getUrl('view', ['record' => $corpus['page']]),
            'retrospective' => RetrospectiveResource::getUrl('view', ['record' => $corpus['retrospective']]),
        ];

        foreach ($expected as $kind => $url) {
            expect(str_contains($html, 'href="'.$url.'"'))->toBeTrue($kind);
        }

        expect(knowledgeSearchPageRowIds($html))->toHaveCount(4)
            ->and(KnowledgeSearchPage::resultUrl($corpus['page']))->toBe($expected['incident sub-page'])
            ->and($html)->not->toContain(KnowledgeArticleResource::getUrl('view', ['record' => $corpus['archived']]));
    });

    it('keeps knowledge out of the header search while the page finds it', function (): void {
        $corpus = KnowledgeSearchCorpus::czech();

        expect(knowledgeSearchPageGlobalTitles('zlutoucky'))->not->toContain($corpus['horse']->title)
            ->and(knowledgeSearchPageGlobalTitles('Příliš žluťoučký kůň'))->not->toContain($corpus['horse']->title)
            ->and(knowledgeSearchPageHits('zlutoucky'))->toBe([$corpus['horse']->title]);
    });
});

describe('pages of 20 and the count line', function (): void {
    it('shows 20, 20 and 5 results of 45 articles on pages 1, 2 and 3 and keeps the page in the URL', function (): void {
        $articles = KnowledgeSearchCorpus::many(45, 'Example omega');
        $ids = array_map(static fn (KnowledgeArticle $article): string => $article->getKey(), $articles);

        $first = knowledgeSearchPageHtml('omega');
        $second = knowledgeSearchPageHtml('omega', 2);
        $third = knowledgeSearchPageHtml('omega', 3);

        expect(knowledgeSearchPageRowIds($first))->toBe(array_slice($ids, 0, 20))
            ->and(knowledgeSearchPageRowIds($second))->toBe(array_slice($ids, 20, 20))
            ->and(knowledgeSearchPageRowIds($third))->toBe(array_slice($ids, 40, 5))
            ->and($first)->toContain('fi-pagination')
            ->and($third)->toContain('fi-pagination');

        // A reload of the same URL shows the same page.
        expect(knowledgeSearchPageRowIds(knowledgeSearchPageHtml('omega', 2)))->toBe(array_slice($ids, 20, 20));

        Livewire::withQueryParams(['q' => 'omega', 'page' => 3])
            ->test(KnowledgeSearchPage::class)
            ->assertSet('paginators.page', 3)
            ->assertSeeHtml('wire:key="knowledge-hit-'.$ids[44].'"')
            ->assertDontSeeHtml('wire:key="knowledge-hit-'.$ids[0].'"');
    });

    it('goes back to the first page on a submit', function (): void {
        KnowledgeSearchCorpus::many(45, 'Example omega');

        Livewire::withQueryParams(['q' => 'omega', 'page' => 2])
            ->test(KnowledgeSearchPage::class)
            ->assertSet('paginators.page', 2)
            ->set('data.q', 'omega entry')
            ->call('search')
            ->assertSet('q', 'omega entry')
            ->assertSet('paginators.page', 1);
    });

    it('shows no pagination for a single page', function (): void {
        KnowledgeSearchCorpus::many(3, 'Example omega');

        expect(knowledgeSearchPageHtml('omega'))->not->toContain('fi-pagination');
    });

    it('prints the count line with the Czech forms for 1, 3 and 5 results inside a polite live region', function (): void {
        KnowledgeSearchCorpus::many(1, 'Example alfa');
        KnowledgeSearchCorpus::many(3, 'Example bravo');
        KnowledgeSearchCorpus::many(5, 'Example charlie');

        $expected = ['alfa' => 'Nalezen 1 výsledek', 'bravo' => 'Nalezeny 3 výsledky', 'charlie' => 'Nalezeno 5 výsledků'];

        foreach ($expected as $word => $line) {
            $html = knowledgeSearchPageHtml($word);

            expect(preg_match('/aria-live="polite"[^>]*>\s*([^<]+?)\s*</u', $html, $matches))->toBe(1)
                ->and($matches[1])->toBe($line);
        }
    });

    it('shows the empty state and no count line when nothing matches', function (): void {
        KnowledgeSearchCorpus::czech();

        $html = knowledgeSearchPageHtml('nonexistentword');

        expect(knowledgeSearchPageRowIds($html))->toBe([])
            ->and($html)->toContain('Nic jsme nenašli')
            ->and($html)->not->toContain('aria-live="polite"');
    });
});

describe('the rows of an incident', function (): void {
    it('lists the hub, linked to its own view screen, for a word that only a row of it holds', function (string $word): void {
        $corpus = KnowledgeSearchCorpus::hubWithRows();
        KnowledgeSearchCorpus::czech();

        $html = knowledgeSearchPageHtml($word);

        expect(knowledgeSearchPageRowIds($html))->toBe([$corpus['hub']->getKey()])
            ->and(str_contains($html, 'href="'.IncidentResource::getUrl('view', ['record' => $corpus['hub']]).'"'))->toBeTrue()
            ->and(knowledgeSearchPageHits($word))->toBe([$corpus['hub']->title]);
    })->with(['quokkacause', 'quokkatimeline', 'quokkaaction', 'quokkafollowup', 'quokkadetails']);
});

describe('the notices under the search card', function (): void {
    $short = 'Krátký dotaz hledá jen začátky slov. Cesty a příkazy se hledají od 3 znaků.';
    $noWords = 'Zadejte alespoň jedno slovo nebo číslo.';

    it('explains a short query and still lists the results', function () use ($short): void {
        $plain = KnowledgeFixtures::article(['title' => 'Example plain note', 'body_md' => 'We restarted nginx yesterday.']);

        $html = knowledgeSearchPageHtml('ng');

        expect($html)->toContain($short)
            ->and(knowledgeSearchPageRowIds($html))->toBe([$plain->getKey()]);
    });

    it('shows no notice for a query of 3 or more characters', function () use ($short, $noWords): void {
        KnowledgeFixtures::article(['title' => 'Example plain note', 'body_md' => 'We restarted nginx yesterday.']);

        $html = knowledgeSearchPageHtml('nginx');

        expect($html)->not->toContain($short)
            ->and($html)->not->toContain($noWords);
    });

    it('shows the no-words notice and no result list for a query made only of punctuation', function () use ($short, $noWords): void {
        KnowledgeSearchCorpus::czech();

        $html = knowledgeSearchPageHtml('!!');

        expect($html)->toContain($noWords)
            ->and($html)->not->toContain($short)
            ->and(knowledgeSearchPageRowIds($html))->toBe([])
            ->and($html)->not->toContain('Nic jsme nenašli');
    });

    it('shows no notice on the page without a query', function () use ($short, $noWords): void {
        $html = (string) $this->get(KnowledgeSearchPage::getUrl())->assertOk()->getContent();

        expect($html)->not->toContain($short)
            ->and($html)->not->toContain($noWords);
    });
});

describe('an incident number', function (): void {
    it('lists the incident as the first result for INC-0042, whatever its text', function (): void {
        $hub = KnowledgeFixtures::incident([
            'title' => 'Example storage outage',
            'body_md' => 'Nothing relevant here.',
            'incident_number' => 42,
            'edited_at' => now()->subDays(3),
        ]);
        KnowledgeFixtures::article(['title' => 'Example weekly review', 'body_md' => 'We discussed INC-0042 at length.', 'edited_at' => now()]);

        $ids = knowledgeSearchPageRowIds(knowledgeSearchPageHtml('INC-0042'));

        expect($ids)->toHaveCount(2)
            ->and($ids[0])->toBe($hub->getKey());
    });
});
