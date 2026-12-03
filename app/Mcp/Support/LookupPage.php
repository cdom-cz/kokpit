<?php

declare(strict_types=1);

namespace App\Mcp\Support;

use App\Domain\Shared\Database\AccentInsensitiveSearch;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The one paging and mapping of the CRM list tools (Phase 24, MCP-05, R-24-05-1).
 *
 * The REST lookups sort newest first (`-created_at`) with the id as the tiebreaker, and so does every list tool, so the
 * two surfaces return the same rows in the same order. A page holds `kokpit.mcp.page_size` items; the rows are mapped
 * by the caller through the REST resource, so no field the REST lookups hide can appear here.
 */
final class LookupPage
{
    /**
     * One page of the query, newest first, each row mapped by the callback.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  Closure(TModel): array<string, mixed>  $toArray
     * @return array{items: list<array<string, mixed>>, page: int, per_page: int, total: int, last_page: int}
     */
    public static function of(Builder $query, string $table, int $page, Closure $toArray): array
    {
        $paginator = $query
            ->orderByDesc("{$table}.created_at")
            ->orderByDesc("{$table}.id")
            ->paginate(perPage: (int) config('kokpit.mcp.page_size'), page: max(1, $page));

        $items = [];

        foreach ($paginator->items() as $model) {
            $items[] = $toArray($model);
        }

        return [
            'items' => $items,
            'page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
        ];
    }

    /**
     * Narrows the query to the rows whose column contains the typed term, ignoring case and diacritics. A percent sign
     * and an underscore of the term are literal characters. An empty term changes nothing.
     *
     * @param  Builder<*>  $query
     */
    public static function nameFilter(Builder $query, string $column, ?string $term): void
    {
        $term = $term === null ? '' : trim($term);

        if ($term !== '') {
            AccentInsensitiveSearch::where($query, $column, $term);
        }
    }

    /**
     * A non-empty trimmed string argument of a validated input, else null.
     *
     * @param  array<string, mixed>  $input
     */
    public static function text(array $input, string $key): ?string
    {
        $value = $input[$key] ?? null;

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * The page number of a validated input: 1 when it is missing.
     *
     * @param  array<string, mixed>  $input
     */
    public static function pageNumber(array $input): int
    {
        $value = $input['page'] ?? null;

        return is_numeric($value) ? max(1, (int) $value) : 1;
    }
}
