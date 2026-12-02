<?php

declare(strict_types=1);

namespace App\Mcp\Support;

/**
 * The plain text of an MCP argument as the HTML the task Actions expect (Phase 24, PD-24-12, R-24-07-1).
 *
 * The AI client sends plain text, never markup. Every character is escaped first, so markup arrives as visible text and
 * never as an element; paragraphs (split on one or more empty lines) become `<p>` and single line breaks become `<br>`.
 * The Actions still run the rich-text cleaner over the result, so this converter is the first of two layers, not the
 * only one. It renders no Markdown: a Markdown renderer lives only under app/Domain/Knowledge/Support.
 */
final class PlainTextToHtml
{
    /**
     * The HTML of the text; an empty or whitespace-only text gives an empty string.
     */
    public static function convert(string $text): string
    {
        $normalised = trim(str_replace(["\r\n", "\r"], "\n", $text));

        if ($normalised === '') {
            return '';
        }

        $paragraphs = preg_split('/\n[ \t]*\n\s*/', $normalised);
        $paragraphs = $paragraphs === false ? [$normalised] : $paragraphs;

        $html = '';

        foreach ($paragraphs as $paragraph) {
            $escaped = htmlspecialchars(trim($paragraph), ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8');

            $html .= '<p>'.str_replace("\n", '<br>', $escaped).'</p>';
        }

        return $html;
    }
}
