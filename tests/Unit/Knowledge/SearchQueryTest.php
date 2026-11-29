<?php

declare(strict_types=1);

use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Queries\SearchQuery;

/*
 * SearchQuery turns the text typed into the knowledge search into words, safe tsquery texts and an incident number
 * (SRCH-02; D-05, D-07, PD-22-4). It is a pure class, so the unit tests run without the application. Every text is
 * fictional. Helpers carry the prefix `searchQuery`, because Pest loads every test file into one namespace.
 */

/**
 * The same word in its decomposed form: letters followed by combining marks.
 */
function searchQueryDecomposed(string $text): string
{
    return (string) Normalizer::normalize($text, Normalizer::FORM_D);
}

/**
 * Every tsquery text the query can build, for every word and for the whole query.
 *
 * @return list<string>
 */
function searchQueryAllFts(SearchQuery $query): array
{
    $texts = [];

    foreach ($query->words as $word) {
        foreach ([$query->wordFts($word), $query->wordTitleFts($word)] as $text) {
            if ($text !== null) {
                $texts[] = $text;
            }
        }
    }

    if ($query->rankFts() !== null) {
        $texts[] = (string) $query->rankFts();
    }

    return $texts;
}

describe('normalisation and caps', function (): void {
    it('gives the same words for a composed and for a decomposed spelling of the same text', function (): void {
        $composed = SearchQuery::parse('zlutoucky Žluťoučký');
        $decomposed = SearchQuery::parse(searchQueryDecomposed('zlutoucky Žluťoučký'));

        expect($decomposed->text)->toBe($composed->text)
            ->and($decomposed->words)->toBe($composed->words)
            ->and($decomposed->wordFts($decomposed->words[1]))->toBe($composed->wordFts($composed->words[1]));
    });

    it('keeps at most 200 code points of a long text', function (): void {
        $query = SearchQuery::parse(str_repeat('ž', 250));

        expect(mb_strlen($query->text))->toBe(200)
            ->and(SearchQuery::MAX_LENGTH)->toBe(200);
    });

    it('keeps the first 10 of 12 words', function (): void {
        $query = SearchQuery::parse(implode(' ', array_map(static fn (int $n): string => 'word'.$n, range(1, 12))));

        expect($query->words)->toHaveCount(10)
            ->and($query->words[9])->toBe('word10');
    });

    it('cuts a word of 80 characters to 64', function (): void {
        $query = SearchQuery::parse(str_repeat('a', 80));

        expect($query->words)->toBe([str_repeat('a', 64)]);
    });

    it('turns tabs and line breaks into single spaces and removes control characters', function (): void {
        $query = SearchQuery::parse("  one\ttwo\n\nthree\x00\x07 \u{00A0} four  ");

        expect($query->words)->toBe(['one', 'two', 'three', 'four'])
            ->and($query->text)->toBe('one two three four');
    });

    it('treats anything but a string as the empty query', function (mixed $raw): void {
        $query = SearchQuery::parse($raw);

        expect($query->isEmpty())->toBeTrue()
            ->and($query->isUnusable())->toBeFalse()
            ->and($query->text)->toBe('');
    })->with([
        'null' => [null],
        'an array' => [['x']],
        'an integer' => [42],
        'blank text' => ['   '],
        'an empty string' => [''],
        'invalid UTF-8' => ["\xC3\x28"],
    ]);
});

describe('tokens and the tsquery text', function (): void {
    it('splits a word into runs of letters, digits and marks', function (): void {
        expect(SearchQuery::tokens('--max-count=5'))->toBe(['max', 'count', '5'])
            ->and(SearchQuery::tokens('/etc/nginx/nginx.conf'))->toBe(['etc', 'nginx', 'nginx', 'conf'])
            ->and(SearchQuery::tokens('!!'))->toBe([]);
    });

    it('builds word prefixes joined by AND, and the title form with the weight A', function (): void {
        $query = SearchQuery::parse('max-count konfig');

        expect($query->wordFts('max-count'))->toBe('max:* & count:*')
            ->and($query->wordTitleFts('konfig'))->toBe('konfig:*A')
            ->and($query->rankFts())->toBe('max:* & count:* & konfig:*')
            ->and($query->wordFts('---'))->toBeNull();
    });

    it('lets no quote, backslash, operator or parenthesis of the input reach a tsquery text', function (string $dangerous): void {
        $query = SearchQuery::parse("ab{$dangerous}cd {$dangerous}konfig{$dangerous} x{$dangerous}y");

        foreach (searchQueryAllFts($query) as $text) {
            foreach (explode(' & ', $text) as $part) {
                expect($part)->toMatch('/^[\p{L}\p{N}\p{M}]+:\*A?$/u');
            }
        }

        expect(searchQueryAllFts($query))->not->toBe([]);
    })->with([
        'single quote' => ["'"],
        'double quote' => ['"'],
        'backslash' => ['\\'],
        'not' => ['!'],
        'and' => ['&'],
        'or' => ['|'],
        'colon' => [':'],
        'open parenthesis' => ['('],
        'close parenthesis' => [')'],
        'phrase operator' => ['<->'],
        'prefix star' => ['*'],
        'all of them' => ['\'"\\!&|:()<->*'],
    ]);
});

describe('the incident number', function (): void {
    it('reads INC-0042, inc42 and INC0042 as number 42', function (string $text): void {
        expect(SearchQuery::parse($text)->incidentNumber)->toBe(42);
    })->with(['INC-0042', 'inc42', 'INC0042', 'Inc-42']);

    it('reads a bare number only when the kind filter is exactly the incident kind', function (): void {
        expect(SearchQuery::parse('42')->incidentNumber)->toBeNull()
            ->and(SearchQuery::parse('42', [ArticleKind::Incident])->incidentNumber)->toBe(42)
            ->and(SearchQuery::parse('42', [ArticleKind::Incident, ArticleKind::General])->incidentNumber)->toBeNull()
            ->and(SearchQuery::parse('42', [ArticleKind::General])->incidentNumber)->toBeNull();
    });

    it('gives no number for zero or for more than 9 digits', function (): void {
        expect(SearchQuery::parse('INC-0')->incidentNumber)->toBeNull()
            ->and(SearchQuery::parse('1234567890')->incidentNumber)->toBeNull()
            ->and(SearchQuery::parse('INC-1234567890')->incidentNumber)->toBeNull();
    });
});

describe('short and unusable queries', function (): void {
    it('calls a query short when every word has fewer than 3 code points', function (): void {
        expect(SearchQuery::parse('ab')->isShort())->toBeTrue()
            ->and(SearchQuery::parse('ab cd')->isShort())->toBeTrue()
            ->and(SearchQuery::parse('ab cde')->isShort())->toBeFalse()
            ->and(SearchQuery::parse('')->isShort())->toBeFalse();
    });

    it('calls a query of punctuation only unusable, and a text of three signs usable', function (): void {
        expect(SearchQuery::parse('!!')->isUnusable())->toBeTrue()
            ->and(SearchQuery::parse('- !')->isUnusable())->toBeTrue()
            ->and(SearchQuery::parse('---')->isUnusable())->toBeFalse()
            ->and(SearchQuery::parse('---')->words)->toBe(['---'])
            ->and(SearchQuery::parse('---')->usesTrigram('---'))->toBeTrue()
            ->and(SearchQuery::parse('ab')->usesTrigram('ab'))->toBeFalse();
    });

    it('makes a unusable query empty so the search never runs it', function (): void {
        expect(SearchQuery::parse('!!')->isEmpty())->toBeTrue()
            ->and(SearchQuery::parse('!!')->hadInput)->toBeTrue()
            ->and(SearchQuery::parse('   ')->hadInput)->toBeFalse();
    });
});
