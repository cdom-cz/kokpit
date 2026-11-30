<?php

declare(strict_types=1);

namespace Tests\Support;

use Dom\HTMLDocument;

/**
 * Reads the click expression of a button the way a browser does. A test that only searches rendered HTML for
 * substrings cannot see an attribute that a double quote ends early (the Kopírovat defect of Phase 18, gaps G-18-2):
 * the substring is there, but the HTML5 parser cuts the attribute value short and turns the rest into stray
 * attributes. This class parses the HTML with the standards-compliant parser and reports what the browser would get.
 */
final class ClickHandlerHtml
{
    /**
     * The first button of the HTML whose parsed `x-on:click` value contains any of the needles.
     *
     * @param  list<string>  $needles
     * @return array{value: string, attributes: list<string>}|null the attribute value as parsed and the names of every
     *                                                             attribute of the button, or null when no button matches
     */
    public static function button(string $html, array $needles): ?array
    {
        $dom = HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR);

        foreach ($dom->querySelectorAll('button') as $button) {
            $value = $button->getAttribute('x-on:click');

            if ($value === null) {
                continue;
            }

            foreach ($needles as $needle) {
                if (! str_contains($value, $needle)) {
                    continue;
                }

                $names = [];

                foreach ($button->attributes as $attribute) {
                    $names[] = $attribute->name;
                }

                return ['value' => $value, 'attributes' => $names];
            }
        }

        return null;
    }

    /**
     * What is wrong with a button returned by {@see self::button()}: each problem is a short sentence, an empty list
     * means the expression reached the browser whole.
     *
     * @param  array{value: string, attributes: list<string>}  $button
     * @return list<string>
     */
    public static function problems(array $button): array
    {
        $problems = [];
        $value = $button['value'];

        if (! self::balanced($value)) {
            $problems[] = 'The parentheses outside single-quoted literals are not balanced.';
        }

        if (str_ends_with($value, '\\')) {
            $problems[] = 'The click expression ends with a backslash.';
        }

        foreach ($button['attributes'] as $name) {
            if (preg_match('/["\'\\\\()]/', $name) === 1) {
                $problems[] = 'The attribute name "'.$name.'" contains a quote, a backslash or a parenthesis (a stray attribute).';
            }
        }

        return $problems;
    }

    /**
     * Whether the parentheses outside single-quoted string literals pair up. A literal ends at an unescaped
     * single quote; a backslash inside a literal escapes the next character.
     */
    private static function balanced(string $expression): bool
    {
        $depth = 0;
        $inLiteral = false;
        $length = strlen($expression);

        for ($i = 0; $i < $length; $i++) {
            $char = $expression[$i];

            if ($inLiteral) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === "'") {
                    $inLiteral = false;
                }

                continue;
            }

            if ($char === "'") {
                $inLiteral = true;
            } elseif ($char === '(') {
                $depth++;
            } elseif ($char === ')') {
                $depth--;

                if ($depth < 0) {
                    return false;
                }
            }
        }

        return $depth === 0 && ! $inLiteral;
    }
}
