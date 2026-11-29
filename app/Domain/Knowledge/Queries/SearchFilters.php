<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Queries;

use App\Domain\Knowledge\Enums\ArticleKind;

/**
 * What the knowledge search page narrows its results by: the kinds, the knowledge tags, a folder with its subfolders,
 * a client and a project (SRCH-03; D-14, D-17). The shape is the one of ReportFilters.
 *
 * The values come from the URL and from Livewire properties, so every one is client-controlled and is validated here,
 * never trusted. `fromInput()` never throws and gives no message: anything that is not a valid value is left out, so
 * the page answers exactly as if the value had not been given and a forged id cannot tell whether a record exists
 * (D-17). The folder ids a query uses come from the folder tree, never from the input.
 */
final readonly class SearchFilters
{
    /**
     * @param  list<ArticleKind>  $kinds  in the order of ArticleKind::cases(), without duplicates
     */
    private function __construct(
        public array $kinds,
    ) {}

    public static function none(): self
    {
        return new self([]);
    }

    /**
     * The filters of the URL or of a Livewire request. Never throws.
     *
     * @param  array<array-key, mixed>  $input  keys kind, tag, folder, client, project
     */
    public static function fromInput(array $input): self
    {
        return new self(self::kinds($input['kind'] ?? null));
    }

    /**
     * Whether no filter is set.
     */
    public function isEmpty(): bool
    {
        return $this->kinds === [];
    }

    /**
     * Whether the Admin asked for the sub-pages of incidents: the lists without a query show them only then (PD-22-1).
     */
    public function listsSubPages(): bool
    {
        return in_array(ArticleKind::IncidentPage, $this->kinds, true);
    }

    /**
     * The values for the URL properties of the page: lists of strings and strings, nothing else.
     *
     * @return array{kind: list<string>}
     */
    public function toUrl(): array
    {
        return [
            'kind' => array_map(static fn (ArticleKind $kind): string => $kind->value, $this->kinds),
        ];
    }

    /**
     * A string or a list of strings, each one a kind; an unknown string or a nested array is dropped.
     *
     * @return list<ArticleKind>
     */
    private static function kinds(mixed $raw): array
    {
        $values = is_array($raw) ? $raw : [$raw];
        $wanted = [];

        foreach ($values as $value) {
            $kind = is_string($value) ? ArticleKind::tryFrom($value) : null;

            if ($kind !== null) {
                $wanted[$kind->value] = true;
            }
        }

        return array_values(array_filter(
            ArticleKind::cases(),
            static fn (ArticleKind $kind): bool => isset($wanted[$kind->value]),
        ));
    }
}
