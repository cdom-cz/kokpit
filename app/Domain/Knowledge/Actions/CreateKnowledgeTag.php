<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Actions;

use App\Domain\Identity\Models\User;
use App\Domain\Shared\Database\AccentInsensitiveSearch;
use App\Domain\Shared\Models\Tag;
use App\Domain\Shared\Tags\TagType;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Creates a knowledge tag, or returns the one that already exists under the same name (Phase 24, MCP-04, D-25, D-26,
 * PD-24-8).
 *
 * Two names are the same tag when they are equal ignoring letter case and diacritics: `Škola`, `skola` and `ŠKOLA` are one
 * tag. The comparison runs in the database, through the function of {@see AccentInsensitiveSearch} on both sides, on the
 * name of the application locale, and only among tags of the knowledge type: a client, project or task tag of the same name is
 * a different tag and is never returned or created here. A name that is new is stored as typed (trimmed).
 *
 * The name is scanned for secrets by FieldSecretGuard after the length check and before the lookup (quick task
 * 261204-7sg, PD-B): any finding is a field error on `name` that names the rule and the line only, with no way to
 * acknowledge it. {@see self::canonicalNames()} only maps names and scans nothing.
 *
 * The lookup and the insert run in one transaction under an advisory lock on the normalised name, the idiom of
 * {@see CreateRetrospective}, so two parallel calls with variants of one name end with one tag. There is no unique index on
 * tags (the package has none), so the lock is the only guard of this path; the save of an article that creates a tag
 * itself stays without that lock and rare, as before. Creating a tag writes no activity row, like the panel (PD-24-8).
 *
 * {@see self::canonicalNames()} maps the tag names of an article save to the stored spelling of the existing tags, so
 * an attach never creates a variant of a tag that exists.
 */
final class CreateKnowledgeTag
{
    public function __construct(private readonly FieldSecretGuard $fieldGuard) {}

    /**
     * @return array{tag: Tag, created: bool}
     *
     * @throws AuthorizationException
     * @throws ValidationException field `name`: empty, longer than {@see ArticleClassification::MAX_TAG_LENGTH}, with a
     *                             NUL byte or with a secret finding
     */
    public function handle(User $actor, string $name): array
    {
        Gate::forUser($actor)->authorize('create', Tag::class);

        // Checked on the raw text: trim() strips a NUL at either end, which would hide it instead of refusing it.
        if (str_contains($name, "\0")) {
            throw self::invalidName();
        }

        $name = trim($name);

        if ($name === '' || mb_strlen($name) > ArticleClassification::MAX_TAG_LENGTH) {
            throw self::invalidName();
        }

        $this->fieldGuard->assertClean('name', [$name]);

        return DB::transaction(static function () use ($name): array {
            DB::select('select pg_advisory_xact_lock(hashtextextended('.AccentInsensitiveSearch::FUNCTION.'(?::text), 0))', [$name]);

            $existing = self::matching($name);

            if ($existing instanceof Tag) {
                return ['tag' => $existing, 'created' => false];
            }

            $tag = Tag::findOrCreate($name, TagType::Knowledge->value);

            if (! $tag instanceof Tag) {
                throw new RuntimeException('The knowledge tag could not be created.');
            }

            return ['tag' => $tag, 'created' => true];
        });
    }

    /**
     * The given tag names with every name that equals an existing knowledge tag (ignoring case and diacritics) replaced
     * by the stored spelling of that tag; any other name is kept as given. At most {@see ArticleClassification::MAX_TAGS}
     * names are looked up, one query each; a name that no save would accept (empty, too long, with a NUL byte) is kept
     * as given and left to the classification to refuse.
     *
     * @param  list<string>  $names
     * @return list<string>
     */
    public static function canonicalNames(array $names): array
    {
        $mapped = [];

        foreach ($names as $index => $name) {
            $mapped[] = $index < ArticleClassification::MAX_TAGS ? self::canonical($name) : $name;
        }

        return $mapped;
    }

    private static function canonical(string $name): string
    {
        $trimmed = trim($name);

        if ($trimmed === '' || str_contains($name, "\0") || mb_strlen($trimmed) > ArticleClassification::MAX_TAG_LENGTH) {
            return $name;
        }

        $tag = self::matching($trimmed);

        return $tag instanceof Tag ? (string) $tag->name : $name;
    }

    /**
     * The knowledge tag whose name equals the given one ignoring case and diacritics (the oldest by key when a
     * duplicate already exists), or null.
     */
    private static function matching(string $name): ?Tag
    {
        return Tag::query()
            ->where('tags.type', TagType::Knowledge->value)
            ->whereRaw(
                AccentInsensitiveSearch::FUNCTION.'(tags.name ->> ?::text) = '.AccentInsensitiveSearch::FUNCTION.'(?::text)',
                [app()->getLocale(), $name],
            )
            ->orderBy('tags.id')
            ->first();
    }

    private static function invalidName(): ValidationException
    {
        return ValidationException::withMessages(['name' => __('mcp.errors.tag_name_invalid')]);
    }
}
