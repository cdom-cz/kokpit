<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Queries;

use App\Domain\Clients\Models\Client;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Models\Tag;
use App\Domain\Shared\Tags\TagType;
use Illuminate\Support\Str;

/**
 * What the knowledge search page narrows its results by: the kinds, the knowledge tags, a folder with its subfolders,
 * a client and a project (SRCH-03; D-14, D-17). The shape is the one of ReportFilters.
 *
 * The values come from the URL and from Livewire properties, so every one is client-controlled and is validated here,
 * never trusted: a kind is a known one, a tag is the UUID of an existing knowledge tag (at most MAX_TAGS), a folder is a
 * UUID the folder tree knows, a client is the UUID of an existing client and a project the UUID of an existing project
 * of that client when a client is set. `fromInput()` never throws and gives no message: anything else is left out, so
 * the page answers exactly as if the value had not been given and a forged id cannot tell whether a record exists
 * (D-17). The folder ids a query uses come from the folder tree (`folderIds`), never from the input.
 *
 * Archived clients and projects are valid: knowledge of past work is still found. The existence checks read the
 * Admin-only tag, client and project tables, so for anyone else they find nothing; the page refuses those callers
 * before that.
 */
final readonly class SearchFilters
{
    /**
     * The most tags one search is narrowed by (T-22-15): every tag adds a group to the query.
     */
    public const int MAX_TAGS = 20;

    /**
     * @param  list<ArticleKind>  $kinds  in the order of ArticleKind::cases(), without duplicates
     * @param  list<string>  $tagIds  ids of existing knowledge tags, every one of them required
     * @param  list<string>  $folderIds  the folder and every folder below it, from the folder tree; empty without a folder
     */
    private function __construct(
        public array $kinds,
        public array $tagIds,
        public ?string $folderId,
        public array $folderIds,
        public ?string $clientId,
        public ?string $projectId,
    ) {}

    public static function none(): self
    {
        return new self([], [], null, [], null, null);
    }

    /**
     * The filters of the URL or of a Livewire request. Never throws: an invalid value is left out.
     *
     * @param  array<array-key, mixed>  $input  keys kind, tag, folder, client, project
     */
    public static function fromInput(array $input): self
    {
        $folderId = null;
        $folderIds = [];
        $folder = self::uuid($input['folder'] ?? null);

        if ($folder !== null) {
            $tree = FolderTree::load();

            if ($tree->has($folder)) {
                $folderId = $folder;
                $folderIds = $tree->subtreeIds($folder);
            }
        }

        $clientId = self::existingClient($input['client'] ?? null);

        return new self(
            self::kinds($input['kind'] ?? null),
            self::tags($input['tag'] ?? null),
            $folderId,
            $folderIds,
            $clientId,
            self::existingProject($clientId, $input['project'] ?? null),
        );
    }

    /**
     * Whether no filter is set.
     */
    public function isEmpty(): bool
    {
        return $this->kinds === []
            && $this->tagIds === []
            && $this->folderId === null
            && $this->clientId === null
            && $this->projectId === null;
    }

    /**
     * Whether the Admin asked for the sub-pages of incidents: the lists without a query show them only then (PD-22-1).
     */
    public function listsSubPages(): bool
    {
        return in_array(ArticleKind::IncidentPage, $this->kinds, true);
    }

    /**
     * The values for the URL properties of the page and for the filter Selects: lists of strings and strings or null,
     * nothing else.
     *
     * @return array{kind: list<string>, tag: list<string>, folder: string|null, client: string|null, project: string|null}
     */
    public function toUrl(): array
    {
        return [
            'kind' => array_map(static fn (ArticleKind $kind): string => $kind->value, $this->kinds),
            'tag' => $this->tagIds,
            'folder' => $this->folderId,
            'client' => $this->clientId,
            'project' => $this->projectId,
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

    /**
     * The ids of existing knowledge tags among the values: UUID strings only, unique, the first MAX_TAGS of them, in
     * the order given. The id of a tag of another type (a client tag, say) is dropped like an unknown one.
     *
     * @return list<string>
     */
    private static function tags(mixed $raw): array
    {
        $values = is_array($raw) ? $raw : [$raw];
        $ids = [];

        foreach ($values as $value) {
            $id = self::uuid($value);

            if ($id !== null) {
                $ids[$id] = true;
            }
        }

        $ids = array_slice(array_keys($ids), 0, self::MAX_TAGS);

        if ($ids === []) {
            return [];
        }

        $existing = [];

        foreach (Tag::query()->where('type', TagType::Knowledge->value)->whereKey($ids)->pluck('id') as $id) {
            $existing[(string) $id] = true;
        }

        return array_values(array_filter($ids, static fn (string $id): bool => isset($existing[$id])));
    }

    /**
     * The id, in lower case, when the value is a string of the shape of a UUID; null for anything else (an array, a
     * number, free text).
     */
    private static function uuid(mixed $value): ?string
    {
        return is_string($value) && Str::isUuid($value) ? strtolower($value) : null;
    }

    /**
     * The id when it is the UUID of an existing client, archived ones included; null for anything else.
     */
    private static function existingClient(mixed $value): ?string
    {
        $id = self::uuid($value);

        if ($id === null) {
            return null;
        }

        return Client::query()->withTrashed()->whereKey($id)->exists() ? $id : null;
    }

    /**
     * The id when it is the UUID of an existing project, archived ones included, and of the client when there is one;
     * null for anything else. Without a client any existing project is valid.
     */
    private static function existingProject(?string $clientId, mixed $value): ?string
    {
        $id = self::uuid($value);

        if ($id === null) {
            return null;
        }

        $projects = Project::query()->withTrashed()->whereKey($id);

        if ($clientId !== null) {
            $projects->where('client_id', $clientId);
        }

        return $projects->exists() ? $id : null;
    }
}
