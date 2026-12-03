<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Queries;

use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Support\SearchSnippet;
use App\Domain\Shared\Database\AccentInsensitiveSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\HtmlString;

/**
 * The second phase of the knowledge search: the snippet of each visible result (SRCH-03; D-01, D-10, D-17).
 *
 * `ts_headline` is expensive, so it runs only for the ids of the page on screen, never for the whole result set. The
 * read goes through a clone of the SAME scoped builder the search used, narrowed to those ids: an id the viewer may not
 * open is simply not returned and gets no snippet (D-17), and nothing here removes a scope.
 *
 * For every text field of an article (the body and the four row sections of an incident hub) the database computes a
 * headline of the field with control characters as markers instead of tags (RESEARCH Pattern 4). Before the call the
 * four marker characters are stripped from the source, so a stored text cannot forge a highlight, and the angle
 * brackets are translated to two more control characters, so `ts_headline` never sees or strips markup and the markup of
 * a body stays visible text. SearchSnippet restores, escapes and highlights the result.
 *
 * Which field is shown: the first field whose headline holds a highlight (the body first, then causes, timeline,
 * actions and follow-ups, so a hub names the section it matched in, D-01); else the first field the substring leg
 * matched, cut as a window of the original text (a fragment of a path has no full-text token to highlight); else the
 * opening words of the body, without a highlight (a hit through the title only).
 */
final class SearchHeadlines
{
    /**
     * The text fields in the order a snippet is looked for in.
     *
     * @var list<string>
     */
    public const array FIELDS = ['body_md', 'search_causes', 'search_timeline', 'search_actions', 'search_follow_ups'];

    /**
     * The section a field of an incident hub stands for; the keys of `knowledge.incidents.sections`. The body is no
     * section.
     *
     * @var array<string, string>
     */
    public const array SECTIONS = [
        'search_causes' => 'causes',
        'search_timeline' => 'timeline',
        'search_actions' => 'actions',
        'search_follow_ups' => 'follow_ups',
    ];

    /**
     * How much of the start and of the end of a field is read back to tell whether the headline touches them.
     */
    private const int EDGE = 512;

    /**
     * The snippet of each article of the page, keyed by article id. An id the scoped builder does not return has no
     * entry.
     *
     * @param  Builder<KnowledgeArticle>  $scoped  the builder the search itself started from
     * @param  list<string>  $ids  the ids of the visible page
     * @return array<string, array{snippet: HtmlString, section: string|null, cutStart: bool, cutEnd: bool}>
     */
    public static function for(Builder $scoped, array $ids, SearchQuery $query): array
    {
        if ($ids === []) {
            return [];
        }

        $rank = $query->rankFts();
        $rows = self::headlineRows($scoped, $ids, $query, $rank);

        $snippets = [];
        $pending = [];

        foreach ($rows as $row) {
            $id = (string) $row->getKey();
            $chosen = self::fromHeadlines($row, $rank !== null);

            if ($chosen !== null) {
                $snippets[$id] = $chosen;

                continue;
            }

            $trigram = [];

            foreach (self::FIELDS as $index => $field) {
                if (self::isTrue($row->getAttribute('tg'.$index))) {
                    $trigram[] = $field;
                }
            }

            $snippets[$id] = self::opening($row, $rank !== null);

            if ($trigram !== [] || $rank === null) {
                $pending[$id] = $trigram;
            }
        }

        if ($pending !== []) {
            self::addFragments($scoped, $query, $pending, $snippets, $rank === null);
        }

        return $snippets;
    }

    /**
     * One query: the id and, per field, the headline (when there is a full-text query), the first and the last
     * characters of the source and whether a substring word occurs in it.
     *
     * @param  Builder<KnowledgeArticle>  $scoped
     * @param  list<string>  $ids
     * @return Collection<int, KnowledgeArticle>
     */
    private static function headlineRows(Builder $scoped, array $ids, SearchQuery $query, ?string $rank): Collection
    {
        $builder = clone $scoped;
        $grammar = $builder->getQuery()->getGrammar();

        $patterns = [];

        foreach ($query->words as $word) {
            if ($query->usesTrigram($word)) {
                $patterns[] = AccentInsensitiveSearch::pattern($word);
            }
        }

        $builder->select('knowledge_articles.id')->whereKey($ids);

        foreach (self::FIELDS as $index => $field) {
            $column = $grammar->wrap('knowledge_articles.'.$field);
            $source = "translate(translate(coalesce({$column}, ''), chr(2)||chr(3)||chr(4)||chr(5), ''), '<>', chr(4)||chr(5))";

            if ($rank !== null) {
                $builder->selectRaw(
                    // @phpstan-ignore argument.type (the column is a constant, the query is bound)
                    "ts_headline('public.kokpit_cs', {$source}, to_tsquery('public.kokpit_cs', ?), 'StartSel=' || chr(2) || ', StopSel=' || chr(3) || ', MinWords=15, MaxWords=35, MaxFragments=0') as h{$index}",
                    [$rank],
                );
                // @phpstan-ignore argument.type (the column is a constant, nothing is input)
                $builder->selectRaw('left('.$source.', '.self::EDGE.") as head{$index}");
                // @phpstan-ignore argument.type (the column is a constant, nothing is input)
                $builder->selectRaw('right('.$source.', '.self::EDGE.") as tail{$index}");
            }

            if ($patterns !== []) {
                $tests = array_map(
                    static fn (string $pattern): string => AccentInsensitiveSearch::FUNCTION.'('.$column.') like '.AccentInsensitiveSearch::FUNCTION."(?) escape '".AccentInsensitiveSearch::ESCAPE."'",
                    $patterns,
                );

                // @phpstan-ignore argument.type (the column is a constant, the patterns are bound)
                $builder->selectRaw('('.implode(' or ', $tests).") as tg{$index}", $patterns);
            }
        }

        return $builder->get();
    }

    /**
     * The snippet of the first field whose headline holds a highlight, or null.
     *
     * @return array{snippet: HtmlString, section: string|null, cutStart: bool, cutEnd: bool}|null
     */
    private static function fromHeadlines(KnowledgeArticle $row, bool $hasQuery): ?array
    {
        if (! $hasQuery) {
            return null;
        }

        foreach (self::FIELDS as $index => $field) {
            $headline = $row->getAttribute('h'.$index);

            if (is_string($headline) && SearchSnippet::hasMark($headline)) {
                return self::entry($row, $index, $headline, self::SECTIONS[$field] ?? null);
            }
        }

        return null;
    }

    /**
     * The opening words of the body without a highlight: the headline of the body when the database computed one, an
     * empty snippet otherwise (the text is then read in the fragment phase).
     *
     * @return array{snippet: HtmlString, section: string|null, cutStart: bool, cutEnd: bool}
     */
    private static function opening(KnowledgeArticle $row, bool $hasQuery): array
    {
        $headline = $hasQuery ? $row->getAttribute('h0') : null;

        if (! is_string($headline)) {
            return ['snippet' => new HtmlString(''), 'section' => null, 'cutStart' => false, 'cutEnd' => false];
        }

        return self::entry($row, 0, $headline, null);
    }

    /**
     * @return array{snippet: HtmlString, section: string|null, cutStart: bool, cutEnd: bool}
     */
    private static function entry(KnowledgeArticle $row, int $index, string $headline, ?string $section): array
    {
        $plain = SearchSnippet::plain($headline);
        $head = $row->getAttribute('head'.$index);
        $tail = $row->getAttribute('tail'.$index);

        return [
            'snippet' => SearchSnippet::fromHeadline($headline),
            'section' => $section,
            'cutStart' => is_string($head) && self::cutAtStart($plain, $head),
            'cutEnd' => is_string($tail) && self::cutAtEnd($plain, $tail),
        ];
    }

    /**
     * Whether the headline does not begin where its source begins. Both sides are compared without leading characters
     * that are no letter or digit, because the headline starts at its first word.
     */
    private static function cutAtStart(string $plain, string $head): bool
    {
        $plain = preg_replace('/^[^\p{L}\p{N}]+/u', '', $plain) ?? '';
        $head = preg_replace('/^[^\p{L}\p{N}]+/u', '', $head) ?? '';

        $length = min(strlen($plain), strlen($head));

        return $length > 0 && substr($plain, 0, $length) !== substr($head, 0, $length);
    }

    /**
     * Whether the headline does not end where its source ends (the mirror of cutAtStart).
     */
    private static function cutAtEnd(string $plain, string $tail): bool
    {
        $plain = preg_replace('/[^\p{L}\p{N}]+$/u', '', $plain) ?? '';
        $tail = preg_replace('/[^\p{L}\p{N}]+$/u', '', $tail) ?? '';

        $length = min(strlen($plain), strlen($tail));

        return $length > 0 && substr($plain, -$length) !== substr($tail, -$length);
    }

    /**
     * Gives the hits the full-text headline could not highlight a window of the original text: the first field the
     * substring leg matched; a body of the opening words when there is no full-text query at all. The text is read for
     * these ids only, through the scoped builder again.
     *
     * @param  Builder<KnowledgeArticle>  $scoped
     * @param  array<string, list<string>>  $pending  the ids and the fields the substring leg matched in
     * @param  array<string, array{snippet: HtmlString, section: string|null, cutStart: bool, cutEnd: bool}>  $snippets
     */
    private static function addFragments(Builder $scoped, SearchQuery $query, array $pending, array &$snippets, bool $needsBody): void
    {
        $columns = [];

        foreach ($pending as $fields) {
            foreach ($fields as $field) {
                $columns[$field] = true;
            }
        }

        if ($needsBody) {
            $columns['body_md'] = true;
        }

        $builder = clone $scoped;
        $builder->select('knowledge_articles.id')->whereKey(array_map(strval(...), array_keys($pending)));

        foreach (array_keys($columns) as $column) {
            $builder->addSelect('knowledge_articles.'.$column);
        }

        $words = array_values(array_filter($query->words, $query->usesTrigram(...)));

        foreach ($builder->get() as $row) {
            $id = (string) $row->getKey();

            foreach ($pending[$id] ?? [] as $field) {
                $text = $row->getAttribute($field);
                $fragment = is_string($text) ? SearchSnippet::fromFragment($text, $words) : null;

                if ($fragment !== null) {
                    $snippets[$id] = [
                        'snippet' => $fragment['snippet'],
                        'section' => self::SECTIONS[$field] ?? null,
                        'cutStart' => $fragment['cutStart'],
                        'cutEnd' => $fragment['cutEnd'],
                    ];

                    continue 2;
                }
            }

            // No fragment: without a full-text headline the opening words of the body stand in.
            if ($needsBody) {
                $body = $row->getAttribute('body_md');

                if (is_string($body)) {
                    $leading = SearchSnippet::leading($body);
                    $snippets[$id] = [
                        'snippet' => $leading['snippet'],
                        'section' => null,
                        'cutStart' => false,
                        'cutEnd' => $leading['cutEnd'],
                    ];
                }
            }
        }
    }

    private static function isTrue(mixed $value): bool
    {
        return in_array($value, [true, 't', 'true', 1, '1'], true);
    }
}
