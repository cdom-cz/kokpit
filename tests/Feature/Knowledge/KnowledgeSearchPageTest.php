<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Client;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Enums\IncidentPageType;
use App\Domain\Knowledge\Enums\IncidentStatus;
use App\Domain\Knowledge\Exceptions\KnowledgeSearchFailed;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Queries\KnowledgeSearch;
use App\Domain\Knowledge\Queries\SearchFilters;
use App\Domain\Knowledge\Queries\SearchQuery;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Tag;
use App\Domain\Shared\Tags\TagType;
use App\Filament\Pages\KnowledgeSearchPage;
use App\Filament\Resources\IncidentPageResource;
use App\Filament\Resources\IncidentResource;
use App\Filament\Resources\KnowledgeArticleResource;
use App\Filament\Resources\RetrospectiveResource;
use Carbon\CarbonImmutable;
use Dom\Element;
use Dom\HTMLDocument;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Support\Assets\Asset;
use Filament\Support\Assets\Css;
use Filament\Support\Facades\FilamentAsset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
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
function knowledgeSearchPageHits(string $text, array $kinds = [], int $page = 1, ?SearchFilters $filters = null): array
{
    $filters ??= SearchFilters::none();
    $hits = KnowledgeSearch::forViewer()->search(SearchQuery::parse($text, $kinds === [] ? $filters->kinds : $kinds), $filters, $page);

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

    it('renders the page without a query with the help and the recent knowledge instead of search results', function (): void {
        $corpus = knowledgeSearchPageCorpus();

        $html = (string) $this->get(KnowledgeSearchPage::getUrl())->assertOk()->getContent();

        expect(knowledgeSearchPageRowIds($html))->toEqualCanonicalizing([$corpus['horse']->getKey(), $corpus['other']->getKey()])
            ->and($html)->toContain('role="search"')
            ->and($html)->not->toContain('kokpit-search-count');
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

            expect(preg_match('/class="kokpit-search-count"[^>]*aria-live="polite"[^>]*>\s*([^<]+?)\s*</u', $html, $matches))->toBe(1)
                ->and($matches[1])->toBe($line);
        }
    });

    it('shows the empty state and no count line when nothing matches', function (): void {
        KnowledgeSearchCorpus::czech();

        $html = knowledgeSearchPageHtml('nonexistentword');

        expect(knowledgeSearchPageRowIds($html))->toBe([])
            ->and($html)->toContain('Nic jsme nenašli')
            ->and($html)->not->toContain('kokpit-search-count');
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

describe('the kind filter', function (): void {
    it('lists only the incident hub for the kind Incident and applies it on submit only', function (): void {
        $corpus = KnowledgeSearchCorpus::allKinds('Example kappa');

        Livewire::test(KnowledgeSearchPage::class)
            ->set('data.q', 'Example kappa')
            ->call('search')
            ->assertSee($corpus['general']->title)
            ->assertSee($corpus['hub']->title)
            ->set('filterData.kind', ['incident'])
            ->assertSet('kind', [])
            ->assertSee($corpus['general']->title)
            ->call('search')
            ->assertSet('kind', ['incident'])
            ->assertSee($corpus['hub']->title)
            ->assertDontSee($corpus['general']->title)
            ->assertDontSee($corpus['retrospective']->title)
            ->assertDontSee($corpus['page']->title);
    });

    it('keeps the kind in the URL and lists the same on a reload and in a second tab', function (): void {
        $corpus = KnowledgeSearchCorpus::allKinds('Example kappa');
        $parameters = ['q' => 'Example kappa', 'kind' => ['general', 'retrospective']];
        $expected = [$corpus['general']->getKey(), $corpus['retrospective']->getKey()];

        $html = (string) $this->get(KnowledgeSearchPage::getUrl($parameters))->assertOk()->getContent();

        expect(knowledgeSearchPageRowIds($html))->toEqualCanonicalizing($expected);

        Livewire::withQueryParams($parameters)
            ->test(KnowledgeSearchPage::class)
            ->assertSet('kind', ['general', 'retrospective'])
            ->assertSee($corpus['general']->title)
            ->assertSee($corpus['retrospective']->title)
            ->assertDontSee($corpus['hub']->title);
    });

    it('drops a forged kind silently and lists what the page lists without it', function (): void {
        $corpus = KnowledgeSearchCorpus::allKinds('Example kappa');
        $plain = knowledgeSearchPageRowIds(knowledgeSearchPageHtml('Example kappa'));

        foreach (['no_such_kind', ['no_such_kind'], [['incident']]] as $forged) {
            Livewire::withQueryParams(['q' => 'Example kappa', 'kind' => $forged])
                ->test(KnowledgeSearchPage::class)
                ->assertSet('kind', [])
                ->assertHasNoErrors()
                ->assertSee($corpus['general']->title)
                ->assertSee($corpus['hub']->title);
        }

        expect($plain)->toHaveCount(4);

        Livewire::test(KnowledgeSearchPage::class)
            ->set('data.q', 'Example kappa')
            ->set('filterData.kind', ['no_such_kind', 'incident'])
            ->call('search')
            ->assertHasNoErrors()
            ->assertSet('kind', ['incident']);
    });

    it('lists incident 42 first for the bare number 42 under the kind Incident', function (): void {
        $hub = KnowledgeFixtures::incident([
            'title' => 'Example storage outage',
            'body_md' => 'Nothing relevant here.',
            'incident_number' => 42,
            'edited_at' => now()->subDays(3),
        ]);
        $newer = KnowledgeFixtures::incident([
            'title' => 'Example incident 42 notes',
            'body_md' => 'Nothing relevant here.',
            'incident_number' => 7,
            'edited_at' => now(),
        ]);

        $html = (string) $this->get(KnowledgeSearchPage::getUrl(['q' => '42', 'kind' => ['incident']]))->assertOk()->getContent();

        expect(knowledgeSearchPageRowIds($html))->toBe([$hub->getKey(), $newer->getKey()])
            ->and(knowledgeSearchPageRowIds(knowledgeSearchPageHtml('42')))->toBe([$newer->getKey()]);
    });
});

/**
 * The Select of the filter form by its name.
 */
function knowledgeSearchPageSelect(Testable $component, string $name): Select
{
    foreach ($component->instance()->filtersForm->getFlatComponents() as $field) {
        if ($field instanceof Select && $field->getName() === $name) {
            return $field;
        }
    }

    throw new RuntimeException("The filter {$name} is not on the page.");
}

/**
 * The id of the knowledge tag of the name, created when missing, in a system run.
 */
function knowledgeSearchPageTagId(string $name): string
{
    return app(PartnerContext::class)->runAsSystem(static fn (): string => (string) Tag::findOrCreate($name, TagType::Knowledge->value)->getKey());
}

describe('the filters', function (): void {
    it('shows the five Selects in the order Druh, Štítky, Složka, Klient, Projekt with their placeholders and the folder helper', function (): void {
        $component = Livewire::test(KnowledgeSearchPage::class)->assertSee('Včetně podsložek.');

        $expected = [
            'kind' => ['Druh', 'Všechny druhy'],
            'tag' => ['Štítky', 'Všechny štítky'],
            'folder' => ['Složka', 'Všechny složky'],
            'client' => ['Klient', 'Všichni klienti'],
            'project' => ['Projekt', 'Všechny projekty'],
        ];
        $names = [];

        foreach ($component->instance()->filtersForm->getFlatComponents() as $field) {
            if ($field instanceof Select) {
                $names[] = $field->getName();
            }
        }

        expect($names)->toBe(array_keys($expected));

        foreach ($expected as $name => [$label, $placeholder]) {
            $select = knowledgeSearchPageSelect($component, $name);

            expect((string) $select->getLabel())->toBe($label)
                ->and((string) $select->getPlaceholder())->toBe($placeholder);
        }
    });

    it('applies the tag, folder, client and project with the query on submit, keeps them in the URL and lists the same on a fresh mount', function (): void {
        $chain = KnowledgeFixtures::folderChain(2);
        $parties = knowledgeSearchPageParties('Example client alpha', 'Example project alpha');
        $match = KnowledgeFixtures::taggedArticle(['example-red'], [
            'title' => 'Example sigma match',
            'folder_id' => $chain[1]->getKey(),
            'client_id' => $parties['client']->id,
            'project_id' => $parties['project']->id,
        ]);
        $other = KnowledgeFixtures::article(['title' => 'Example sigma other']);
        $tag = knowledgeSearchPageTagId('example-red');
        $root = (string) $chain[0]->getKey();

        Livewire::test(KnowledgeSearchPage::class)
            ->set('data.q', 'Example sigma')
            ->set('filterData.tag', [$tag])
            ->set('filterData.folder', $root)
            ->set('filterData.client', $parties['client']->id)
            ->set('filterData.project', $parties['project']->id)
            ->assertSet('tag', [])
            ->assertSet('folder', null)
            ->call('search')
            ->assertSet('q', 'Example sigma')
            ->assertSet('tag', [$tag])
            ->assertSet('folder', $root)
            ->assertSet('client', $parties['client']->id)
            ->assertSet('project', $parties['project']->id)
            ->assertSee($match->title)
            ->assertDontSee($other->title);

        Livewire::withQueryParams([
            'q' => 'Example sigma',
            'tag' => [$tag],
            'folder' => $root,
            'client' => $parties['client']->id,
            'project' => $parties['project']->id,
        ])
            ->test(KnowledgeSearchPage::class)
            ->assertSee($match->title)
            ->assertDontSee($other->title)
            ->assertSet('filterData.client', $parties['client']->id)
            ->assertSet('filterData.tag', [$tag]);
    });

    it('limits the projects to the chosen client and clears a project of another client', function (): void {
        $alpha = knowledgeSearchPageParties('Example client alpha', 'Example project alpha');
        $beta = knowledgeSearchPageParties('Example client beta', 'Example project beta');

        $component = Livewire::test(KnowledgeSearchPage::class);

        expect(array_keys(knowledgeSearchPageSelect($component, 'project')->getOptions()))
            ->toEqualCanonicalizing([$alpha['project']->id, $beta['project']->id]);

        $component->set('filterData.client', $alpha['client']->id)
            ->set('filterData.project', $alpha['project']->id)
            ->assertSet('filterData.project', $alpha['project']->id);

        expect(array_keys(knowledgeSearchPageSelect($component, 'project')->getOptions()))->toBe([$alpha['project']->id]);

        $component->set('filterData.client', $beta['client']->id)
            ->assertSet('filterData.project', null);

        expect(array_keys(knowledgeSearchPageSelect($component, 'project')->getOptions()))->toBe([$beta['project']->id]);
    });

    it('drops forged values of the URL silently and lists what the same URL without them lists', function (): void {
        $parties = knowledgeSearchPageParties('Example client alpha', 'Example project alpha');
        KnowledgeFixtures::article(['title' => 'Example sigma one', 'client_id' => $parties['client']->id]);
        KnowledgeFixtures::article(['title' => 'Example sigma two']);

        $plain = knowledgeSearchPageRowIds(knowledgeSearchPageHtml('Example sigma'));
        $forged = [
            'q' => 'Example sigma',
            'folder' => ['x'],
            'client' => (string) Str::uuid(),
            'project' => 'not-a-uuid',
            'tag' => ['x', (string) Str::uuid()],
            'kind' => 'no_such_kind',
        ];

        $html = (string) $this->get(KnowledgeSearchPage::getUrl($forged))->assertOk()->getContent();

        expect($plain)->toHaveCount(2)
            ->and(knowledgeSearchPageRowIds($html))->toBe($plain);

        Livewire::withQueryParams($forged)
            ->test(KnowledgeSearchPage::class)
            ->assertSet('folder', null)
            ->assertSet('client', null)
            ->assertSet('project', null)
            ->assertSet('tag', [])
            ->assertSet('kind', [])
            ->assertHasNoErrors();
    });

    it('drops a project of another client and a forged value of the payload on submit without a message', function (): void {
        $alpha = knowledgeSearchPageParties('Example client alpha', 'Example project alpha');
        $beta = knowledgeSearchPageParties('Example client beta', 'Example project beta');

        Livewire::withQueryParams(['client' => $alpha['client']->id, 'project' => $beta['project']->id])
            ->test(KnowledgeSearchPage::class)
            ->assertSet('client', $alpha['client']->id)
            ->assertSet('project', null)
            ->assertHasNoErrors();

        Livewire::test(KnowledgeSearchPage::class)
            ->set('data.q', 'Example')
            ->set('filterData.tag', ['not-a-uuid'])
            ->set('filterData.client', 'not-a-uuid')
            ->call('search')
            ->assertHasNoErrors()
            ->assertSet('tag', [])
            ->assertSet('client', null);
    });
});

describe('the states of the page (D-15)', function (): void {
    it('shows the help with its five lines and the recently changed knowledge with the opening words of the body, without a mark', function (): void {
        $recent = KnowledgeFixtures::article(['title' => 'Example recent note', 'body_md' => 'Opening words of the recent note.']);
        $older = KnowledgeFixtures::article(['title' => 'Example older note', 'body_md' => 'Older body.', 'edited_at' => now()->subDays(5)]);

        $html = (string) $this->get(KnowledgeSearchPage::getUrl())->assertOk()->getContent();
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);

        expect($html)->toContain('Jak hledat')
            ->and($html)->toContain('Naposledy změněné znalosti')
            ->and($html)->not->toContain('Znalosti podle filtrů')
            ->and($html)->not->toContain('Zrušit hledání')
            ->and($html)->not->toContain('Nic jsme nenašli')
            ->and(knowledgeSearchPageRowIds($html))->toBe([$recent->getKey(), $older->getKey()])
            ->and(knowledgeSearchPageRowText($html, $recent))->toContain('Opening words of the recent note.')
            ->and($document->querySelectorAll('li.kokpit-search-row mark')->length)->toBe(0);

        foreach (__('knowledge.search.help.lines') as $line) {
            expect($html)->toContain(e($line));
        }
    });

    it('escapes the opening words of a body that holds markup', function (): void {
        KnowledgeFixtures::article(['title' => 'Example markup note', 'body_md' => 'Opening <script>alert(1)</script> words.']);

        $html = (string) $this->get(KnowledgeSearchPage::getUrl())->assertOk()->getContent();

        expect($html)->toContain('Opening &lt;script&gt;alert(1)&lt;/script&gt; words.')
            ->and($html)->not->toContain('<script>alert(1)</script>');
    });

    it('shows the empty library with the link to the create screen, also when only archived knowledge exists', function (): void {
        foreach ([false, true] as $withArchived) {
            if ($withArchived) {
                KnowledgeFixtures::archived(['title' => 'Example archived note']);
            }

            $html = (string) $this->get(KnowledgeSearchPage::getUrl())->assertOk()->getContent();

            expect($html)->toContain('Zatím tu nejsou žádné znalosti')
                ->and($html)->toContain('href="'.KnowledgeArticleResource::getUrl('create').'"')
                ->and($html)->toContain('Nový článek')
                ->and($html)->not->toContain('Nic jsme nenašli');
        }
    });

    it('lists the knowledge of the filters by change date under its own heading when no query is typed', function (): void {
        $newer = KnowledgeFixtures::article(['title' => 'Example newer note', 'edited_at' => now()->subDay()]);
        $older = KnowledgeFixtures::article(['title' => 'Example older note', 'edited_at' => now()->subDays(4)]);
        KnowledgeFixtures::incident(['title' => 'Example hub note']);

        $html = (string) $this->get(KnowledgeSearchPage::getUrl(['kind' => ['general']]))->assertOk()->getContent();

        expect($html)->toContain('Znalosti podle filtrů')
            ->and($html)->not->toContain('Jak hledat')
            ->and($html)->not->toContain('Naposledy změněné znalosti')
            ->and(knowledgeSearchPageRowIds($html))->toBe([$newer->getKey(), $older->getKey()])
            ->and($html)->toContain('Zrušit hledání');
    });

    it('lists the sub-pages of the filtered lists only for the sub-page kind', function (): void {
        $parties = knowledgeSearchPageParties('Example client alpha', 'Example project alpha');
        $hub = KnowledgeFixtures::incident(['title' => 'Example hub', 'client_id' => $parties['client']->id]);
        $page = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Report, ['title' => 'Example page']);

        $byClient = (string) $this->get(KnowledgeSearchPage::getUrl(['client' => $parties['client']->id]))->assertOk()->getContent();
        $bySubPage = (string) $this->get(KnowledgeSearchPage::getUrl(['kind' => ['incident_page'], 'client' => $parties['client']->id]))->assertOk()->getContent();

        expect(knowledgeSearchPageRowIds($byClient))->toBe([$hub->getKey()])
            ->and(knowledgeSearchPageRowIds($bySubPage))->toBe([$page->getKey()]);
    });

    it('shows the empty state with its next step and the reset for a query and for a filter that match nothing', function (): void {
        KnowledgeSearchCorpus::czech();

        $byQuery = knowledgeSearchPageHtml('nonexistentword');
        $byFilter = (string) $this->get(KnowledgeSearchPage::getUrl(['kind' => ['retrospective']]))->assertOk()->getContent();

        foreach ([$byQuery, $byFilter] as $html) {
            expect($html)->toContain('Nic jsme nenašli')
                ->and($html)->toContain('Zkuste kratší začátek slova')
                ->and($html)->toContain('Zrušit hledání')
                ->and($html)->not->toContain('Zatím tu nejsou žádné znalosti')
                ->and(knowledgeSearchPageRowIds($html))->toBe([]);
        }
    });

    it('clears the query and every filter on the reset and returns to the initial state', function (): void {
        $parties = knowledgeSearchPageParties('Example client alpha', 'Example project alpha');
        KnowledgeFixtures::article(['title' => 'Example sigma note', 'client_id' => $parties['client']->id]);

        Livewire::withQueryParams([
            'q' => 'nonexistentword',
            'kind' => ['general'],
            'client' => $parties['client']->id,
            'project' => $parties['project']->id,
        ])
            ->test(KnowledgeSearchPage::class)
            ->assertSee('Nic jsme nenašli')
            ->call('resetSearch')
            ->assertSet('q', '')
            ->assertSet('kind', [])
            ->assertSet('tag', [])
            ->assertSet('folder', null)
            ->assertSet('client', null)
            ->assertSet('project', null)
            ->assertSet('data.q', '')
            ->assertSet('filterData.client', null)
            ->assertSee('Jak hledat')
            ->assertSee('Example sigma note')
            ->assertDontSee('Zrušit hledání');
    });

    it('shows the reset only while a query or a filter is set', function (): void {
        KnowledgeFixtures::article(['title' => 'Example sigma note']);

        expect((string) $this->get(KnowledgeSearchPage::getUrl())->assertOk()->getContent())->not->toContain('Zrušit hledání')
            ->and(knowledgeSearchPageHtml('sigma'))->toContain('Zrušit hledání');
    });

    it('prints the loading feedback: the submit button disables itself and the list area is dimmed and marked busy', function (): void {
        KnowledgeFixtures::article(['title' => 'Example sigma note']);

        foreach ([(string) $this->get(KnowledgeSearchPage::getUrl())->assertOk()->getContent(), knowledgeSearchPageHtml('sigma')] as $html) {
            expect($html)->toContain('wire:loading.attr="disabled"')
                ->and($html)->toContain('wire:loading.attr="aria-busy"')
                ->and($html)->toContain('wire:loading.class="opacity-60"');
        }
    });
});

describe('a failed search', function (): void {
    it('answers with the danger notification and an empty list, keeps the page usable and reports the class and the SQLSTATE only', function (): void {
        KnowledgeFixtures::article(['title' => 'Example sigma broken', 'body_md' => 'Example body.']);
        $canary = 'canary'.'query'.'zzz';

        // The query now names a text search configuration that does not exist; RefreshDatabase rolls the rename back.
        DB::statement('ALTER TEXT SEARCH CONFIGURATION public.kokpit_cs RENAME TO kokpit_cs_renamed');
        Exceptions::fake();

        Livewire::test(KnowledgeSearchPage::class)
            ->set('data.q', $canary)
            ->call('search')
            ->assertNotified(__('knowledge.search.error'))
            ->assertSet('q', $canary)
            ->assertDontSee('Example sigma broken')
            ->assertDontSee('Nic jsme nenašli');

        Exceptions::assertReported(static fn (KnowledgeSearchFailed $failure): bool => preg_match('/^The knowledge search failed: \S+ \(SQLSTATE [0-9A-Z]{5}\)$/', $failure->getMessage()) === 1
            && ! str_contains($failure->getMessage(), $canary)
            && ! str_contains($failure->getMessage(), 'unknown')
            && $failure->getPrevious() === null);

        // The rolled back statement leaves the connection usable: the page without a query still lists the knowledge.
        $html = (string) $this->get(KnowledgeSearchPage::getUrl())->assertOk()->getContent();

        expect($html)->toContain('Example sigma broken');
    });
});

/**
 * A fictional client and one of its projects, written in a system run.
 *
 * @return array{client: Client, project: Project}
 */
function knowledgeSearchPageParties(string $clientName, string $projectName): array
{
    return app(PartnerContext::class)->runAsSystem(static function () use ($clientName, $projectName): array {
        $client = Client::factory()->create(['name' => $clientName]);
        $project = Project::factory()->create(['client_id' => $client->id, 'name' => $projectName]);

        return ['client' => $client, 'project' => $project];
    });
}

/**
 * The result row (the list item) of an article in a rendered page, or null.
 */
function knowledgeSearchPageRow(string $html, KnowledgeArticle $article): ?Element
{
    $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);

    foreach ($document->querySelectorAll('li.kokpit-search-row') as $row) {
        if ($row->getAttribute('wire:key') === 'knowledge-hit-'.$article->getKey()) {
            return $row;
        }
    }

    return null;
}

/**
 * The visible text of a row with its white space collapsed.
 */
function knowledgeSearchPageRowText(string $html, KnowledgeArticle $article): string
{
    $row = knowledgeSearchPageRow($html, $article);

    expect($row)->not->toBeNull();

    return trim((string) preg_replace('/\s+/u', ' ', (string) $row?->textContent));
}

/**
 * The selectors of the search stylesheet, comments removed.
 *
 * @return list<string>
 */
function knowledgeSearchPageSelectors(): array
{
    $css = (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents(resource_path('css/kokpit-search.css')));
    preg_match_all('/([^{}]+)\{/', $css, $matches);

    $selectors = [];

    foreach ($matches[1] as $header) {
        foreach (preg_split('/,(?![^(]*\))/', trim($header)) ?: [] as $selector) {
            if (! str_starts_with(trim($selector), '@media')) {
                $selectors[] = trim($selector);
            }
        }
    }

    return $selectors;
}

describe('the content of a result row', function (): void {
    it('shows the kind, both folder names in order, the client and the project of an article, and Bez složky without a folder', function (): void {
        $chain = KnowledgeFixtures::folderChain(2);
        $parties = knowledgeSearchPageParties('Example client alpha', 'Example project alpha');

        $filed = KnowledgeFixtures::article([
            'title' => 'Example filed note',
            'body_md' => 'zetaquux filed',
            'folder_id' => $chain[1]->getKey(),
            'client_id' => $parties['client']->id,
            'project_id' => $parties['project']->id,
        ]);
        $loose = KnowledgeFixtures::article(['title' => 'Example loose note', 'body_md' => 'zetaquux loose']);

        $html = knowledgeSearchPageHtml('zetaquux');
        $filedText = knowledgeSearchPageRowText($html, $filed);
        $looseText = knowledgeSearchPageRowText($html, $loose);

        expect($filedText)->toContain(ArticleKind::General->getLabel())
            ->and($filedText)->toContain('Example level 1')
            ->and($filedText)->toContain('Example level 2')
            ->and(mb_strpos($filedText, 'Example level 1'))->toBeLessThan((int) mb_strpos($filedText, 'Example level 2'))
            ->and($filedText)->toContain('Klient Example client alpha')
            ->and($filedText)->toContain('Projekt Example project alpha')
            ->and($filedText)->not->toContain('Bez složky')
            ->and($looseText)->toContain('Bez složky')
            ->and($looseText)->not->toContain('Klient')
            ->and($looseText)->not->toContain('Projekt');
    });

    it('shows the number and the status of a hub, and the number and the page type of a sub-page with the client and project of the hub', function (): void {
        $parties = knowledgeSearchPageParties('Example client beta', 'Example project beta');

        $hub = KnowledgeFixtures::incident([
            'title' => 'Example row hub',
            'body_md' => 'zetaquux hub',
            'incident_number' => 42,
            'client_id' => $parties['client']->id,
            'project_id' => $parties['project']->id,
        ]);
        $page = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Report, ['title' => 'Example report page', 'body_md' => 'zetaquux page']);

        $html = knowledgeSearchPageHtml('zetaquux');
        $hubText = knowledgeSearchPageRowText($html, $hub);
        $pageText = knowledgeSearchPageRowText($html, $page);

        expect($hubText)->toContain(ArticleKind::Incident->getLabel())
            ->and($hubText)->toContain('INC-0042')
            ->and($hubText)->toContain(IncidentStatus::Open->getLabel())
            ->and($hubText)->toContain('Example client beta')
            ->and($hubText)->toContain('Example project beta')
            ->and($pageText)->toContain(ArticleKind::IncidentPage->getLabel())
            ->and($pageText)->toContain('INC-0042')
            ->and($pageText)->toContain(IncidentPageType::Report->getLabel())
            ->and(mb_strpos($pageText, 'INC-0042'))->toBeLessThan((int) mb_strpos($pageText, IncidentPageType::Report->getLabel()))
            ->and($pageText)->not->toContain(IncidentStatus::Open->getLabel())
            ->and($pageText)->toContain('Example client beta')
            ->and($pageText)->toContain('Example project beta');
    });

    it('shows the project of a retrospective and keeps the name of an archived client', function (): void {
        $parties = knowledgeSearchPageParties('Example client gamma', 'Example project gamma');
        $retrospective = KnowledgeFixtures::retrospective($parties['project'], ['title' => 'Example look back', 'body_md' => 'zetaquux look back']);

        app(PartnerContext::class)->runAsSystem(static function () use ($parties): void {
            $parties['client']->delete();
        });

        $text = knowledgeSearchPageRowText(knowledgeSearchPageHtml('zetaquux'), $retrospective);

        expect($text)->toContain(ArticleKind::Retrospective->getLabel())
            ->and($text)->toContain('Projekt Example project gamma')
            ->and($text)->toContain('Klient Example client gamma');
    });

    it('carries the full title in the title attribute and shows neither the tags nor the change date', function (): void {
        $title = 'Example article with a rather long title that the row clamps to two lines on a narrow screen';
        $article = KnowledgeFixtures::taggedArticle(['example-hidden-tag'], [
            'title' => $title,
            'body_md' => 'zetaquux body',
            'edited_at' => CarbonImmutable::parse('2026-03-14 10:00:00', 'UTC'),
        ]);

        $html = knowledgeSearchPageHtml('zetaquux');
        $row = knowledgeSearchPageRow($html, $article);
        $text = knowledgeSearchPageRowText($html, $article);

        expect($row)->not->toBeNull()
            ->and($row?->querySelector('.kokpit-search-title')?->getAttribute('title'))->toBe($title)
            ->and($row?->querySelectorAll('a'))->toHaveCount(1)
            ->and($text)->not->toContain('example-hidden-tag')
            ->and($text)->not->toContain('14. 3. 2026')
            ->and($text)->not->toContain('14.03.2026')
            ->and($text)->not->toContain('2026-03-14');
    });
});

describe('the section a hub matched in', function (): void {
    it('names the follow-ups for a word only a follow-up holds and highlights it in the snippet', function (): void {
        $corpus = KnowledgeSearchCorpus::hubWithRows();

        $html = knowledgeSearchPageHtml('quokkafollowup');
        $row = knowledgeSearchPageRow($html, $corpus['hub']);

        expect($row)->not->toBeNull()
            ->and(knowledgeSearchPageRowText($html, $corpus['hub']))->toContain('Shoda v: Následné úkoly');

        $marks = $row?->querySelectorAll('.kokpit-search-snippet mark');

        expect($marks?->length)->toBeGreaterThan(0)
            ->and($marks?->item(0)?->textContent)->toBe('quokkafollowup');
    });

    it('names the matching section for each of the four row kinds', function (): void {
        $corpus = KnowledgeSearchCorpus::hubWithRows();

        $expected = [
            'quokkacause' => 'Příčiny',
            'quokkatimeline' => 'Časová osa',
            'quokkaaction' => 'Provedené kroky',
            'quokkafollowup' => 'Následné úkoly',
        ];

        foreach ($expected as $word => $section) {
            expect(knowledgeSearchPageRowText(knowledgeSearchPageHtml($word), $corpus['hub']))->toContain('Shoda v: '.$section);
        }
    });

    it('shows no section badge for a hub found through its body', function (): void {
        $hub = KnowledgeFixtures::incident(['title' => 'Example body hub', 'body_md' => 'The zetaquux outage notes.']);

        $text = knowledgeSearchPageRowText(knowledgeSearchPageHtml('zetaquux'), $hub);

        expect($text)->not->toContain('Shoda v:');
    });
});

describe('the ellipses of a snippet', function (): void {
    it('prints a leading and a trailing ellipsis for a snippet cut from the middle of a long body', function (): void {
        $words = array_map(static fn (int $number): string => 'word'.$number, range(1, 300));
        $body = implode(' ', array_slice($words, 0, 150)).' zetaquux '.implode(' ', array_slice($words, 150));
        $article = KnowledgeFixtures::article(['title' => 'Example long body', 'body_md' => $body]);

        $row = knowledgeSearchPageRow(knowledgeSearchPageHtml('zetaquux'), $article);
        $snippet = trim((string) $row?->querySelector('.kokpit-search-snippet')?->textContent);

        expect($snippet)->toStartWith('…')
            ->and($snippet)->toEndWith('…')
            ->and($snippet)->toContain('zetaquux');
    });

    it('prints no ellipsis for a snippet that covers a short body whole', function (): void {
        $article = KnowledgeFixtures::article(['title' => 'Example short body', 'body_md' => 'zetaquux note for a short body.']);

        $row = knowledgeSearchPageRow(knowledgeSearchPageHtml('zetaquux'), $article);
        $snippet = trim((string) $row?->querySelector('.kokpit-search-snippet')?->textContent);

        expect($snippet)->toStartWith('zetaquux note')
            ->and($snippet)->toContain('short body')
            ->and($snippet)->not->toContain('…');
    });
});

describe('the stylesheet of the rows', function (): void {
    it('is registered as a Filament asset of the app package', function (): void {
        $style = null;

        foreach (FilamentAsset::getStyles(['app']) as $asset) {
            if ($asset instanceof Asset && $asset->getId() === 'kokpit-search') {
                $style = $asset;
            }
        }

        expect($style)->toBeInstanceOf(Css::class)
            ->and($style->getPackage())->toBe('app')
            ->and($style->getPath())->toBe(resource_path('css/kokpit-search.css'))
            ->and($style->getRelativePublicPath())->toBe('css/app/kokpit-search.css');
    });

    it('keeps every selector under a search class, in light and dark mode', function (): void {
        $selectors = knowledgeSearchPageSelectors();

        expect(count($selectors))->toBeGreaterThanOrEqual(10);

        foreach ($selectors as $selector) {
            expect(preg_match('/^(\.dark )?\.kokpit-search-/', $selector))->toBe(1, "unscoped selector: {$selector}");
        }

        expect($selectors)->toContain('.kokpit-search-snippet mark')
            ->and($selectors)->toContain('.dark .kokpit-search-snippet mark');
    });

    it('clamps the title to 2 lines and the snippet to 3 and wraps long unbroken text', function (): void {
        $css = (string) file_get_contents(resource_path('css/kokpit-search.css'));

        expect($css)->toContain('-webkit-line-clamp: 2')
            ->and($css)->toContain('-webkit-line-clamp: 3')
            ->and($css)->toContain('overflow-wrap: anywhere')
            ->and($css)->toContain('font-variant-numeric: tabular-nums');
    });
});
