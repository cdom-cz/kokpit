<?php

declare(strict_types=1);

use Tests\Support\ClickHandlerHtml;

/*
 * Self-check of the test support class that reads a button's click expression as an HTML parser does. Every fixture
 * is inline and fictional; no application and no database are involved. The first fixture is the exact shape that
 * Filament printed for the Kopírovat buttons (a double quote written as a backslash and a quote), which HTML does not
 * treat as an escape.
 */

/** A button whose click expression holds a double quote the way Filament printed it, one of the "broken" shapes. */
function clickHandlerHtmlBroken(): string
{
    return '<button type="button" x-on:click="a(b).then(() => c(\"d\").e())">Copy</button>';
}

it('reports a click expression that ends after the first double quote', function (): void {
    $button = ClickHandlerHtml::button(clickHandlerHtmlBroken(), ['a(b)']);

    expect($button)->not->toBeNull()
        ->and($button['value'])->toBe('a(b).then(() => c(\\')
        ->and($button['value'])->toEndWith('\\');

    $problems = ClickHandlerHtml::problems($button);

    expect($problems)->not->toBeEmpty()
        ->and(implode(' ', $problems))->toContain('not balanced')
        ->and(implode(' ', $problems))->toContain('ends with a backslash');
});

it('reports a stray attribute made of the rest of the expression', function (): void {
    $button = ClickHandlerHtml::button(clickHandlerHtmlBroken(), ['a(b)']);

    expect($button)->not->toBeNull()
        ->and($button['attributes'])->toContain('type')
        ->and($button['attributes'])->toContain('x-on:click');

    $stray = array_values(array_filter(
        $button['attributes'],
        static fn (string $name): bool => preg_match('/["\'\\\\()]/', $name) === 1,
    ));

    expect($stray)->not->toBeEmpty()
        ->and(implode(' ', ClickHandlerHtml::problems($button)))->toContain('stray attribute');
});

it('accepts a whole click expression with a quoted literal inside', function (): void {
    $html = '<button type="button" x-on:click="kokpitCopyText($el, JSON.parse(\'{&quot;a&quot;:&quot;)(&quot;}\'))">Copy</button>';
    $button = ClickHandlerHtml::button($html, ['kokpitCopyText']);

    expect($button)->not->toBeNull()
        ->and($button['value'])->toBe('kokpitCopyText($el, JSON.parse(\'{"a":")("}\'))')
        ->and($button['attributes'])->toBe(['type', 'x-on:click'])
        ->and(ClickHandlerHtml::problems($button))->toBe([]);
});

it('finds no button when no click expression contains a needle', function (): void {
    $html = clickHandlerHtmlBroken().'<button type="button" x-on:click="other()">Other</button><button type="button">Plain</button>';

    expect(ClickHandlerHtml::button($html, ['kokpitCopyText', 'writeText']))->toBeNull()
        ->and(ClickHandlerHtml::button('', ['x']))->toBeNull();
});
