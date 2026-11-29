<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Support;

use Illuminate\Support\HtmlString;
use Transliterator;

/**
 * The one place that turns the text of an article into the highlighted snippet of a search result (SRCH-03; D-10,
 * T-22-10, T-22-11).
 *
 * The rule is: escape every segment first, then wrap the marked ones. The database marks a match with control
 * characters instead of tags (`START` and `STOP`), and neutralises the angle brackets of the body into `LT` and `GT`
 * before it asks for the headline, so a body can never put markup into the headline. This class splits the headline on
 * the two marker characters, restores the angle brackets inside each segment, removes every other control character,
 * escapes the segment, and only then writes the mark tag around the segments that were marked. Whatever a body holds
 * (a script tag, an attribute, a forged marker) therefore ends up as visible characters; the mark tag is the only
 * element the result can contain, and this file is the only file of the application that writes it.
 *
 * Unbalanced markers never give an open or a nested tag: a `STOP` without a `START` is ignored, a second `START`
 * inside a marked run changes nothing, and a run that is still open at the end of the string ends there.
 *
 * `fromFragment()` serves the hits the full-text headline cannot highlight (a fragment of a path, found only by the
 * substring leg): it folds the original text the way the search folds it, finds the words there and cuts a window from
 * the ORIGINAL text, so the offsets of the folded text never leak onto the original (RESEARCH Pitfall 4).
 */
final class SearchSnippet
{
    /**
     * Opens a highlighted run in a headline.
     */
    public const string START = "\x02";

    /**
     * Closes a highlighted run in a headline.
     */
    public const string STOP = "\x03";

    /**
     * Stands for a less-than sign of the source text while the headline is computed.
     */
    public const string LT = "\x04";

    /**
     * Stands for a greater-than sign of the source text while the headline is computed.
     */
    public const string GT = "\x05";

    /**
     * About how many code points a snippet holds.
     */
    public const int WINDOW = 200;

    /**
     * Control characters other than tab and line feed, and DEL.
     */
    private const string CONTROL = '/[\x00-\x08\x0B-\x1F\x7F]/';

    private const string TRANSLITERATION = 'Any-Latin; Latin-ASCII; Lower()';

    /**
     * How far before the first match a fragment window starts, in code points.
     */
    private const int LEAD = 60;

    private static ?Transliterator $folder = null;

    private static bool $folderLoaded = false;

    /**
     * @var array<string, string>
     */
    private static array $folded = [];

    /**
     * The headline of the database as HTML: every segment escaped, the marked ones wrapped.
     */
    public static function fromHeadline(string $headline): HtmlString
    {
        $html = '';

        foreach (self::segments($headline) as $segment) {
            $text = e($segment['text']);
            $html .= $segment['marked'] ? self::mark($text) : $text;
        }

        return new HtmlString($html);
    }

    /**
     * Whether the headline holds at least one highlighted run that is not empty.
     */
    public static function hasMark(string $headline): bool
    {
        foreach (self::segments($headline) as $segment) {
            if ($segment['marked']) {
                return true;
            }
        }

        return false;
    }

    /**
     * The headline as plain text: the markers removed, the angle brackets restored. Used to find where the headline
     * lies in its source text.
     */
    public static function plain(string $headline): string
    {
        return str_replace([self::START, self::STOP, self::LT, self::GT], ['', '', '<', '>'], $headline);
    }

    /**
     * A window of about WINDOW code points cut from the original text around the first place one of the words occurs,
     * every occurrence of a word inside it highlighted. The words and the text are compared folded (diacritics and
     * case removed), the window and the highlight are taken from the original text through a map of offsets.
     *
     * Null when no word occurs in the text: a folding mismatch then only loses the window, it can never show another
     * article.
     *
     * @param  list<string>  $words
     * @return array{snippet: HtmlString, cutStart: bool, cutEnd: bool}|null
     */
    public static function fromFragment(string $text, array $words): ?array
    {
        // A marker character of the stored text must never become a marker of the result.
        $text = mb_scrub(str_replace([self::START, self::STOP, self::LT, self::GT], '', $text));

        $needles = [];

        foreach ($words as $word) {
            $needle = self::foldString($word);

            if ($needle !== '') {
                $needles[$needle] = mb_strlen($needle);
            }
        }

        if ($needles === [] || $text === '') {
            return null;
        }

        $chars = mb_str_split($text);
        $count = count($chars);

        // The folded text and, for every code point of it, the index of the original character it came from.
        $folded = '';
        $origin = [];

        foreach ($chars as $index => $char) {
            $piece = self::foldChar($char);

            if ($piece === '') {
                continue;
            }

            $folded .= $piece;

            for ($step = mb_strlen($piece); $step > 0; $step--) {
                $origin[] = $index;
            }
        }

        $first = null;
        $firstLength = 0;

        foreach ($needles as $needle => $length) {
            $position = mb_strpos($folded, (string) $needle);

            if ($position !== false && ($first === null || $position < $first)) {
                $first = $position;
                $firstLength = $length;
            }
        }

        if ($first === null) {
            return null;
        }

        $anchor = $origin[$first];
        $anchorEnd = self::originEnd($chars, $origin[$first + $firstLength - 1] + 1, $count);

        [$start, $end] = self::window($chars, $count, $anchor, $anchorEnd);

        // The folded code points that come from the window, then every occurrence of a word among them.
        $low = self::firstAtLeast($origin, $start);
        $high = self::firstAtLeast($origin, $end);
        $ranges = [];

        foreach ($needles as $needle => $length) {
            $position = mb_strpos($folded, (string) $needle, $low);

            while ($position !== false && $position + $length <= $high) {
                $from = $origin[$position];
                $to = self::originEnd($chars, $origin[$position + $length - 1] + 1, $end);
                $ranges[] = [$from, $to];
                $position = mb_strpos($folded, (string) $needle, $position + 1);
            }
        }

        $marked = '';
        $cursor = $start;

        foreach (self::merge($ranges, $start, $end) as [$from, $to]) {
            $marked .= implode('', array_slice($chars, $cursor, $from - $cursor));
            $marked .= self::START.implode('', array_slice($chars, $from, $to - $from)).self::STOP;
            $cursor = $to;
        }

        $marked .= implode('', array_slice($chars, $cursor, $end - $cursor));

        return [
            'snippet' => self::fromHeadline($marked),
            'cutStart' => self::hasContent($chars, 0, $start),
            'cutEnd' => self::hasContent($chars, $end, $count),
        ];
    }

    /**
     * The opening words of a text, without a highlight: the first WINDOW code points, cut at a space when that does
     * not lose much.
     *
     * @return array{snippet: HtmlString, cutEnd: bool}
     */
    public static function leading(string $text): array
    {
        $text = ltrim(self::scrub(mb_scrub(str_replace([self::START, self::STOP, self::LT, self::GT], '', $text))));

        if (mb_strlen($text) <= self::WINDOW) {
            return ['snippet' => new HtmlString(e(rtrim($text))), 'cutEnd' => false];
        }

        $cut = mb_substr($text, 0, self::WINDOW);

        // Cut at the last space when the character after the window is not one and the space is not too early.
        if (preg_match('/\s/u', mb_substr($text, self::WINDOW, 1)) !== 1) {
            $space = self::lastSpace($cut);

            if ($space !== null && $space > intdiv(self::WINDOW, 2)) {
                $cut = mb_substr($cut, 0, $space);
            }
        }

        return ['snippet' => new HtmlString(e(rtrim($cut))), 'cutEnd' => true];
    }

    /**
     * The runs of a headline, in order: the text of each (angle brackets restored, control characters removed, not
     * yet escaped) and whether it was highlighted. Empty runs are dropped.
     *
     * @return list<array{text: string, marked: bool}>
     */
    private static function segments(string $headline): array
    {
        $segments = [];
        $marked = false;
        $run = '';

        foreach (preg_split('/([\x02\x03])/', $headline, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $part) {
            if ($part === self::START) {
                $marked = true;

                continue;
            }

            if ($part === self::STOP) {
                if ($marked) {
                    self::push($segments, $run, true);
                }

                $marked = false;
                $run = '';

                continue;
            }

            if ($marked) {
                $run .= $part;
            } else {
                self::push($segments, $part, false);
            }
        }

        if ($marked) {
            self::push($segments, $run, true);
        }

        return $segments;
    }

    /**
     * @param  list<array{text: string, marked: bool}>  $segments
     */
    private static function push(array &$segments, string $text, bool $marked): void
    {
        $text = self::scrub(mb_scrub(str_replace([self::LT, self::GT], ['<', '>'], $text)));

        if ($text !== '') {
            $segments[] = ['text' => $text, 'marked' => $marked];
        }
    }

    /**
     * Removes every control character except tab and line feed.
     */
    private static function scrub(string $text): string
    {
        return preg_replace(self::CONTROL, '', $text) ?? '';
    }

    /**
     * The only place that writes the tag of a highlight. The text is escaped already.
     */
    private static function mark(string $escaped): string
    {
        return '<mark>'.$escaped.'</mark>';
    }

    /**
     * The window of the original text, as the code point range [start, end): it holds the first match, starts about
     * LEAD code points before it and is about WINDOW long, and both edges move to a space when there is one near.
     *
     * @param  list<string>  $chars
     * @return array{int, int}
     */
    private static function window(array $chars, int $count, int $anchor, int $anchorEnd): array
    {
        $start = max(0, $anchor - self::LEAD);
        $end = min($count, max($start + self::WINDOW, $anchorEnd));

        if ($start > 0 && ! self::isSpace($chars[$start - 1])) {
            for ($index = $start; $index < $anchor; $index++) {
                if (self::isSpace($chars[$index])) {
                    $start = $index + 1;

                    break;
                }
            }
        }

        if ($end < $count && ! self::isSpace($chars[$end])) {
            for ($index = $end - 1; $index >= $anchorEnd; $index--) {
                if (self::isSpace($chars[$index])) {
                    $end = $index;

                    break;
                }
            }
        }

        while ($start < $anchor && self::isSpace($chars[$start])) {
            $start++;
        }

        while ($end > $anchorEnd && self::isSpace($chars[$end - 1])) {
            $end--;
        }

        return [$start, $end];
    }

    /**
     * The end of a match in the original text, moved over the combining marks that belong to its last character.
     *
     * @param  list<string>  $chars
     */
    private static function originEnd(array $chars, int $end, int $limit): int
    {
        while ($end < $limit && isset($chars[$end]) && preg_match('/^\p{M}$/u', $chars[$end]) === 1) {
            $end++;
        }

        return $end;
    }

    /**
     * The overlapping or touching ranges joined, each clipped to [start, end).
     *
     * @param  list<array{int, int}>  $ranges
     * @return list<array{int, int}>
     */
    private static function merge(array $ranges, int $start, int $end): array
    {
        usort($ranges, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        $merged = [];

        foreach ($ranges as [$from, $to]) {
            $from = max($from, $start);
            $to = min($to, $end);

            if ($to <= $from) {
                continue;
            }

            $last = count($merged) - 1;

            if ($last >= 0 && $from <= $merged[$last][1]) {
                $merged[$last][1] = max($merged[$last][1], $to);
            } else {
                $merged[] = [$from, $to];
            }
        }

        return $merged;
    }

    /**
     * The index of the first entry of the ascending list that is at least the value, or the length of the list.
     *
     * @param  list<int>  $values
     */
    private static function firstAtLeast(array $values, int $value): int
    {
        $low = 0;
        $high = count($values);

        while ($low < $high) {
            $middle = intdiv($low + $high, 2);

            if ($values[$middle] < $value) {
                $low = $middle + 1;
            } else {
                $high = $middle;
            }
        }

        return $low;
    }

    /**
     * Whether the characters in [from, to) hold anything but white space.
     *
     * @param  list<string>  $chars
     */
    private static function hasContent(array $chars, int $from, int $to): bool
    {
        for ($index = $from; $index < $to; $index++) {
            if (! self::isSpace($chars[$index])) {
                return true;
            }
        }

        return false;
    }

    private static function isSpace(string $char): bool
    {
        return preg_match('/^\s$/u', $char) === 1;
    }

    private static function lastSpace(string $text): ?int
    {
        $chars = mb_str_split($text);

        for ($index = count($chars) - 1; $index >= 0; $index--) {
            if (self::isSpace($chars[$index])) {
                return $index;
            }
        }

        return null;
    }

    /**
     * The word as the search folds it: diacritics and case removed, ligatures and typographic marks spelled out.
     */
    private static function foldString(string $text): string
    {
        $folded = '';

        foreach (mb_str_split($text) as $char) {
            $folded .= self::foldChar($char);
        }

        return $folded;
    }

    /**
     * One character folded. A combining mark folds to nothing, so a letter followed by a mark folds like the composed
     * letter; the mark is brought back into the highlight by originEnd().
     */
    private static function foldChar(string $char): string
    {
        if (strlen($char) === 1) {
            return preg_match(self::CONTROL, $char) === 1 ? '' : strtolower($char);
        }

        if (isset(self::$folded[$char])) {
            return self::$folded[$char];
        }

        if (! self::$folderLoaded) {
            self::$folder = Transliterator::create(self::TRANSLITERATION);
            self::$folderLoaded = true;
        }

        $result = self::$folder?->transliterate($char);
        $result = is_string($result) ? $result : mb_strtolower($char);
        $result = preg_replace('/\p{M}+/u', '', $result) ?? '';

        return self::$folded[$char] = $result;
    }
}
