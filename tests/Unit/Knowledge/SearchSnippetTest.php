<?php

declare(strict_types=1);

use App\Domain\Knowledge\Support\SearchSnippet;
use Tests\Support\KnowledgeHostileCorpus;

/*
 * SearchSnippet turns a headline of the database into the highlighted HTML of a result (SRCH-03; D-10, T-22-10,
 * T-22-11). It is a pure class, so these tests run without the application. Every text is fictional; hostile strings
 * are assembled from fragments at runtime, like the KnowledgeHostileCorpus they also use. Helpers carry the prefix
 * `searchSnippet`, because Pest loads every test file into one namespace.
 */

/**
 * The HTML of a headline built from plain parts: a string is plain text, an array holds one highlighted run.
 *
 * @param  list<string|list<string>>  $parts
 */
function searchSnippetHeadline(array $parts): string
{
    $headline = '';

    foreach ($parts as $part) {
        $headline .= is_array($part)
            ? SearchSnippet::START.implode('', $part).SearchSnippet::STOP
            : $part;
    }

    return $headline;
}

function searchSnippetHtml(string $headline): string
{
    return SearchSnippet::fromHeadline($headline)->toHtml();
}

/**
 * The opening and closing mark tags of an HTML string, in order: `open`, `close`.
 *
 * @return list<string>
 */
function searchSnippetTags(string $html): array
{
    preg_match_all('/<\/?[a-z][^>]*>/i', $html, $matches);

    return $matches[0];
}

describe('fromHeadline', function (): void {
    it('escapes every segment and wraps only the marked one', function (): void {
        $lt = SearchSnippet::LT;
        $gt = SearchSnippet::GT;
        $headline = 'a '.SearchSnippet::START.'b'.$lt.'c'.$gt.SearchSnippet::STOP.' d';

        expect(searchSnippetHtml($headline))->toBe('a <mark>b&lt;c&gt;</mark> d');
    });

    it('restores the angle brackets of an unmarked segment as escaped characters', function (): void {
        $headline = 'x '.SearchSnippet::LT.'tag attr="1"'.SearchSnippet::GT.' y';

        expect(searchSnippetHtml($headline))->toBe('x &lt;tag attr=&quot;1&quot;&gt; y');
    });

    it('escapes angle brackets, quotes and ampersands that are already in a segment', function (): void {
        $html = searchSnippetHtml('1 < 2 & "q" \'s\' > 0');

        expect($html)->toBe('1 &lt; 2 &amp; &quot;q&quot; &#039;s&#039; &gt; 0');
    });

    it('never produces an open tag for a stop without a start', function (): void {
        $html = searchSnippetHtml('a'.SearchSnippet::STOP.'b'.SearchSnippet::STOP.'c');

        expect($html)->toBe('abc');
    });

    it('keeps one run for a second start inside a marked run', function (): void {
        $headline = SearchSnippet::START.'a'.SearchSnippet::START.'b'.SearchSnippet::STOP.'c';

        expect(searchSnippetHtml($headline))->toBe('<mark>ab</mark>c');
    });

    it('ends a run that is still open at the end of the string', function (): void {
        $html = searchSnippetHtml('a '.SearchSnippet::START.'b c');

        expect($html)->toBe('a <mark>b c</mark>')
            ->and(searchSnippetTags($html))->toBe(['<mark>', '</mark>']);
    });

    it('drops an empty run and a run that holds only control characters', function (): void {
        $html = searchSnippetHtml('a'.SearchSnippet::START.SearchSnippet::STOP.'b'.SearchSnippet::START."\x01".SearchSnippet::STOP.'c');

        expect($html)->toBe('abc');
    });

    it('removes control characters other than tab and line feed, and DEL', function (): void {
        $html = searchSnippetHtml("a\x00b\x01c\x07d\x0Be\x0Cf\x0Dg\x1Fh\x7Fi\tj\nk");

        expect($html)->toBe("abcdefghi\tj\nk");
    });

    it('returns text the view can print without any element but mark, for every hostile body', function (string $body): void {
        // The database neutralises the angle brackets before it computes the headline.
        $neutral = strtr($body, ['<' => SearchSnippet::LT, '>' => SearchSnippet::GT]);
        $html = searchSnippetHtml('word '.SearchSnippet::START.'hit'.SearchSnippet::STOP.' '.$neutral);

        foreach (searchSnippetTags($html) as $tag) {
            expect($tag)->toBeIn(['<mark>', '</mark>']);
        }

        expect(str_contains($body, '<') ? str_contains($html, '&lt;') : true)->toBeTrue();
    })->with(KnowledgeHostileCorpus::cases());
});

describe('hasMark and plain', function (): void {
    it('tells a headline with a highlight from one without', function (): void {
        expect(SearchSnippet::hasMark('a '.SearchSnippet::START.'b'.SearchSnippet::STOP))->toBeTrue()
            ->and(SearchSnippet::hasMark('a b'))->toBeFalse()
            ->and(SearchSnippet::hasMark('a '.SearchSnippet::START.SearchSnippet::STOP.' b'))->toBeFalse()
            ->and(SearchSnippet::hasMark('a'.SearchSnippet::STOP.'b'))->toBeFalse();
    });

    it('gives the plain text of a headline with the markers removed and the angle brackets restored', function (): void {
        $headline = 'a '.SearchSnippet::START.'b'.SearchSnippet::LT.'c'.SearchSnippet::GT.SearchSnippet::STOP;

        expect(SearchSnippet::plain($headline))->toBe('a b<c>');
    });
});

describe('leading', function (): void {
    it('shows a short text whole, without an ellipsis', function (): void {
        $leading = SearchSnippet::leading("  Short example text.\n");

        expect($leading['snippet']->toHtml())->toBe('Short example text.')
            ->and($leading['cutEnd'])->toBeFalse();
    });

    it('cuts a long text at a space within the window and reports the cut', function (): void {
        $text = KnowledgeHostileCorpus::longParagraph(1000);
        $leading = SearchSnippet::leading($text);
        $plain = html_entity_decode($leading['snippet']->toHtml());

        expect($leading['cutEnd'])->toBeTrue()
            ->and(mb_strlen($plain))->toBeLessThanOrEqual(SearchSnippet::WINDOW)
            ->and(mb_strlen($plain))->toBeGreaterThan(SearchSnippet::WINDOW / 2)
            ->and(str_starts_with($text, $plain))->toBeTrue()
            ->and($text[mb_strlen($plain)])->toBe(' ');
    });

    it('escapes the markup of the text and never writes a mark, even for a stored marker character', function (): void {
        $lt = '<';
        $text = SearchSnippet::START.'forged'.SearchSnippet::STOP.' '.$lt.'b>bold'.$lt.'/b> and '.$lt.'i>x';
        $html = SearchSnippet::leading($text)['snippet']->toHtml();

        expect($html)->toBe('forged &lt;b&gt;bold&lt;/b&gt; and &lt;i&gt;x')
            ->and(searchSnippetTags($html))->toBe([]);
    });

    it('does not cut a text of exactly the window length', function (): void {
        $leading = SearchSnippet::leading(str_repeat('a', SearchSnippet::WINDOW));

        expect($leading['cutEnd'])->toBeFalse();
    });
});

/**
 * The highlighted runs of a snippet, in order.
 *
 * @return list<string>
 */
function searchSnippetMarks(string $html): array
{
    preg_match_all('/<mark>(.*?)<\/mark>/su', $html, $matches);

    return $matches[1];
}

describe('fromFragment', function (): void {
    it('marks both nginx occurrences inside a path, cuts about 200 characters around it and reports both cuts', function (): void {
        $text = KnowledgeHostileCorpus::longParagraph(450).' include /etc/nginx/nginx.conf; '.KnowledgeHostileCorpus::longParagraph(450);
        $fragment = SearchSnippet::fromFragment($text, ['nginx']);

        expect($fragment)->not->toBeNull();

        $html = $fragment['snippet']->toHtml();
        $plain = html_entity_decode(strip_tags($html));

        expect($html)->toContain('/etc/<mark>nginx</mark>/<mark>nginx</mark>.conf')
            ->and(searchSnippetMarks($html))->toBe(['nginx', 'nginx'])
            ->and(mb_strlen($plain))->toBeLessThanOrEqual(SearchSnippet::WINDOW + 5)
            ->and(mb_strlen($plain))->toBeGreaterThan(80)
            ->and($fragment['cutStart'])->toBeTrue()
            ->and($fragment['cutEnd'])->toBeTrue()
            ->and(str_contains($text, $plain))->toBeTrue();
    });

    it('reports no cut at the side where the window reaches the end of the text', function (): void {
        $fragment = SearchSnippet::fromFragment('Start of the file /etc/nginx/nginx.conf and the end', ['nginx']);

        expect($fragment)->not->toBeNull()
            ->and($fragment['snippet']->toHtml())->toBe('Start of the file /etc/<mark>nginx</mark>/<mark>nginx</mark>.conf and the end')
            ->and($fragment['cutStart'])->toBeFalse()
            ->and($fragment['cutEnd'])->toBeFalse();
    });

    it('marks exactly the matched original characters after typographic quotes and ligatures', function (): void {
        $text = 'Úvod „test“ … – © ß æ ﬁ konec';

        expect(SearchSnippet::fromFragment($text, ['test'])['snippet']->toHtml())->toBe('Úvod „<mark>test</mark>“ … – © ß æ ﬁ konec')
            ->and(SearchSnippet::fromFragment($text, ['ss'])['snippet']->toHtml())->toBe('Úvod „test“ … – © <mark>ß</mark> æ ﬁ konec')
            ->and(SearchSnippet::fromFragment($text, ['fi'])['snippet']->toHtml())->toBe('Úvod „test“ … – © ß æ <mark>ﬁ</mark> konec')
            ->and(SearchSnippet::fromFragment($text, ['konec'])['snippet']->toHtml())->toBe('Úvod „test“ … – © ß æ ﬁ <mark>konec</mark>');
    });

    it('finds a word typed without diacritics, in any case, in an accented text', function (): void {
        $fragment = SearchSnippet::fromFragment('Příliš žluťoučký kůň úpěl.', ['ZLUTOUCKY']);

        expect($fragment['snippet']->toHtml())->toBe('Příliš <mark>žluťoučký</mark> kůň úpěl.');
    });

    it('matches a decomposed letter and marks it with its combining mark', function (): void {
        $text = (string) Normalizer::normalize('Příliš žluťoučký kůň', Normalizer::FORM_D);
        $fragment = SearchSnippet::fromFragment($text, ['zlut']);

        expect($fragment)->not->toBeNull();

        $marks = searchSnippetMarks($fragment['snippet']->toHtml());

        expect($marks)->toHaveCount(1)
            ->and(Normalizer::normalize($marks[0], Normalizer::FORM_C))->toBe('žluť');
    });

    it('marks an occurrence of a dotted capital I', function (): void {
        $fragment = SearchSnippet::fromFragment('Welcome to İstanbul today', ['istanbul']);

        expect(searchSnippetMarks($fragment['snippet']->toHtml()))->toHaveCount(1);
    });

    it('returns null when no word occurs and for text or words without anything to find', function (): void {
        expect(SearchSnippet::fromFragment('Nothing to see here', ['nginx']))->toBeNull()
            ->and(SearchSnippet::fromFragment('', ['nginx']))->toBeNull()
            ->and(SearchSnippet::fromFragment('Some text', []))->toBeNull()
            ->and(SearchSnippet::fromFragment('Some text', ['']))->toBeNull();
    });

    it('marks every word that occurs inside the window', function (): void {
        $fragment = SearchSnippet::fromFragment('Run grep --max-count=5 on the log and grep again', ['grep', '--max-count']);

        expect(searchSnippetMarks($fragment['snippet']->toHtml()))->toBe(['grep', '--max-count', 'grep']);
    });

    it('escapes the markup around a match and never lets a stored marker character highlight anything', function (): void {
        $lt = '<';
        $text = SearchSnippet::START.'forged'.SearchSnippet::STOP.' '.$lt.'b>'.$lt.'/b> nginx '.$lt.'i>';
        $html = SearchSnippet::fromFragment($text, ['nginx'])['snippet']->toHtml();

        expect(searchSnippetMarks($html))->toBe(['nginx'])
            ->and($html)->toBe('forged &lt;b&gt;&lt;/b&gt; <mark>nginx</mark> &lt;i&gt;')
            ->and(searchSnippetTags($html))->toBe(['<mark>', '</mark>']);
    });

    it('keeps a long unbroken token whole when there is no space to cut at', function (): void {
        $token = str_repeat('a', 300).'nginx'.str_repeat('b', 300);
        $fragment = SearchSnippet::fromFragment($token, ['nginx']);

        expect($fragment)->not->toBeNull()
            ->and(searchSnippetMarks($fragment['snippet']->toHtml()))->toBe(['nginx']);
    });
});
