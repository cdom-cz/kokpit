<?php

declare(strict_types=1);

namespace App\Mcp\Support;

/**
 * The stored task HTML as plain text for the AI client (Phase 24, R-24-15-4), the inverse of {@see PlainTextToHtml}.
 *
 * Line breaks, list items and block ends become newlines first, then every tag is stripped, and only after that the
 * entities are decoded, so escaped markup stays visible text and never becomes an element. It renders no Markdown and
 * is pure PHP. The result is plain text that no caller prints as HTML. For any plain text, converting
 * {@see PlainTextToHtml::convert()} of it back gives the text with its paragraphs separated by exactly one blank line
 * and each paragraph trimmed.
 */
final class PlainTextFromHtml
{
    /**
     * The plain text of the HTML; null, an empty string and HTML with no text give an empty string.
     */
    public static function convert(?string $html): string
    {
        if ($html === null || $html === '') {
            return '';
        }

        $text = str_replace(["\r\n", "\r"], "\n", $html);
        $text = (string) preg_replace('#<br\s*/?>#i', "\n", $text);
        $text = (string) preg_replace('#<li(?:\s[^>]*)?>#i', "\n- ", $text);
        $text = (string) preg_replace('#</(?:p|div|h[1-6]|blockquote|pre|ul|ol|table|tr)\s*>#i', "\n\n", $text);

        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $text = (string) preg_replace('/[ \t]+$/m', '', $text);
        $text = (string) preg_replace('/\n{3,}/', "\n\n", $text);

        return trim($text);
    }
}
