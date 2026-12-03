<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Client;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Enums\IncidentPageType;
use App\Domain\Knowledge\Exceptions\KnowledgeSearchFailed;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Queries\KnowledgeSearch;
use App\Domain\Knowledge\Queries\SearchFilters;
use App\Domain\Knowledge\Queries\SearchHit;
use App\Domain\Knowledge\Queries\SearchQuery;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Tag;
use App\Domain\Shared\Tags\TagType;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;
use Tests\Support\KnowledgeSearchCorpus;

/*
 * The search class on a corpus of fictional knowledge (SRCH-02, SRCH-04; D-02, D-04, D-05, D-08, D-17, PD-22-2): the
 * words fold diacritics and case, match as word prefixes and narrow each other, the title outranks a body that repeats
 * the word, equal matches list the newest change first, archived knowledge is never found, and the source of the class
 * never reads around the scopes of the model. Helpers carry the prefix `knowledgeSearchQuery`, because Pest loads every
 * test file into one namespace.
 */

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(Canary::admin());
});

/**
 * The one place of this file that calls the search class (R-22-01-8): the page of hits of a typed text.
 *
 * @param  list<ArticleKind>  $kinds  what the bare number rule of the parser sees; defaults to the kinds of the filters
 * @param  SearchFilters|null  $filters  null means no filter
 * @return LengthAwarePaginator<int, SearchHit>
 */
function knowledgeSearchQueryHits(string $text, array $kinds = [], int $page = 1, ?SearchFilters $filters = null): LengthAwarePaginator
{
    $filters ??= SearchFilters::none();

    return KnowledgeSearch::forViewer()->search(SearchQuery::parse($text, $kinds === [] ? $filters->kinds : $kinds), $filters, $page);
}

/**
 * The titles of the hits of a typed text, in the order of the page.
 *
 * @param  list<ArticleKind>  $kinds
 * @return list<string>
 */
function knowledgeSearchQueryTitles(string $text, array $kinds = [], int $page = 1, ?SearchFilters $filters = null): array
{
    return array_values(array_map(
        static fn ($hit): string => $hit->article->title,
        knowledgeSearchQueryHits($text, $kinds, $page, $filters)->items(),
    ));
}

/**
 * The one call of this file to the list of an empty query (R-22-04-6): the page of hits by change date.
 *
 * @return LengthAwarePaginator<int, SearchHit>
 */
function knowledgeSearchQueryRecent(?SearchFilters $filters = null, int $page = 1): LengthAwarePaginator
{
    return KnowledgeSearch::forViewer()->recent($filters ?? SearchFilters::none(), $page);
}

/**
 * The titles of the recent list, in the order of the page.
 *
 * @return list<string>
 */
function knowledgeSearchQueryRecentTitles(?SearchFilters $filters = null, int $page = 1): array
{
    return array_values(array_map(
        static fn ($hit): string => $hit->article->title,
        knowledgeSearchQueryRecent($filters, $page)->items(),
    ));
}

/**
 * The titles of some articles.
 *
 * @param  list<KnowledgeArticle>  $articles
 * @return list<string>
 */
function knowledgeSearchQueryTitlesOf(array $articles): array
{
    return array_values(array_map(static fn (KnowledgeArticle $article): string => $article->title, $articles));
}

/**
 * The calls of a PHP source that read around the scopes of the model, found on tokens so a comment or a string that
 * names them does not count: removing a global scope, including archived rows, the raw table query and `from()`.
 *
 * @return list<string>
 */
function knowledgeSearchQueryScopeEscapes(string $source): array
{
    $tokens = [];

    foreach (token_get_all($source) as $token) {
        if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }

        $tokens[] = is_array($token) ? $token[1] : $token;
    }

    $found = [];

    foreach ($tokens as $index => $text) {
        $lower = strtolower($text);
        $previous = $tokens[$index - 1] ?? '';

        if (in_array($lower, ['withoutglobalscope', 'withoutglobalscopes', 'withtrashed', 'onlytrashed', 'withoutscopes'], true)) {
            $found[] = $text;
        }

        if ($text === 'DB' || str_ends_with($text, '\\DB')) {
            $found[] = $text;
        }

        if ($lower === 'from' && $previous === '->') {
            $found[] = 'from()';
        }
    }

    return $found;
}

describe('words, diacritics and prefixes', function (): void {
    it('finds the accented article by zlutoucky, ZLUTOUCKY, Žluťoučký and a prefix', function (string $typed): void {
        KnowledgeSearchCorpus::czech();

        expect(knowledgeSearchQueryTitles($typed))->toBe(['Příliš žluťoučký kůň']);
    })->with(['zlutoucky', 'ZLUTOUCKY', 'Žluťoučký', 'zluto', 'prilis kun']);

    it('finds the same article for a decomposed spelling of the typed text', function (): void {
        KnowledgeSearchCorpus::czech();

        $decomposed = (string) Normalizer::normalize('Žluťoučký', Normalizer::FORM_D);

        expect(knowledgeSearchQueryTitles($decomposed))->toBe(['Příliš žluťoučký kůň']);
    });

    it('finds the article whose body holds konfigurace by konfig', function (): void {
        $corpus = KnowledgeSearchCorpus::czech();

        expect(knowledgeSearchQueryTitles('konfig'))->toBe([$corpus['config']->title]);
    });

    it('returns only knowledge that matches every word', function (): void {
        $corpus = KnowledgeSearchCorpus::czech();
        KnowledgeFixtures::article(['title' => 'Example only zeta', 'body_md' => 'A lone zeta word.']);

        expect(knowledgeSearchQueryTitles('konfig serveru'))->toBe([$corpus['config']->title])
            ->and(knowledgeSearchQueryTitles('konfig zeta'))->toBe([])
            ->and(knowledgeSearchQueryTitles('zeta'))->toBe(['Example only zeta']);
    });

    it('gives an empty page without a query for an empty or unusable text', function (): void {
        KnowledgeSearchCorpus::czech();

        foreach (['', '   ', '!!', '- !'] as $typed) {
            $hits = knowledgeSearchQueryHits($typed);

            expect($hits->total())->toBe(0)
                ->and($hits->items())->toBe([]);
        }
    });

    it('does not break on text that looks like tsquery syntax', function (): void {
        KnowledgeSearchCorpus::czech();

        foreach (["konfig'", 'konfig & | ! ( ) :*', '<->', '\\', '"konfig"', 'konfig:*A'] as $typed) {
            expect(knowledgeSearchQueryHits($typed)->total())->toBeInt();
        }
    });
});

describe('the order of the hits', function (): void {
    it('lists the title match above an article that repeats the word 50 times only in its body', function (): void {
        $corpus = KnowledgeSearchCorpus::titleVersusBody('konfig');

        expect(knowledgeSearchQueryTitles('konfig'))->toBe([$corpus['title']->title, $corpus['body']->title])
            ->and(knowledgeSearchQueryTitles('konfig'))->not->toBe([$corpus['body']->title, $corpus['title']->title]);
    });

    it('lists equal matches by the newest change first', function (): void {
        $articles = KnowledgeSearchCorpus::many(3, 'Example sigma');

        expect(knowledgeSearchQueryTitles('sigma'))->toBe(knowledgeSearchQueryTitlesOf($articles));
    });

    it('lists equal matches with an equal change time by the higher id first', function (): void {
        $at = now();
        $first = KnowledgeFixtures::article(['title' => 'Example tau first', 'edited_at' => $at]);
        $second = KnowledgeFixtures::article(['title' => 'Example tau second', 'edited_at' => $at]);

        expect($second->getKey() > $first->getKey())->toBeTrue()
            ->and(knowledgeSearchQueryTitles('tau'))->toBe(['Example tau second', 'Example tau first']);
    });
});

describe('which knowledge is found', function (): void {
    it('finds a general article, a hub, a sub-page and a retrospective, and never archived knowledge', function (): void {
        $corpus = KnowledgeSearchCorpus::allKinds('Example zeta');

        $expected = knowledgeSearchQueryTitlesOf([$corpus['general'], $corpus['hub'], $corpus['page'], $corpus['retrospective']]);
        $found = knowledgeSearchQueryTitles('Example zeta');

        expect($found)->toEqualCanonicalizing($expected)
            ->and($found)->not->toContain($corpus['archived']->title)
            ->and($found)->not->toContain($corpus['archivedHub']->title)
            ->and($found)->not->toContain($corpus['orphanPage']->title);
    });

    it('finds nothing for a Partner, whatever the corpus holds', function (): void {
        KnowledgeSearchCorpus::czech();
        $this->actingAs(Canary::partnerFor(Canary::twoClients()[0]));

        expect(knowledgeSearchQueryTitles('zlutoucky'))->toBe([]);
    });
});

describe('the source of the search class', function (): void {
    it('reads no row around the scopes of the model', function (): void {
        $source = (string) file_get_contents((string) (new ReflectionClass(KnowledgeSearch::class))->getFileName());

        expect(knowledgeSearchQueryScopeEscapes($source))->toBe([]);
    });

    it('reports a source that removes a scope, includes archived rows or queries a table by name', function (): void {
        $violation = "<?php\n\$a = KnowledgeArticle::query()->withoutGlobalScopes()->withTrashed()->onlyTrashed();\n\$b = DB::table('x');\n\$c = \$q->from('knowledge_articles');\n";
        $clean = "<?php\n// withTrashed() and DB::table() in a comment\n\$a = 'withoutGlobalScopes';\n\$b = KnowledgeArticle::query();\n";

        expect(knowledgeSearchQueryScopeEscapes($violation))->toBe(['withoutGlobalScopes', 'withTrashed', 'onlyTrashed', 'DB', 'from()'])
            ->and(knowledgeSearchQueryScopeEscapes($clean))->toBe([]);
    });
});

/**
 * The id of the knowledge tag of the name, created when missing, in a system run.
 */
function knowledgeSearchQueryTagId(string $name): string
{
    return app(PartnerContext::class)->runAsSystem(static fn (): string => (string) Tag::findOrCreate($name, TagType::Knowledge->value)->getKey());
}

/**
 * A fictional client and one of its projects, written in a system run.
 *
 * @return array{client: Client, project: Project}
 */
function knowledgeSearchQueryParties(string $clientName, string $projectName): array
{
    return app(PartnerContext::class)->runAsSystem(static function () use ($clientName, $projectName): array {
        $client = Client::factory()->create(['name' => $clientName]);
        $project = Project::factory()->create(['client_id' => $client->id, 'name' => $projectName]);

        return ['client' => $client, 'project' => $project];
    });
}

/**
 * A hub numbered 42 whose text holds no 42, and a general article that mentions INC-0042 and is newer.
 *
 * @return array{hub: KnowledgeArticle, mention: KnowledgeArticle}
 */
function knowledgeSearchQueryNumberCorpus(): array
{
    return [
        'hub' => KnowledgeFixtures::incident([
            'title' => 'Example storage outage',
            'body_md' => 'Nothing relevant here.',
            'incident_number' => 42,
            'edited_at' => now()->subDays(3),
        ]),
        'mention' => KnowledgeFixtures::article([
            'title' => 'Example weekly review',
            'body_md' => 'We discussed INC-0042 at length.',
            'edited_at' => now(),
        ]),
    ];
}

describe('the kind filter (D-14, PD-22-4)', function (): void {
    it('lists only the kinds asked for and everything for no kind', function (): void {
        $corpus = KnowledgeSearchCorpus::allKinds('Example kappa');
        $titles = static fn (array $kinds): array => knowledgeSearchQueryTitles('Example kappa', [], 1, SearchFilters::fromInput(['kind' => $kinds]));

        expect($titles(['incident']))->toBe([$corpus['hub']->title])
            ->and($titles(['general', 'retrospective']))->toEqualCanonicalizing([$corpus['general']->title, $corpus['retrospective']->title])
            ->and($titles(['incident_page']))->toBe([$corpus['page']->title])
            ->and($titles([]))->toHaveCount(4);
    });

    it('drops a kind it does not know and a nested array without an error', function (): void {
        $corpus = KnowledgeSearchCorpus::allKinds('Example kappa');
        $filters = SearchFilters::fromInput(['kind' => ['no_such_kind', ['incident'], 7, 'incident']]);

        expect($filters->kinds)->toBe([ArticleKind::Incident])
            ->and(knowledgeSearchQueryTitles('Example kappa', [], 1, $filters))->toBe([$corpus['hub']->title])
            ->and(SearchFilters::fromInput(['kind' => ['no_such_kind']])->isEmpty())->toBeTrue();
    });

    it('lists incident 42 first for the bare number under the incident kind, and has no number tier without it', function (): void {
        $corpus = knowledgeSearchQueryNumberCorpus();
        $newer = KnowledgeFixtures::incident([
            'title' => 'Example incident 42 notes',
            'body_md' => 'Nothing relevant here.',
            'incident_number' => 7,
            'edited_at' => now(),
        ]);
        $filters = SearchFilters::fromInput(['kind' => ['incident']]);

        expect(knowledgeSearchQueryTitles('42', [], 1, $filters))->toBe([$corpus['hub']->title, $newer->title])
            ->and(knowledgeSearchQueryTitles('42'))->toBe([$newer->title]);
    });
});

describe('the tag, folder, client and project filters (D-14, PD-22-8)', function (): void {
    it('requires every selected tag', function (): void {
        $both = KnowledgeFixtures::taggedArticle(['example-red', 'example-blue'], ['title' => 'Example sigma both tags']);
        $red = KnowledgeFixtures::taggedArticle(['example-red'], ['title' => 'Example sigma red only']);
        KnowledgeFixtures::article(['title' => 'Example sigma untagged']);

        $titles = static fn (array $tags): array => knowledgeSearchQueryTitles('Example sigma', [], 1, SearchFilters::fromInput(['tag' => array_map(knowledgeSearchQueryTagId(...), $tags)]));

        expect($titles(['example-red']))->toEqualCanonicalizing([$both->title, $red->title])
            ->and($titles(['example-red', 'example-blue']))->toBe([$both->title])
            ->and($titles([]))->toHaveCount(3);
    });

    it('returns the articles of the folder and of its subfolders and never a hub, a sub-page or a retrospective', function (): void {
        $chain = KnowledgeFixtures::folderChain(2);
        $root = KnowledgeFixtures::article(['title' => 'Example sigma in the root', 'folder_id' => $chain[0]->getKey()]);
        $child = KnowledgeFixtures::article(['title' => 'Example sigma in the child', 'folder_id' => $chain[1]->getKey()]);
        KnowledgeFixtures::article(['title' => 'Example sigma without a folder']);
        KnowledgeSearchCorpus::allKinds('Example sigma');

        $titles = static fn (int $level): array => knowledgeSearchQueryTitles('Example sigma', [], 1, SearchFilters::fromInput(['folder' => (string) $chain[$level]->getKey()]));

        expect($titles(0))->toEqualCanonicalizing([$root->title, $child->title])
            ->and($titles(1))->toBe([$child->title]);
    });

    it('matches the client through the hub for a sub-page and keeps the clients apart', function (): void {
        $alpha = knowledgeSearchQueryParties('Example client alpha', 'Example project alpha');
        $beta = knowledgeSearchQueryParties('Example client beta', 'Example project beta');

        $own = KnowledgeFixtures::article(['title' => 'Example sigma own article', 'client_id' => $alpha['client']->id]);
        $hub = KnowledgeFixtures::incident(['title' => 'Example sigma alpha hub', 'client_id' => $alpha['client']->id, 'project_id' => $alpha['project']->id]);
        $page = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Report, ['title' => 'Example sigma alpha page']);
        KnowledgeFixtures::incident(['title' => 'Example sigma beta hub', 'client_id' => $beta['client']->id, 'project_id' => $beta['project']->id]);
        KnowledgeFixtures::article(['title' => 'Example sigma without a client']);

        $filters = SearchFilters::fromInput(['client' => $alpha['client']->id]);

        expect($filters->clientId)->toBe($alpha['client']->id)
            ->and(knowledgeSearchQueryTitles('Example sigma', [], 1, $filters))->toEqualCanonicalizing([$own->title, $hub->title, $page->title]);
    });

    it('matches the project through the hub for a sub-page and keeps the projects apart', function (): void {
        $alpha = knowledgeSearchQueryParties('Example client alpha', 'Example project alpha');
        $beta = knowledgeSearchQueryParties('Example client beta', 'Example project beta');

        $hub = KnowledgeFixtures::incident(['title' => 'Example sigma alpha hub', 'client_id' => $alpha['client']->id, 'project_id' => $alpha['project']->id]);
        $page = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Report, ['title' => 'Example sigma alpha page']);
        KnowledgeFixtures::article(['title' => 'Example sigma client only', 'client_id' => $alpha['client']->id]);
        KnowledgeFixtures::incident(['title' => 'Example sigma beta hub', 'client_id' => $beta['client']->id, 'project_id' => $beta['project']->id]);

        $filters = SearchFilters::fromInput(['client' => $alpha['client']->id, 'project' => $alpha['project']->id]);

        expect(knowledgeSearchQueryTitles('Example sigma', [], 1, $filters))->toEqualCanonicalizing([$hub->title, $page->title]);
    });

    it('matches a tag of a hub for the hub and for its sub-page', function (): void {
        $hub = KnowledgeFixtures::taggedArticle(['example-red'], ['kind' => ArticleKind::Incident, 'title' => 'Example sigma tagged hub']);
        $page = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Report, ['title' => 'Example sigma tagged hub page']);
        KnowledgeFixtures::incident(['title' => 'Example sigma untagged hub']);
        $tag = knowledgeSearchQueryTagId('example-red');

        $titles = static fn (array $kinds): array => knowledgeSearchQueryTitles('Example sigma', [], 1, SearchFilters::fromInput(['tag' => [$tag], 'kind' => $kinds]));

        expect($titles([]))->toEqualCanonicalizing([$hub->title, $page->title])
            ->and($titles(['incident']))->toBe([$hub->title])
            ->and($titles(['incident_page']))->toBe([$page->title]);
    });

    it('combines the filters with each other and with the words', function (): void {
        $alpha = knowledgeSearchQueryParties('Example client alpha', 'Example project alpha');
        $match = KnowledgeFixtures::taggedArticle(['example-red'], ['title' => 'Example sigma match', 'client_id' => $alpha['client']->id]);
        KnowledgeFixtures::taggedArticle(['example-red'], ['title' => 'Example sigma other client']);
        KnowledgeFixtures::article(['title' => 'Example sigma not tagged', 'client_id' => $alpha['client']->id]);

        $filters = SearchFilters::fromInput(['tag' => [knowledgeSearchQueryTagId('example-red')], 'client' => $alpha['client']->id, 'kind' => ['general']]);

        expect(knowledgeSearchQueryTitles('Example sigma', [], 1, $filters))->toBe([$match->title])
            ->and(knowledgeSearchQueryTitles('Example nomatchword', [], 1, $filters))->toBe([]);
    });
});

describe('the recent list of an empty query (D-15, PD-22-1, PD-22-7)', function (): void {
    it('lists articles, hubs and retrospectives newest change first, never a sub-page, never an archived article', function (): void {
        $project = knowledgeSearchQueryParties('Example client', 'Example project')['project'];
        $general = KnowledgeFixtures::article(['title' => 'Example general', 'edited_at' => now()->subDays(3)]);
        $hub = KnowledgeFixtures::incident(['title' => 'Example hub', 'edited_at' => now()->subDays(2)]);
        $retrospective = KnowledgeFixtures::retrospective($project, ['title' => 'Example retrospective', 'edited_at' => now()->subDay()]);
        KnowledgeFixtures::incidentPage($hub, IncidentPageType::Report, ['title' => 'Example sub-page', 'edited_at' => now()]);
        KnowledgeFixtures::archived(['title' => 'Example archived', 'edited_at' => now()]);

        expect(knowledgeSearchQueryRecentTitles())->toBe([$retrospective->title, $hub->title, $general->title]);
    });

    it('lists the sub-pages only when the kind filter contains the sub-page kind, never one of an archived hub', function (): void {
        $corpus = KnowledgeSearchCorpus::allKinds('Example kappa');

        $pages = knowledgeSearchQueryRecentTitles(SearchFilters::fromInput(['kind' => ['incident_page']]));
        $both = knowledgeSearchQueryRecentTitles(SearchFilters::fromInput(['kind' => ['incident_page', 'incident']]));

        expect($pages)->toBe([$corpus['page']->title])
            ->and($both)->toEqualCanonicalizing([$corpus['page']->title, $corpus['hub']->title])
            ->and(knowledgeSearchQueryRecentTitles())->not->toContain($corpus['page']->title)
            ->and(knowledgeSearchQueryRecentTitles())->not->toContain($corpus['orphanPage']->title)
            ->and(knowledgeSearchQueryRecentTitles())->not->toContain($corpus['archived']->title);
    });

    it('applies the filters and pages of 20', function (): void {
        $parties = knowledgeSearchQueryParties('Example client alpha', 'Example project alpha');
        $own = KnowledgeFixtures::article(['title' => 'Example own', 'client_id' => $parties['client']->id]);
        KnowledgeFixtures::article(['title' => 'Example foreign']);

        expect(knowledgeSearchQueryRecentTitles(SearchFilters::fromInput(['client' => $parties['client']->id])))->toBe([$own->title]);

        KnowledgeSearchCorpus::many(25, 'Example theta');

        $first = knowledgeSearchQueryRecent();
        $second = knowledgeSearchQueryRecent(null, 2);

        expect($first->total())->toBe(27)
            ->and($first->items())->toHaveCount(20)
            ->and($second->items())->toHaveCount(7);
    });

    it('gives the opening words of the body as an escaped snippet without a highlight', function (): void {
        KnowledgeFixtures::article(['title' => 'Example markup', 'body_md' => 'Opening <b>words</b> & more of the body.']);
        KnowledgeFixtures::article(['title' => 'Example long', 'body_md' => str_repeat('lorem ipsum dolor ', 100)]);
        KnowledgeFixtures::article(['title' => 'Example empty body', 'body_md' => '']);

        $hits = [];

        foreach (knowledgeSearchQueryRecent()->items() as $hit) {
            $hits[$hit->article->title] = $hit;
        }

        expect((string) $hits['Example markup']->snippet)->toBe('Opening &lt;b&gt;words&lt;/b&gt; &amp; more of the body.')
            ->and($hits['Example markup']->cutEnd)->toBeFalse()
            ->and($hits['Example markup']->matchedSection)->toBeNull()
            ->and($hits['Example long']->cutEnd)->toBeTrue()
            ->and((string) $hits['Example long']->snippet)->toStartWith('lorem ipsum')
            ->and((string) $hits['Example empty body']->snippet)->toBe('')
            ->and(array_map(static fn (SearchHit $hit): string => (string) $hit->snippet, array_values($hits)))->each->not->toContain('<mark');
    });
});

describe('the report of a failed search (PD-22-10, T-22-14)', function (): void {
    it('carries the class and the SQLSTATE of a database failure and no content, and no previous exception', function (): void {
        $canary = 'canary'.'query'.'zzz';
        $driver = new PDOException('detail '.$canary);
        $driver->errorInfo = ['22021', 7, 'detail '.$canary];

        $report = KnowledgeSearchFailed::from(new QueryException('pgsql', 'select ?', [$canary], $driver));

        expect($report->getMessage())->toBe('The knowledge search failed: Illuminate\\Database\\QueryException (SQLSTATE 22021)')
            ->and($report->getPrevious())->toBeNull()
            ->and($report->getMessage())->not->toContain($canary);
    });

    it('names an unknown SQLSTATE for any other failure and never trusts a state that is not five characters', function (): void {
        $driver = new PDOException('x');
        $driver->errorInfo = ['not a state '.'canaryquery', 1, 'x'];

        expect(KnowledgeSearchFailed::from(new RuntimeException('canaryquery'))->getMessage())->toBe('The knowledge search failed: RuntimeException (SQLSTATE unknown)')
            ->and(KnowledgeSearchFailed::from($driver)->getMessage())->toBe('The knowledge search failed: PDOException (SQLSTATE unknown)');
    });
});

describe('the rows of an incident (D-01)', function (): void {
    it('returns the hub, and never a row, for a word that only one of its rows holds', function (string $word): void {
        $corpus = KnowledgeSearchCorpus::hubWithRows();
        KnowledgeSearchCorpus::czech();

        $hits = knowledgeSearchQueryHits($word);
        $items = $hits->items();

        expect($hits->total())->toBe(1)
            ->and($items[0]->article->getKey())->toBe($corpus['hub']->getKey())
            ->and($items[0]->article->kind)->toBe(ArticleKind::Incident);
    })->with([
        'a cause' => ['quokkacause'],
        'a timeline entry' => ['quokkatimeline'],
        'an action taken' => ['quokkaaction'],
        'the title of a follow-up' => ['quokkafollowup'],
        'the details of a follow-up' => ['quokkadetails'],
        'a prefix of a cause word' => ['quokkacau'],
        'a cause word in capitals' => ['QUOKKACAUSE'],
    ]);

    it('stops finding the hub for a row that was deleted', function (): void {
        $corpus = KnowledgeSearchCorpus::hubWithRows();

        expect(knowledgeSearchQueryTitles('quokkaaction'))->toBe([$corpus['hub']->title]);

        $corpus['action']->delete();

        expect(knowledgeSearchQueryTitles('quokkaaction'))->toBe([]);
    });
});

describe('fragments of paths, config files and commands (D-06)', function (): void {
    it('finds the article whose text holds the typed fragment', function (string $typed, string $key): void {
        $corpus = KnowledgeSearchCorpus::technical();

        expect(knowledgeSearchQueryTitles($typed))->toBe([$corpus[$key]->title]);
    })->with([
        'a path segment' => ['/Users/example/', 'env'],
        'a file of the path' => ['.env.example', 'env'],
        'a directory inside a config path' => ['nginx', 'nginx'],
        'a flag with its dashes' => ['--max-count', 'grep'],
        'a flag without its dashes' => ['max-count', 'grep'],
        'a flag with its value' => ['--max-count=5', 'grep'],
    ]);

    it('searches word prefixes only for a word under 3 characters, so ng finds the plain word but not the path', function (): void {
        $corpus = KnowledgeSearchCorpus::technical();
        $plain = KnowledgeFixtures::article(['title' => 'Example plain note', 'body_md' => 'We restarted nginx yesterday.']);

        expect(knowledgeSearchQueryTitles('ng'))->toBe([$plain->title])
            ->and(knowledgeSearchQueryTitles('nginx'))->toEqualCanonicalizing([$plain->title, $corpus['nginx']->title]);
    });

    it('keeps a typed % or _ a plain character, never a wildcard', function (): void {
        $literal = KnowledgeFixtures::article(['title' => 'Example ratio', 'body_md' => 'The ratio 5%0 is written literally.']);
        KnowledgeFixtures::article(['title' => 'Example count', 'body_md' => 'We counted 500 and 5000 items.']);
        $underscore = KnowledgeFixtures::article(['title' => 'Example name', 'body_md' => 'The value a_b is written literally.']);
        KnowledgeFixtures::article(['title' => 'Example other name', 'body_md' => 'The value axb is not the same.']);
        $percent = KnowledgeFixtures::article(['title' => 'Example disk', 'body_md' => 'The disk reached 100% yesterday.']);

        expect(knowledgeSearchQueryTitles('5%0'))->toBe([$literal->title])
            ->and(knowledgeSearchQueryTitles('a_b'))->toBe([$underscore->title])
            ->and(knowledgeSearchQueryTitles('100%'))->toBe([$percent->title]);
    });

    it('lists a title that holds the fragment above a body that holds it, though the body is newer', function (): void {
        $title = KnowledgeFixtures::article([
            'title' => 'Example /etc/nginx/nginx.conf notes',
            'body_md' => 'Short unrelated body text.',
            'edited_at' => now()->subDays(2),
        ]);
        $body = KnowledgeFixtures::article([
            'title' => 'Example long notes',
            'body_md' => 'Include /etc/nginx/nginx.conf in the server block.',
            'edited_at' => now(),
        ]);

        expect(knowledgeSearchQueryTitles('nginx'))->toBe([$title->title, $body->title]);
    });

    it('does not widen the scope: archived knowledge holding the fragment is still not found', function (): void {
        $corpus = KnowledgeSearchCorpus::technical();
        KnowledgeFixtures::archived(['title' => 'Example archived config', 'body_md' => 'include /etc/nginx/archived.conf;', 'kind' => ArticleKind::General]);

        expect(knowledgeSearchQueryTitles('nginx'))->toBe([$corpus['nginx']->title]);
    });
});

describe('the incident number (D-03, D-08, PD-22-4)', function (): void {
    it('lists the incident above the text hit for INC-0042', function (): void {
        $corpus = knowledgeSearchQueryNumberCorpus();

        expect(knowledgeSearchQueryTitles('INC-0042'))->toBe([$corpus['hub']->title, $corpus['mention']->title]);
    });

    it('puts the incident first for INC0042, inc42 and Inc-42 as well, though its text does not hold the number', function (string $typed): void {
        $corpus = knowledgeSearchQueryNumberCorpus();

        expect(knowledgeSearchQueryTitles($typed)[0] ?? null)->toBe($corpus['hub']->title);
    })->with(['INC0042', 'inc42', 'Inc-42']);

    it('treats the bare number as an incident only when the kind filter is exactly Incident', function (): void {
        $hub = KnowledgeFixtures::incident([
            'title' => 'Example storage outage',
            'body_md' => 'Nothing relevant here.',
            'incident_number' => 42,
            'edited_at' => now()->subDays(3),
        ]);
        $revision = KnowledgeFixtures::article(['title' => 'Example revision note', 'body_md' => 'Revision 42 was released.']);

        expect(knowledgeSearchQueryTitles('42', [ArticleKind::Incident]))->toBe([$hub->title, $revision->title])
            ->and(knowledgeSearchQueryTitles('42'))->toBe([$revision->title])
            ->and(knowledgeSearchQueryTitles('42', [ArticleKind::Incident, ArticleKind::General]))->toBe([$revision->title]);
    });

    it('finds no incident for a number that no incident has', function (): void {
        knowledgeSearchQueryNumberCorpus();

        expect(knowledgeSearchQueryTitles('INC-0043'))->toBe([]);
    });
});
