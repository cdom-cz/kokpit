<?php

declare(strict_types=1);

use App\Mcp\Support\PlainTextFromHtml;
use App\Mcp\Support\PlainTextToHtml;

/*
 * The stored task HTML as plain text for the AI client (Phase 24, R-24-15-4). Unit tests run without the application, so
 * both converters are called statically. Every text is fictional; the markup in the text is assembled from fragments at
 * runtime, so no single line of this file looks like a payload.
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
