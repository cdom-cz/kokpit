<?php

declare(strict_types=1);

namespace App\Mcp\Support;

/**
 * The stored task HTML as plain text for the AI client (Phase 24, R-24-15-4), the inverse of {@see PlainTextToHtml}.
 *
 * What the read keeps (WR-03):
 * - A link reads as `label (url)`. Only the label is written when it already is the url, or is the address of a mailto
 *   link, or the link has no href; only the url is written when the label is empty.
 * - Items of an ordered list are numbered `1. `, `2. `, ... from its start attribute; other list items begin with `- `.
 *   The open lists are held on a stack: a nested list is indented two spaces per level and keeps its own numbering.
 *
 * Links, line breaks, lists and block ends are rewritten first, then every tag is stripped, and only after that the
 * entities are decoded, so escaped markup stays visible text and never becomes an element. A link target is decoded once
 * and escaped again before the stripping, so it can neither form nor swallow a tag. It renders no Markdown and is pure
 * PHP. The result is plain text that no caller prints as HTML.
 *
 * {@see PlainTextToHtml} writes a link and a numbered line back as plain text (no link element, the numbered lines as one
 * paragraph with `<br>`), so a second read gives the same text. For any plain text, converting
 * {@see PlainTextToHtml::convert()} of it back gives the text with its paragraphs separated by exactly one blank line
 * and each paragraph trimmed. One known limit follows from that trimming: indentation at the start of a paragraph is not
 * kept, which only happens when a list item holds a block before a nested list.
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
        $text = self::links($text);
        $text = (string) preg_replace('#<br\s*/?>#i', "\n", $text);
        $text = self::lists($text);
        $text = (string) preg_replace('#</(?:p|div|h[1-6]|blockquote|pre|table|tr)\s*>#i', "\n\n", $text);

        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $text = (string) preg_replace('/[ \t]+$/m', '', $text);
        $text = (string) preg_replace('/\n{3,}/', "\n\n", $text);

        return trim($text);
    }

    /**
     * Replaces every link with its label and, where the label does not already say it, its target in parentheses. The
     * label stays HTML for the later steps; the target is inserted escaped. A PCRE failure keeps the previous text.
     */
    private static function links(string $text): string
    {
        return preg_replace_callback('#<a\b([^>]*)>(.*?)</a\s*>#is', static function (array $link): string {
            [, $attributes, $inner] = $link;

            if (preg_match('#(?:^|\s)href\s*=\s*(?:"([^"]*)"|\'([^\']*)\')#i', $attributes, $href) !== 1) {
                return $inner;
            }

            $url = trim(html_entity_decode($href[2] ?? $href[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            if ($url === '') {
                return $inner;
            }

            $label = trim(html_entity_decode(strip_tags($inner), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $target = htmlspecialchars($url, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8');

            if ($label === '') {
                return $target;
            }

            if ($label === $url || (stripos($url, 'mailto:') === 0 && $label === substr($url, strlen('mailto:')))) {
                return $inner;
            }

            return $inner.' ('.$target.')';
        }, $text) ?? $text;
    }

    /**
     * Turns list items into marked lines, using a stack of the open lists for the numbering and the indentation. Only the
     * end of the outermost list ends a paragraph. A PCRE failure keeps the previous text.
     */
    private static function lists(string $text): string
    {
        /** @var list<array{ordered: bool, next: int}> $open */
        $open = [];

        return preg_replace_callback('#<(/?)(ul|ol|li)\b([^>]*)>#i', static function (array $tag) use (&$open): string {
            [, $slash, $name, $attributes] = $tag;
            $closing = $slash === '/';
            $name = strtolower($name);

            if ($name === 'li') {
                if ($closing) {
                    return '';
                }

                $indent = str_repeat('  ', max(count($open) - 1, 0));
                $list = array_pop($open);
                $marker = '- ';

                if ($list !== null) {
                    if ($list['ordered']) {
                        $marker = $list['next'].'. ';
                        $list['next']++;
                    }

                    $open[] = $list;
                }

                return "\n".$indent.$marker;
            }

            if ($closing) {
                array_pop($open);

                return $open === [] ? "\n\n" : '';
            }

            $ordered = $name === 'ol';
            $start = $ordered && preg_match('#(?:^|\s)start\s*=\s*["\']?(-?\d{1,9})#i', $attributes, $found) === 1
                ? (int) $found[1]
                : 1;

            $open[] = ['ordered' => $ordered, 'next' => $start];

            return '';
        }, $text) ?? $text;
    }
}
