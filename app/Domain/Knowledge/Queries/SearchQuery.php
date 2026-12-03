<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Queries;

use App\Domain\Knowledge\Enums\ArticleKind;
use Normalizer;

/**
 * The text a user typed into the knowledge search, parsed once into everything the search needs (SRCH-02; D-05, D-07).
 *
 * `parse()` never throws and never trusts its input: it accepts any value (a forged array from the URL is the empty
 * query), normalises the text to NFC so a decomposed letter (a `z` followed by a combining caron) equals the composed
 * one, removes control characters, collapses whitespace and caps the size by code points: 200 for the whole text, 10
 * words, 64 per word (T-22-03).
 *
 * The text that reaches `to_tsquery` is built here and nowhere else, from the runs of letters, digits and marks of a
 * word, each suffixed `:*` (a word prefix) and joined by `&`. A quote, a backslash, a colon, a parenthesis, `!`, `&`,
 * `|` or `<` of the input is never a letter, digit or mark, so none of them can reach the tsquery and no input can
 * steer or break it (T-22-02). The caller still binds the text as a value.
 *
 * A word that has no token at all (only punctuation, for example `---`) and fewer than 3 code points is dropped: it
 * cannot match anything useful. Longer ones stay for the substring leg of a later plan of this phase.
 */
final readonly class SearchQuery
{
    public const int MAX_LENGTH = 200;

    public const int MAX_WORDS = 10;

    public const int MAX_WORD_LENGTH = 64;

    public const int TRIGRAM_MIN_LENGTH = 3;

    /**
     * @param  string  $text  the normalised query, at most MAX_LENGTH code points
     * @param  list<string>  $words  the usable words, in the order typed
     * @param  int|null  $incidentNumber  the incident number the whole text names, or null
     * @param  bool  $hadInput  whether the cleaned text held anything at all
     */
    private function __construct(
        public string $text,
        public array $words,
        public ?int $incidentNumber,
        public bool $hadInput,
    ) {}

    /**
     * @param  list<ArticleKind>  $kinds  the kinds of the kind filter; a bare number names an incident only when this is exactly the incident kind (PD-22-4)
     */
    public static function parse(mixed $raw, array $kinds = []): self
    {
        if (! is_string($raw)) {
            return new self('', [], null, false);
        }

        $normalised = Normalizer::normalize($raw, Normalizer::FORM_C);

        if ($normalised === false) {
            return new self('', [], null, false);
        }

        // Whitespace first (a tab or a line break is a space), then every control character that is left.
        $spaced = preg_replace('/[\s\p{Z}]+/u', ' ', $normalised);
        $clean = is_string($spaced) ? preg_replace('/[\x00-\x1F\x7F]/', '', $spaced) : null;
        $text = trim(mb_substr(trim(is_string($clean) ? $clean : ''), 0, self::MAX_LENGTH));

        if ($text === '') {
            return new self('', [], null, false);
        }

        $words = [];

        foreach (array_slice(explode(' ', $text), 0, self::MAX_WORDS) as $word) {
            $word = mb_substr($word, 0, self::MAX_WORD_LENGTH);

            if (self::tokens($word) === [] && mb_strlen($word) < self::TRIGRAM_MIN_LENGTH) {
                continue;
            }

            $words[] = $word;
        }

        return new self($text, $words, self::incidentNumberOf($text, $kinds), true);
    }

    /**
     * The runs of letters, digits and marks of a word: `--max-count=5` gives max, count and 5.
     *
     * @return list<string>
     */
    public static function tokens(string $word): array
    {
        preg_match_all('/[\p{L}\p{N}\p{M}]+/u', $word, $matches);

        return $matches[0];
    }

    /**
     * The tsquery text of one word: its tokens as word prefixes joined by AND, or null when the word has no token.
     */
    public function wordFts(string $word): ?string
    {
        return self::join(self::tokens($word), ':*');
    }

    /**
     * The same, restricted to the title weight (the title tier of the ranking, D-08).
     */
    public function wordTitleFts(string $word): ?string
    {
        return self::join(self::tokens($word), ':*A');
    }

    /**
     * The tsquery text of the whole query for `ts_rank_cd`: the tokens of every word, joined by AND.
     */
    public function rankFts(): ?string
    {
        $tokens = [];

        foreach ($this->words as $word) {
            foreach (self::tokens($word) as $token) {
                $tokens[] = $token;
            }
        }

        return self::join($tokens, ':*');
    }

    /**
     * Whether the substring leg applies to the word: it needs 3 or more code points (D-07).
     */
    public function usesTrigram(string $word): bool
    {
        return mb_strlen($word) >= self::TRIGRAM_MIN_LENGTH;
    }

    /**
     * No word and no number: there is nothing to search for.
     */
    public function isEmpty(): bool
    {
        return $this->words === [] && $this->incidentNumber === null;
    }

    /**
     * Something was typed, but none of it can be searched (only punctuation).
     */
    public function isUnusable(): bool
    {
        return $this->hadInput && $this->isEmpty();
    }

    /**
     * At least one word and every word under 3 code points: the substring leg is unavailable for all of them.
     */
    public function isShort(): bool
    {
        if ($this->words === []) {
            return false;
        }

        foreach ($this->words as $word) {
            if ($this->usesTrigram($word)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string>  $tokens
     */
    private static function join(array $tokens, string $suffix): ?string
    {
        if ($tokens === []) {
            return null;
        }

        return implode(' & ', array_map(static fn (string $token): string => $token.$suffix, $tokens));
    }

    /**
     * @param  list<ArticleKind>  $kinds
     */
    private static function incidentNumberOf(string $text, array $kinds): ?int
    {
        $digits = null;

        if (preg_match('/^INC-?(\d{1,9})$/iu', $text, $matches) === 1) {
            $digits = $matches[1];
        } elseif (self::onlyIncidents($kinds) && preg_match('/^\d{1,9}$/', $text) === 1) {
            $digits = $text;
        }

        $number = $digits === null ? 0 : (int) $digits;

        return $number > 0 ? $number : null;
    }

    /**
     * @param  list<ArticleKind>  $kinds
     */
    private static function onlyIncidents(array $kinds): bool
    {
        if ($kinds === []) {
            return false;
        }

        foreach ($kinds as $kind) {
            if ($kind !== ArticleKind::Incident) {
                return false;
            }
        }

        return true;
    }
}
