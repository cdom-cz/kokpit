<?php

declare(strict_types=1);

use App\Domain\Shared\Text\RichText;
use App\Mcp\Support\PlainTextFromHtml;
use App\Mcp\Support\PlainTextToHtml;

/*
 * The stored task HTML as plain text for the AI client (Phase 24, R-24-15-4). Unit tests run without the application, so
 * both converters are called statically. Every text is fictional; the markup in the text is assembled from fragments at
 * runtime, so no single line of this file looks like a payload. Links keep their target as `label (url)` and ordered lists
 * keep their numbers (WR-03); the link and list inputs are in the shape RichText stores.
 */

it('gives an empty string for null, an empty string and html with no text', function (): void {
    expect(PlainTextFromHtml::convert(null))->toBe('')
        ->and(PlainTextFromHtml::convert(''))->toBe('')
        ->and(PlainTextFromHtml::convert('<p></p>'))->toBe('')
        ->and(PlainTextFromHtml::convert('<p> </p><p><br></p>'))->toBe('');
});

it('turns the output of PlainTextToHtml back into the same text and keeps escaped markup as visible text', function (): void {
    $tag = '<'.'b>';
    $close = '<'.'/b>';
    $text = 'Example '.$tag.'bold'.$close.' word & more'."\n\n".'Second paragraph';

    $html = PlainTextToHtml::convert($text);

    expect($html)->not->toContain($tag)
        ->and(PlainTextFromHtml::convert($html))->toBe($text);
});

it('round-trips a single line break inside a paragraph', function (): void {
    $text = "First line\nSecond line\n\nNext paragraph";

    expect(PlainTextFromHtml::convert(PlainTextToHtml::convert($text)))->toBe($text);
});

it('normalises extra blank lines and paragraph padding of the original text', function (): void {
    $text = "  First  \n\n\n\n  Second  \n\nThird";

    expect(PlainTextFromHtml::convert(PlainTextToHtml::convert($text)))->toBe("First\n\nSecond\n\nThird");
});

it('writes a heading, a list and a paragraph of the panel editor as plain text', function (): void {
    $html = '<h2>Example heading</h2><ul><li>a</li><li>b</li></ul><p>Example <strong>bold</strong> &amp; text</p>';

    expect(PlainTextFromHtml::convert($html))->toBe("Example heading\n\n- a\n- b\n\nExample bold & text");
});

it('decodes entities only after the tags are gone', function (): void {
    $html = '<p>'.'&lt;'.'script&gt;x&lt;'.'/script&gt;</p>';

    expect(PlainTextFromHtml::convert($html))->toBe('<'.'script>x<'.'/script>');
});

it('turns every break form and the line endings into plain newlines', function (): void {
    expect(PlainTextFromHtml::convert("<p>One<br>Two<br/>Three<br />Four</p>\r\n<p>Five</p>"))->toBe("One\nTwo\nThree\nFour\n\nFive");
});

it('removes trailing spaces of every line and collapses runs of blank lines', function (): void {
    expect(PlainTextFromHtml::convert("<p>One   </p><p></p><p></p><p>Two \t</p>"))->toBe("One\n\nTwo");
});

it('writes a link as label (url) with its href decoded once', function (): void {
    $html = '<p>See <a href="https://example.com/docs?a&#61;1&amp;b&#61;2" rel="noopener noreferrer nofollow" target="_blank">the docs</a> now</p>';

    expect(PlainTextFromHtml::convert($html))->toBe('See the docs (https://example.com/docs?a=1&b=2) now');
});

it('writes only the label when it already says the url or the mail address', function (): void {
    $same = '<p><a href="https://example.com/a" target="_blank">https://example.com/a</a></p>';
    $address = '<p>Write to <a href="mailto:jane&#64;example.com">jane&#64;example.com</a></p>';
    $named = '<p>Write to <a href="mailto:jane&#64;example.com">Jane</a></p>';

    expect(PlainTextFromHtml::convert($same))->toBe('https://example.com/a')
        ->and(PlainTextFromHtml::convert($address))->toBe('Write to jane@example.com')
        ->and(PlainTextFromHtml::convert($named))->toBe('Write to Jane (mailto:jane@example.com)');
});

it('writes only the url for an empty label and only the label for a link without href', function (): void {
    $empty = '<p>x <a href="https://example.com/b"></a> y</p>';
    $dropped = '<p>x <a rel="noopener noreferrer nofollow" target="_blank">label</a> y</p>';

    expect(PlainTextFromHtml::convert($empty))->toBe('x https://example.com/b y')
        ->and(PlainTextFromHtml::convert($dropped))->toBe('x label y');
});

it('keeps an encoded tag in a link target and escaped link markup in the text as visible text', function (): void {
    $target = '<p>x <a href="https://example.com/?q&#61;'.'&lt;'.'b&gt;">y</a></p>';
    $text = '<p>'.'&lt;'.'a href="https://example.com"&gt;x&lt;'.'/a&gt;</p>';

    expect(PlainTextFromHtml::convert($target))->toBe('x y (https://example.com/?q='.'<'.'b>)')
        ->and(PlainTextFromHtml::convert($text))->toBe('<'.'a href="https://example.com">x<'.'/a>');
});

it('numbers the items of an ordered list from one or from its start attribute', function (): void {
    $plain = '<ol><li>First</li><li>Second</li></ol><p>End</p>';
    $started = '<ol start="3"><li>Third</li><li>Fourth</li></ol>';

    expect(PlainTextFromHtml::convert($plain))->toBe("1. First\n2. Second\n\nEnd")
        ->and(PlainTextFromHtml::convert($started))->toBe("3. Third\n4. Fourth");
});

it('indents a nested list two spaces per level and keeps its own numbering', function (): void {
    $ordered = '<ul><li>a<ol><li>one</li><li>two</li></ol></li><li>b</li></ul><p>End</p>';
    $bullets = '<ol><li>a<ul><li>x</li></ul></li><li>b</li></ol>';

    expect(PlainTextFromHtml::convert($ordered))->toBe("- a\n  1. one\n  2. two\n- b\n\nEnd")
        ->and(PlainTextFromHtml::convert($bullets))->toBe("1. a\n  - x\n2. b");
});

it('gives the same text when a read link or list is written back and read again', function (): void {
    $inputs = [
        '<p>See <a href="https://example.com/docs?a&#61;1&amp;b&#61;2">the docs</a> now</p>',
        '<p><a href="https://example.com/a">https://example.com/a</a></p>',
        '<p>Write to <a href="mailto:jane&#64;example.com">jane&#64;example.com</a></p>',
        '<p>Write to <a href="mailto:jane&#64;example.com">Jane</a></p>',
        '<p>x <a href="https://example.com/b"></a> y</p>',
        '<p>x <a target="_blank">label</a> y</p>',
        '<p>x <a href="https://example.com/?q&#61;'.'&lt;'.'b&gt;">y</a></p>',
        '<p>'.'&lt;'.'a href="https://example.com"&gt;x&lt;'.'/a&gt;</p>',
        '<ol><li>First</li><li>Second</li></ol><p>End</p>',
        '<ol start="3"><li>Third</li><li>Fourth</li></ol>',
        '<ul><li>a<ol><li>one</li><li>two</li></ol></li><li>b</li></ul><p>End</p>',
        '<ol><li>a<ul><li>x</li></ul></li><li>b</li></ol>',
    ];

    foreach ($inputs as $input) {
        $first = PlainTextFromHtml::convert($input);
        $written = PlainTextToHtml::convert($first);

        expect(PlainTextFromHtml::convert($written))->toBe($first)
            ->and(PlainTextFromHtml::convert(RichText::clean($written)))->toBe($first);
    }
});
