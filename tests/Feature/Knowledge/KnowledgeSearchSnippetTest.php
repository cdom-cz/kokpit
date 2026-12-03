<?php

declare(strict_types=1);

use App\Domain\Knowledge\Queries\KnowledgeSearch;
use App\Domain\Knowledge\Queries\SearchFilters;
use App\Domain\Knowledge\Queries\SearchHit;
use App\Domain\Knowledge\Queries\SearchQuery;
use App\Filament\Pages\KnowledgeSearchPage;
use Dom\Element;
use Dom\HTMLDocument;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;
use Tests\Support\KnowledgeHostileCorpus;
use Tests\Support\KnowledgeSearchCorpus;

/*
 * The snippet of a knowledge search result (SRCH-03; D-01, D-10, T-22-10, T-22-11): the match is highlighted with the
 * only element the snippet may hold, the markup of a body shows up as visible text, a forged marker highlights
 * nothing, and the headline query runs for the ids of the visible page only. Every text is fictional; the hostile
 * parts come from KnowledgeHostileCorpus. Helpers carry the prefix `knowledgeSearchSnippet`, because Pest loads every
 * test file into one namespace.
 */

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(Canary::admin());
});

/**
 * The one place of this file that calls the search class (R-22-01-8).
 *
 * @return list<SearchHit>
 */
function knowledgeSearchSnippetHits(string $text, int $page = 1, ?SearchFilters $filters = null): array
{
    return array_values(KnowledgeSearch::forViewer()->search(SearchQuery::parse($text), $filters ?? SearchFilters::none(), $page)->items());
}

/**
 * The rendered search page for a text, parsed as a document.
 */
function knowledgeSearchSnippetDocument(string $text): HTMLDocument
{
    $html = (string) test()->get(KnowledgeSearchPage::getUrl(['q' => $text]))->assertOk()->getContent();

    return HTMLDocument::createFromString($html, LIBXML_NOERROR);
}

/**
 * The snippet elements of a rendered page.
 *
 * @return list<Element>
 */
function knowledgeSearchSnippetElements(HTMLDocument $document): array
{
    return array_values(iterator_to_array($document->querySelectorAll('.kokpit-search-snippet'), false));
}

describe('a body match', function (): void {
    it('highlights the matched word of the body and nothing else', function (): void {
        $article = KnowledgeFixtures::article([
            'title' => 'Example snippet article',
            'body_md' => 'Žluťoučký kůň úpěl ďábelské ódy.',
        ]);

        $document = knowledgeSearchSnippetDocument('zlutoucky');
        $snippets = knowledgeSearchSnippetElements($document);

        expect($snippets)->toHaveCount(1);

        $marks = $snippets[0]->querySelectorAll('*');

        expect($marks)->toHaveCount(1)
            ->and($marks->item(0)?->tagName)->toBe('MARK')
            ->and($marks->item(0)?->textContent)->toBe('Žluťoučký')
            ->and($snippets[0]->textContent)->toContain('kůň úpěl')
            ->and($snippets[0]->textContent)->toContain('ódy');

        $hit = knowledgeSearchSnippetHits('zlutoucky')[0];

        expect($hit->article->getKey())->toBe($article->getKey())
            ->and($hit->matchedSection)->toBeNull()
            ->and($hit->cutStart)->toBeFalse()
            ->and($hit->cutEnd)->toBeFalse();
    });

    it('keeps the snippet about 200 characters long for a long body', function (): void {
        KnowledgeFixtures::article([
            'title' => 'Example long article',
            'body_md' => 'zetaquux '.KnowledgeHostileCorpus::longParagraph(8000),
        ]);

        $snippets = knowledgeSearchSnippetElements(knowledgeSearchSnippetDocument('zetaquux'));

        expect($snippets)->toHaveCount(1)
            ->and(mb_strlen($snippets[0]->textContent))->toBeLessThanOrEqual(320)
            ->and(mb_strlen($snippets[0]->textContent))->toBeGreaterThan(40);
    });

    it('renders the markup of a body as visible text with the mark as the only element, for every hostile case', function (string $payload): void {
        KnowledgeFixtures::article([
            'title' => 'Example hostile article',
            'body_md' => 'zetaquux '.$payload,
        ]);

        $document = knowledgeSearchSnippetDocument('zetaquux');
        $snippets = knowledgeSearchSnippetElements($document);

        expect($snippets)->toHaveCount(1);

        foreach ($snippets[0]->querySelectorAll('*') as $element) {
            expect($element->tagName)->toBe('MARK');
        }

        expect($snippets[0]->querySelectorAll('mark')->length)->toBeGreaterThan(0);

        if (str_contains($payload, '<')) {
            expect($snippets[0]->textContent)->toContain('<');
        }

        // No element of the payload reached the page: no script of it, no element with a handler attribute.
        foreach ($document->querySelectorAll('script') as $script) {
            expect($script->textContent)->not->toContain('exampleMarker');
        }

        foreach ($document->querySelectorAll('*') as $element) {
            foreach ($element->attributes as $attribute) {
                expect($attribute->value)->not->toContain('exampleMarker');
            }
        }
    })->with(KnowledgeHostileCorpus::cases());

    it('highlights nothing for the four marker characters stored in a body', function (): void {
        $forged = "\x02forged\x03 and \x04angle\x05";

        KnowledgeFixtures::article([
            'title' => 'Example forged article',
            'body_md' => 'zetaquux '.$forged.' tail',
        ]);

        $snippets = knowledgeSearchSnippetElements(knowledgeSearchSnippetDocument('zetaquux'));

        expect($snippets)->toHaveCount(1);

        $marks = $snippets[0]->querySelectorAll('mark');

        expect($marks)->toHaveCount(1)
            ->and($marks->item(0)?->textContent)->toBe('zetaquux')
            ->and($snippets[0]->textContent)->toContain('forged')
            ->and($snippets[0]->textContent)->not->toContain("\x02")
            ->and($snippets[0]->textContent)->not->toContain("\x04");
    });
});

describe('a fragment found only by the substring leg', function (): void {
    it('marks nginx inside the path of a config include', function (): void {
        $corpus = KnowledgeSearchCorpus::technical();

        $document = knowledgeSearchSnippetDocument('nginx');
        $snippets = knowledgeSearchSnippetElements($document);

        expect($snippets)->toHaveCount(1)
            ->and($snippets[0]->textContent)->toContain('/etc/nginx/nginx.conf');

        $marks = $snippets[0]->querySelectorAll('mark');

        expect($marks->length)->toBeGreaterThan(0);

        foreach ($marks as $mark) {
            expect(mb_strtolower($mark->textContent))->toBe('nginx');
        }

        expect(knowledgeSearchSnippetHits('nginx')[0]->article->getKey())->toBe($corpus['nginx']->getKey());
    });

    it('marks the path of an environment file for a query that is a path', function (): void {
        $corpus = KnowledgeSearchCorpus::technical();

        $hits = knowledgeSearchSnippetHits('/Users/example/');
        $snippets = knowledgeSearchSnippetElements(knowledgeSearchSnippetDocument('/Users/example/'));

        expect($hits)->toHaveCount(1)
            ->and($hits[0]->article->getKey())->toBe($corpus['env']->getKey())
            ->and($snippets)->toHaveCount(1)
            ->and($snippets[0]->textContent)->toContain('/Users/example/')
            ->and($snippets[0]->querySelectorAll('mark')->length)->toBeGreaterThan(0);
    });

    it('names the section of a hub whose row holds the path', function (): void {
        $corpus = KnowledgeSearchCorpus::hubWithRows(['cause' => '/etc/nginx/nginx.conf']);

        $hit = knowledgeSearchSnippetHits('nginx')[0];

        expect($hit->article->getKey())->toBe($corpus['hub']->getKey())
            ->and($hit->matchedSection)->toBe('causes')
            ->and($hit->snippet->toHtml())->toContain('<'.'mark>nginx</'.'mark>');
    });

    it('shows the opening words of the body without a highlight for a hit through the title only', function (): void {
        $article = KnowledgeFixtures::article([
            'title' => 'Example nginx guide',
            'body_md' => 'Opening words of the body that never name the searched word.',
        ]);

        $hit = knowledgeSearchSnippetHits('nginx')[0];
        $snippets = knowledgeSearchSnippetElements(knowledgeSearchSnippetDocument('nginx'));

        expect($hit->article->getKey())->toBe($article->getKey())
            ->and($hit->matchedSection)->toBeNull()
            ->and($snippets)->toHaveCount(1)
            ->and($snippets[0]->textContent)->toContain('Opening words')
            ->and($snippets[0]->querySelectorAll('mark')->length)->toBe(0);
    });

    it('shows the opening words of the body for a title hit of a query without a full-text token', function (): void {
        KnowledgeFixtures::article([
            'title' => 'Example --- punctuation guide',
            'body_md' => 'Opening words of the body that hold no rule at all.',
        ]);

        $snippets = knowledgeSearchSnippetElements(knowledgeSearchSnippetDocument('---'));

        expect($snippets)->toHaveCount(1)
            ->and($snippets[0]->textContent)->toContain('Opening words')
            ->and($snippets[0]->querySelectorAll('mark')->length)->toBe(0);
    });

    it('marks a query without a full-text token where the body holds it', function (): void {
        KnowledgeFixtures::article([
            'title' => 'Example rule guide',
            'body_md' => 'Opening words of the body, then a lone --- rule further on.',
        ]);

        $snippets = knowledgeSearchSnippetElements(knowledgeSearchSnippetDocument('---'));

        expect($snippets)->toHaveCount(1)
            ->and($snippets[0]->textContent)->toContain('Opening words')
            ->and($snippets[0]->querySelectorAll('mark')->length)->toBeGreaterThan(0);
    });
});

describe('the headline phase', function (): void {
    it('runs one headline query for the ids of the visible page only', function (): void {
        KnowledgeSearchCorpus::many(45, 'Example omega');

        DB::enableQueryLog();
        $hits = knowledgeSearchSnippetHits('omega');
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        $headlineQueries = array_values(array_filter(
            $log,
            static fn (array $entry): bool => str_contains((string) $entry['query'], 'ts_headline'),
        ));

        expect($hits)->toHaveCount(20)
            ->and($headlineQueries)->toHaveCount(1);

        $ids = array_values(array_filter(
            $headlineQueries[0]['bindings'],
            static fn (mixed $binding): bool => is_string($binding) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $binding) === 1,
        ));

        expect($ids)->toHaveCount(20);
    });

    it('gives a snippet to every hit of the page', function (): void {
        KnowledgeSearchCorpus::many(3, 'Example omega');

        foreach (knowledgeSearchSnippetHits('omega') as $hit) {
            expect($hit->snippet->isNotEmpty())->toBeTrue();
        }
    });
});

describe('the source of the snippet code', function (): void {
    it('writes the mark tag only in SearchSnippet', function (): void {
        $needle = '<'.'mark';
        $found = [];

        foreach ([app_path(), resource_path('views')] as $root) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

            foreach ($files as $file) {
                if ($file->isFile() && str_contains((string) file_get_contents($file->getPathname()), $needle)) {
                    $found[] = str_replace(base_path().'/', '', $file->getPathname());
                }
            }
        }

        expect($found)->toBe(['app/Domain/Knowledge/Support/SearchSnippet.php']);
    });

    it('prints nothing raw on the search page and its row partial', function (): void {
        foreach (['pages/knowledge-search.blade.php', 'knowledge/search-result.blade.php'] as $view) {
            $source = (string) file_get_contents(resource_path('views/filament/'.$view));
            $source = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $source);

            expect($source)->not->toContain('{!!');
        }
    });
});
