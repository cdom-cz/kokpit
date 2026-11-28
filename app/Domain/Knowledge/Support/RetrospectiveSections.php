<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Support;

use App\Domain\Knowledge\Exceptions\InvalidRetrospectiveSection;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Parser\MarkdownParser;

/**
 * The four fixed sections of a retrospective and the one Markdown body they are stored as (D-17, RETRO-02).
 *
 * The editor has four fields; the article has one body. `compose()` writes the body as four level-2 headings with the
 * text of each section under its heading, `parse()` reads it back and `locate()` maps a line of the body to a section.
 * Versions, diff, secret guard and images therefore see one ordinary article body.
 *
 * The class is framework-free: it calls no translator, uses no container and no database, and it only returns strings;
 * the one writer of a body is the save path of the article. The headings are stored data, so they are constants and not
 * language strings: a later change of the Czech label in lang must not orphan stored bodies. If the wording of a heading
 * ever changes, keep the old text as an accepted alias in ALIASES so that stored versions still parse; no data migration
 * is needed. A language test pins HEADINGS to `knowledge.retrospectives.sections.*`.
 *
 * Line endings of the sections are written as LF. Leading and trailing blank lines of a section, and the trailing
 * spaces at its end, are dropped by `compose()` because `parse()` cannot tell them from the separators of the body;
 * everything else of the text, including indentation and the trailing spaces of inner lines, stays as typed.
 */
final class RetrospectiveSections
{
    /**
     * The section keys in the order they appear in the body.
     */
    public const array KEYS = ['description', 'went_well', 'learned', 'do_better'];

    /**
     * The heading text of every section (written as `## <heading>`).
     */
    public const array HEADINGS = [
        'description' => 'Popis a výstup',
        'went_well' => 'Co se povedlo',
        'learned' => 'Co jsme se naučili',
        'do_better' => 'Co udělat lépe',
    ];

    /**
     * Older heading texts that parse() still accepts, by section key. Empty until a heading is reworded.
     */
    private const array ALIASES = [
        'description' => [],
        'went_well' => [],
        'learned' => [],
        'do_better' => [],
    ];

    private static ?MarkdownParser $parser = null;

    /**
     * The body of the four sections. A missing key is an empty text. The text of a section must be valid UTF-8.
     *
     * @param  array<string, string>  $sections  section key => text
     *
     * @throws InvalidRetrospectiveSection when a section holds a NUL byte (`nul`), a line equal to a fixed heading or
     *                                     another level-2 heading (`heading`) or a code fence that is never closed (`fence`)
     */
    public static function compose(array $sections): string
    {
        $headingLines = array_map(static fn (string $heading): string => '## '.$heading, self::HEADINGS);
        $texts = [];

        foreach (self::KEYS as $key) {
            $raw = $sections[$key] ?? '';

            if (str_contains($raw, "\0")) {
                throw new InvalidRetrospectiveSection($key, InvalidRetrospectiveSection::REASON_NUL);
            }

            $text = self::cleanText($raw);

            foreach (explode("\n", $text) as $line) {
                if (in_array(rtrim($line, " \t"), $headingLines, true)) {
                    throw new InvalidRetrospectiveSection($key, InvalidRetrospectiveSection::REASON_HEADING);
                }
            }

            if (self::hasUnclosedFence($text)) {
                throw new InvalidRetrospectiveSection($key, InvalidRetrospectiveSection::REASON_FENCE);
            }

            $texts[$key] = $text;
        }

        $parts = [];
        /** @var array<string, int> $starts 1-based line of every heading in the body */
        $starts = [];
        $line = 1;

        foreach (self::KEYS as $key) {
            $starts[$key] = $line;
            $part = $headingLines[$key].($texts[$key] === '' ? '' : "\n\n".$texts[$key]);
            $parts[] = $part;
            $line += substr_count($part, "\n") + 2;
        }

        $body = implode("\n\n", $parts);

        self::assertFourHeadings($body, $starts);

        return $body;
    }

    /**
     * The four texts of a body, always with all four keys. Never loses a line: text before the first found heading goes
     * to `description`, and the text under a heading that is missing (changed or removed, for example by a redaction)
     * stays with the section before it. Leading and trailing blank lines of every section are dropped.
     *
     * @return array<string, string> section key => text
     */
    public static function parse(string $body): array
    {
        $lines = self::lines($body);
        $found = self::findHeadings($lines);

        $texts = array_fill_keys(self::KEYS, []);
        $current = null;
        $preamble = [];

        foreach ($lines as $index => $text) {
            if (($key = array_search($index, $found, true)) !== false) {
                $current = $key;

                continue;
            }

            if ($current === null) {
                $preamble[] = $text;
            } else {
                $texts[$current][] = $text;
            }
        }

        $preamble = self::trimBlankLines($preamble);

        if ($preamble !== []) {
            $description = self::trimBlankLines($texts['description']);
            $texts['description'] = $description === [] ? $preamble : [...$preamble, '', ...$description];
        }

        $sections = [];

        foreach (self::KEYS as $key) {
            $sections[$key] = implode("\n", self::trimBlankLines($texts[$key]));
        }

        return $sections;
    }

    /**
     * Maps a 1-based line of a body to its section and to the 1-based line inside the text of that section, so a finding
     * of a check over the whole body can be shown under the field it belongs to. A heading line maps to line 0; a line
     * before the first heading belongs to `description`. In a composed body the text of a section starts two lines below
     * its heading (one blank line between); the blank line after a heading maps to line 0 as well. Null for line 0 or a
     * line beyond the body.
     *
     * @return array{section: string, line: int}|null
     */
    public static function locate(string $body, int $line): ?array
    {
        $lines = self::lines($body);

        if ($line < 1 || $line > count($lines)) {
            return null;
        }

        $target = $line - 1;
        $found = self::findHeadings($lines);

        $section = null;
        $heading = null;

        foreach ($found as $key => $index) {
            if ($index === $target) {
                return ['section' => $key, 'line' => 0];
            }

            if ($index < $target) {
                $section = $key;
                $heading = $index;
            }
        }

        if ($section === null || $heading === null) {
            return ['section' => 'description', 'line' => $line];
        }

        return ['section' => $section, 'line' => max(0, $target - $heading - 1)];
    }

    /**
     * The text of a section as it is written under its heading: LF line endings, no leading blank lines, no trailing
     * blank lines and no trailing spaces.
     */
    private static function cleanText(string $text): string
    {
        $text = (string) preg_replace('/\r\n|\r/', "\n", $text);
        $text = (string) preg_replace('/\A(?:[ \t]*\n)+/', '', $text);

        return rtrim($text, " \t\n");
    }

    /**
     * The lines of a body, split like the CommonMark parser splits its input. A final line ending opens no empty last line.
     *
     * @return list<string>
     */
    private static function lines(string $body): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $body);

        if ($lines === false) {
            throw new \RuntimeException('The body could not be split into lines.');
        }

        if (count($lines) > 1 && end($lines) === '') {
            array_pop($lines);
        }

        return $lines;
    }

    /**
     * The 0-based index of the line of every section heading that is present: in key order, each heading is searched
     * after the one found before it, and a missing heading is simply absent.
     *
     * @param  list<string>  $lines
     * @return array<string, int>
     */
    private static function findHeadings(array $lines): array
    {
        $found = [];
        $from = 0;

        foreach (self::KEYS as $key) {
            $accepted = array_map(
                static fn (string $heading): string => '## '.$heading,
                [self::HEADINGS[$key], ...self::ALIASES[$key]],
            );

            for ($index = $from, $count = count($lines); $index < $count; $index++) {
                if (in_array(rtrim($lines[$index], " \t"), $accepted, true)) {
                    $found[$key] = $index;
                    $from = $index + 1;

                    break;
                }
            }
        }

        return $found;
    }

    /**
     * @param  list<string>  $lines
     * @return list<string>
     */
    private static function trimBlankLines(array $lines): array
    {
        $isBlank = static fn (string $line): bool => trim($line) === '';

        while ($lines !== [] && $isBlank($lines[0])) {
            array_shift($lines);
        }

        while ($lines !== [] && $isBlank($lines[array_key_last($lines)])) {
            array_pop($lines);
        }

        return array_values($lines);
    }

    /**
     * Whether the text holds a fenced code block that is never closed. The CommonMark parser decides what a fence is
     * (fences in quotes and list items, tilde fences), not a pattern over backticks: a closed block ends on a line, other
     * than its opening line, that is made only of the fence character, at least as often as it opened.
     */
    private static function hasUnclosedFence(string $text): bool
    {
        if ($text === '') {
            return false;
        }

        $lines = explode("\n", $text);

        foreach (self::parser()->parse($text)->iterator() as $node) {
            if (! $node instanceof FencedCode) {
                continue;
            }

            $start = (int) $node->getStartLine();
            $end = (int) $node->getEndLine();
            $closing = '/^[ \t>]*'.preg_quote($node->getChar(), '/').'{'.$node->getLength().',}[ \t]*$/';

            if ($end <= $start || preg_match($closing, $lines[$end - 1] ?? '') !== 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Refuses a composed body that does not hold exactly the four fixed level-2 headings in order: a missing heading
     * means an earlier section swallowed it (an unclosed fence), a different heading means a section brought its own.
     *
     * @param  array<string, int>  $starts  1-based line of every heading in the body
     */
    private static function assertFourHeadings(string $body, array $starts): void
    {
        $headings = [];

        foreach (self::parser()->parse($body)->iterator() as $node) {
            if ($node instanceof Heading && $node->getLevel() === 2) {
                $text = '';

                foreach ($node->iterator() as $child) {
                    if ($child instanceof Text) {
                        $text .= $child->getLiteral();
                    }
                }

                $headings[] = [trim($text), (int) $node->getStartLine()];
            }
        }

        foreach ($headings as $position => [$text, $line]) {
            $key = self::KEYS[$position] ?? null;

            if ($key === null || $text !== self::HEADINGS[$key]) {
                throw new InvalidRetrospectiveSection(self::sectionOfLine($starts, $line), InvalidRetrospectiveSection::REASON_HEADING);
            }
        }

        if (count($headings) < count(self::KEYS)) {
            $lastSeen = max(0, count($headings) - 1);

            throw new InvalidRetrospectiveSection(self::KEYS[$lastSeen], InvalidRetrospectiveSection::REASON_FENCE);
        }
    }

    /**
     * @param  array<string, int>  $starts  1-based line of every heading in the body
     */
    private static function sectionOfLine(array $starts, int $line): string
    {
        $section = self::KEYS[0];

        foreach ($starts as $key => $start) {
            if ($start <= $line) {
                $section = $key;
            }
        }

        return $section;
    }

    private static function parser(): MarkdownParser
    {
        if (self::$parser === null) {
            $environment = new Environment(['max_nesting_level' => 20]);
            $environment->addExtension(new CommonMarkCoreExtension);
            $environment->addExtension(new GithubFlavoredMarkdownExtension);

            self::$parser = new MarkdownParser($environment);
        }

        return self::$parser;
    }
}
