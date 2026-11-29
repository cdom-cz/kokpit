<?php

declare(strict_types=1);

use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Queries\KnowledgeSearch;
use App\Domain\Knowledge\Queries\SearchHit;
use App\Domain\Knowledge\Queries\SearchQuery;
use Filament\Facades\Filament;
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
 * @param  list<ArticleKind>  $kinds
 * @return LengthAwarePaginator<int, SearchHit>
 */
function knowledgeSearchQueryHits(string $text, array $kinds = [], int $page = 1): LengthAwarePaginator
{
    return KnowledgeSearch::forViewer()->search(SearchQuery::parse($text, $kinds), $page);
}

/**
 * The titles of the hits of a typed text, in the order of the page.
 *
 * @param  list<ArticleKind>  $kinds
 * @return list<string>
 */
function knowledgeSearchQueryTitles(string $text, array $kinds = [], int $page = 1): array
{
    return array_values(array_map(
        static fn ($hit): string => $hit->article->title,
        knowledgeSearchQueryHits($text, $kinds, $page)->items(),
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
