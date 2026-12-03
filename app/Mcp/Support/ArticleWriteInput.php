<?php

declare(strict_types=1);

namespace App\Mcp\Support;

use App\Domain\Knowledge\Actions\ArticleClassification;
use App\Domain\Knowledge\Actions\ArticleInput;
use App\Domain\Knowledge\Actions\CreateKnowledgeTag;
use App\Domain\Knowledge\Actions\IncidentDetails;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Enums\IncidentSeverity;
use App\Domain\Knowledge\Enums\IncidentStatus;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Support\RetrospectiveSections;
use App\Domain\Shared\Models\Tag;
use App\Domain\Shared\Tags\TagType;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * The one place that turns the arguments of an MCP write tool into the domain input of SaveArticle (Phase 24, D-11,
 * D-26, PD-24-9).
 *
 * It names the title, the body, the folder, the client and project links, the knowledge tag names and the request to
 * mark the article sensitive, and nothing else. The share flag of an article is never named here, so no argument can set
 * it, and the manual clear of the sensitive flag is always false, so no argument can clear it (D-11, D-14). A secret-guard
 * acknowledgment is not part of the input at all (D-15): the tool passes it to the Action as a constant false.
 *
 * The tag names are resolved to the stored spelling of an existing knowledge tag (ignoring case and diacritics) and then
 * written to SaveArticle, which trims, de-duplicates and limits them; a tag name that does not exist yet is created as a
 * knowledge tag by the save.
 */
final class ArticleWriteInput
{
    /**
     * The arguments that classify an article: the folder, the two links and the tags.
     */
    private const array CLASSIFICATION_KEYS = ['folder_id', 'client_id', 'project_id', 'tags'];

    /**
     * The arguments that change the metadata of an incident hub.
     */
    private const array INCIDENT_KEYS = ['occurred_at', 'occurred_timezone', 'severity', 'incident_status', 'affected_system'];

    /**
     * The JSON schema of the shared arguments, for the AI client; every description is English.
     *
     * @return array<string, mixed>
     */
    public static function schema(JsonSchema $schema, bool $withFolder): array
    {
        $arguments = [
            'title' => $schema->string()
                ->description('The title of the article, 1 to 200 characters.')
                ->required(),
            'body' => $schema->string()
                ->description('The article text as Markdown. May be empty. A text that looks like a secret (a key, a token, a password) is refused.'),
        ];

        if ($withFolder) {
            $arguments['folder_id'] = $schema->string()
                ->format('uuid')
                ->description('The UUID of the knowledge folder to file the article in. Omit for no folder.');
        }

        return [
            ...$arguments,
            'client_id' => $schema->string()
                ->format('uuid')
                ->description('The UUID of the client the article is about. Omit for no client.'),
            'project_id' => $schema->string()
                ->format('uuid')
                ->description('The UUID of a project of that client. Needs client_id.'),
            'tags' => $schema->array()
                ->items($schema->string()->max(ArticleClassification::MAX_TAG_LENGTH))
                ->max(ArticleClassification::MAX_TAGS)
                ->description('Knowledge tag names, at most 20 of at most 40 characters. A name that does not exist yet is created.'),
            'mark_sensitive' => $schema->boolean()
                ->description('true marks the article sensitive: this server then leaves it out of search and lists and refuses to read or change it; there is no way to clear the mark here.'),
        ];
    }

    /**
     * The validation rules of the shared arguments.
     *
     * @return array<string, list<string>>
     */
    public static function rules(bool $withFolder): array
    {
        $rules = [
            'title' => ['required', 'string'],
            'body' => ['nullable', 'string'],
        ];

        if ($withFolder) {
            $rules['folder_id'] = ['nullable', 'string'];
        }

        return [
            ...$rules,
            'client_id' => ['nullable', 'string'],
            'project_id' => ['nullable', 'string'],
            'tags' => ['nullable', 'array', 'max:'.ArticleClassification::MAX_TAGS],
            'tags.*' => ['string'],
            'mark_sensitive' => ['nullable', 'boolean'],
        ];
    }

    /**
     * The JSON schema of update_article, for the AI client; every description is English. A field that is omitted keeps
     * its stored value; for the three links, null removes the link, and for the tags null or an empty list removes all
     * tags (D-26).
     *
     * @return array<string, mixed>
     */
    public static function updateSchema(JsonSchema $schema): array
    {
        return [
            'article_id' => $schema->string()
                ->format('uuid')
                ->description('The UUID of the article to change, as returned by get_article, search_knowledge or list_recent.')
                ->required(),
            'base_version' => $schema->integer()
                ->min(1)
                ->description('The version returned by get_article. A newer stored version refuses the change: read the article again and retry.')
                ->required(),
            'base_redaction_no' => $schema->integer()
                ->min(0)
                ->description('The redaction_no returned by get_article. A redaction of the current version since then refuses the change.')
                ->required(),
            'title' => $schema->string()
                ->description('The new title, 1 to 200 characters. Omit to keep the title.'),
            'body' => $schema->string()
                ->description('The new article text as Markdown, replacing the whole text. Omit to keep it. Not accepted for a retrospective (use sections). A text that looks like a secret (a key, a token, a password) is refused.'),
            'sections' => $schema->object([
                'description' => $schema->string()->description('The section "Popis a výstup".'),
                'went_well' => $schema->string()->description('The section "Co se povedlo".'),
                'learned' => $schema->string()->description('The section "Co jsme se naučili".'),
                'do_better' => $schema->string()->description('The section "Co udělat lépe".'),
            ])->description('Only for a retrospective: the sections to replace; an omitted section keeps its text.'),
            'folder_id' => $schema->string()
                ->format('uuid')
                ->nullable()
                ->description('General articles only: the UUID of the knowledge folder; null removes the folder, omit keeps it.'),
            'client_id' => $schema->string()
                ->format('uuid')
                ->nullable()
                ->description('General articles and incidents only: the UUID of the client; null removes the client, omit keeps it.'),
            'project_id' => $schema->string()
                ->format('uuid')
                ->nullable()
                ->description('General articles and incidents only: the UUID of a project of the client; null removes the project, omit keeps it.'),
            'tags' => $schema->array()
                ->items($schema->string()->max(ArticleClassification::MAX_TAG_LENGTH))
                ->max(ArticleClassification::MAX_TAGS)
                ->nullable()
                ->description('General articles and incidents only: the complete list of knowledge tag names, at most 20 of at most 40 characters; null or an empty list removes all tags, omit keeps them. A name equal to an existing tag ignoring case and accents uses that tag.'),
            'mark_sensitive' => $schema->boolean()
                ->description('true marks the article sensitive: this server then leaves it out of search and lists and refuses to read or change it; there is no way to clear the mark here.'),
            'occurred_at' => $schema->string()
                ->description('Incident hubs only: when the incident happened, ISO-8601 with a UTC offset, for example 2026-03-01T09:30:00+01:00.'),
            'occurred_timezone' => $schema->string()
                ->description('Incident hubs only: the IANA time zone the time is shown in, for example Europe/Prague.'),
            'severity' => $schema->string()
                ->enum(array_column(IncidentSeverity::cases(), 'value'))
                ->description('Incident hubs only: the severity.'),
            'incident_status' => $schema->string()
                ->enum(array_column(IncidentStatus::cases(), 'value'))
                ->description('Incident hubs only: the status.'),
            'affected_system' => $schema->string()
                ->description('Incident hubs only: the affected system, 1 to 200 characters.'),
        ];
    }

    /**
     * The validation rules of update_article.
     *
     * @return array<string, list<string>>
     */
    public static function updateRules(): array
    {
        return [
            'article_id' => ['required', 'string'],
            'base_version' => ['required', 'integer', 'min:1'],
            'base_redaction_no' => ['required', 'integer', 'min:0'],
            'title' => ['nullable', 'string'],
            'body' => ['nullable', 'string'],
            'sections' => ['nullable', 'array'],
            'sections.description' => ['nullable', 'string'],
            'sections.went_well' => ['nullable', 'string'],
            'sections.learned' => ['nullable', 'string'],
            'sections.do_better' => ['nullable', 'string'],
            'folder_id' => ['nullable', 'string'],
            'client_id' => ['nullable', 'string'],
            'project_id' => ['nullable', 'string'],
            'tags' => ['nullable', 'array', 'max:'.ArticleClassification::MAX_TAGS],
            'tags.*' => ['string'],
            'mark_sensitive' => ['nullable', 'boolean'],
            'occurred_at' => ['nullable', 'string', 'date_format:Y-m-d\TH:i:sP'],
            'occurred_timezone' => ['nullable', 'string'],
            'severity' => ['nullable', 'string', 'in:'.implode(',', array_column(IncidentSeverity::cases(), 'value'))],
            'incident_status' => ['nullable', 'string', 'in:'.implode(',', array_column(IncidentStatus::cases(), 'value'))],
            'affected_system' => ['nullable', 'string'],
        ];
    }

    /**
     * The input of an update of the stored article, from arguments validated with {@see self::updateRules()}. An
     * omitted field keeps the stored value; the manual clear of the sensitive flag is always false and the share flag is
     * never named (D-11). The classification is null (SaveArticle keeps the stored one) unless a link or the tags are
     * given; a given tags key with null or an empty list removes all tags, an omitted one keeps them.
     *
     * @param  array<string, mixed>  $validated
     */
    public static function forUpdate(KnowledgeArticle $stored, array $validated): ArticleInput
    {
        self::assertKindAllows($stored->kind, $validated);

        return ArticleInput::from(
            $validated['title'] ?? $stored->title,
            self::bodyForUpdate($stored, $validated),
            filter_var($validated['mark_sensitive'] ?? false, FILTER_VALIDATE_BOOLEAN),
            false,
            self::classificationForUpdate($stored, $validated),
        );
    }

    /**
     * The metadata of an incident hub with every given field applied over the stored one, or null when the article is no
     * incident hub or no hub field is given. The time is read with its offset and stored in UTC.
     *
     * @param  array<string, mixed>  $validated
     *
     * @throws ValidationException a field error of the incident metadata
     */
    public static function incidentDetails(KnowledgeArticle $hub, array $validated): ?IncidentDetails
    {
        if ($hub->kind !== ArticleKind::Incident || ! self::anyGiven($validated, self::INCIDENT_KEYS)) {
            return null;
        }

        $occurredAt = $validated['occurred_at'] ?? null;

        return IncidentDetails::from(
            is_string($occurredAt) ? CarbonImmutable::parse($occurredAt)->utc() : $hub->occurred_at,
            $validated['occurred_timezone'] ?? $hub->occurred_timezone,
            $validated['severity'] ?? $hub->severity,
            $validated['incident_status'] ?? $hub->incident_status,
            $validated['affected_system'] ?? $hub->affected_system,
        );
    }

    /**
     * The rules of each kind, by the stored kind and never by an argument (D-09, PD-24-9, PD-24-10): a sub-page or a
     * retrospective takes no classification, a retrospective is changed by sections and not by its body, the sections
     * belong to a retrospective and the incident fields to an incident hub. A null value counts as not given.
     *
     * @param  array<string, mixed>  $validated
     *
     * @throws ValidationException
     */
    private static function assertKindAllows(ArticleKind $kind, array $validated): void
    {
        if (($kind === ArticleKind::IncidentPage || $kind === ArticleKind::Retrospective) && self::anyGiven($validated, self::CLASSIFICATION_KEYS)) {
            throw ValidationException::withMessages(['classification' => __('mcp.errors.classification_not_allowed')]);
        }

        if ($kind === ArticleKind::Retrospective && self::anyGiven($validated, ['body'])) {
            throw ValidationException::withMessages(['body' => __('mcp.errors.retrospective_body_not_allowed')]);
        }

        if ($kind !== ArticleKind::Retrospective && self::givenSections($validated) !== []) {
            throw ValidationException::withMessages(['sections' => __('mcp.errors.sections_only_retrospective')]);
        }

        if ($kind !== ArticleKind::Incident && self::anyGiven($validated, self::INCIDENT_KEYS)) {
            throw ValidationException::withMessages(['incident' => __('mcp.errors.incident_fields_not_allowed')]);
        }
    }

    /**
     * The body of an update: the given text, the stored one, or for a retrospective the four sections composed with the
     * given ones laid over the stored ones (a retrospective without a given section keeps its stored body as it is).
     *
     * @param  array<string, mixed>  $validated
     */
    private static function bodyForUpdate(KnowledgeArticle $stored, array $validated): string
    {
        if ($stored->kind === ArticleKind::Retrospective) {
            $sections = self::givenSections($validated);

            return $sections === []
                ? $stored->body_md
                : RetrospectiveSections::compose(array_merge(RetrospectiveSections::parse($stored->body_md), $sections));
        }

        $body = $validated['body'] ?? null;

        return is_string($body) ? $body : $stored->body_md;
    }

    /**
     * The sections of a retrospective that were given (a null section is not given).
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, string>
     */
    private static function givenSections(array $validated): array
    {
        $sections = $validated['sections'] ?? null;

        if (! is_array($sections)) {
            return [];
        }

        $given = [];

        foreach (RetrospectiveSections::KEYS as $key) {
            if (isset($sections[$key]) && is_string($sections[$key])) {
                $given[$key] = $sections[$key];
            }
        }

        return $given;
    }

    /**
     * Whether any of the keys is given with a value other than null.
     *
     * @param  array<string, mixed>  $validated
     * @param  list<string>  $keys
     */
    private static function anyGiven(array $validated, array $keys): bool
    {
        foreach ($keys as $key) {
            if (($validated[$key] ?? null) !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * The classification of an update, or null when SaveArticle keeps the stored one. A link or the tags that are present
     * in the arguments decide, null removing the link and null or an empty list removing all tags; an absent key keeps
     * the stored value (D-26, PD-24-9, PD-24-10). A sub-page and a retrospective take none, so a null sent to them is
     * ignored.
     *
     * @param  array<string, mixed>  $validated
     */
    private static function classificationForUpdate(KnowledgeArticle $stored, array $validated): ?ArticleClassification
    {
        // A sub-page and a retrospective take none (a null link sent to them is ignored, a given one was refused above).
        if ($stored->kind === ArticleKind::IncidentPage || $stored->kind === ArticleKind::Retrospective) {
            return null;
        }

        if (array_intersect(self::CLASSIFICATION_KEYS, array_keys($validated)) === []) {
            return null;
        }

        // A present tags key decides: a list gives its names and null the empty list, as the three links clear on null;
        // an absent key keeps the stored tags (D-26, PD-24-10).
        $tags = array_key_exists('tags', $validated)
            ? CreateKnowledgeTag::canonicalNames(is_array($validated['tags']) ? array_values(array_filter($validated['tags'], is_string(...))) : [])
            : $stored->tagsWithType(TagType::Knowledge->value)->map(static fn (Model $tag): string => (string) $tag->getAttribute('name'))->values()->all();

        return ArticleClassification::from(
            array_key_exists('folder_id', $validated) ? $validated['folder_id'] : $stored->folder_id,
            array_key_exists('client_id', $validated) ? $validated['client_id'] : $stored->client_id,
            array_key_exists('project_id', $validated) ? $validated['project_id'] : $stored->project_id,
            $tags,
        );
    }

    /**
     * The given tag names resolved to the stored spelling of the existing knowledge tags (ignoring case and diacritics),
     * so an attach never creates a variant of a tag that exists (D-26, PD-24-9). Anything that is not a list of strings
     * is left to the classification to refuse.
     */
    private static function canonicalTags(mixed $tags): mixed
    {
        if (! is_array($tags)) {
            return $tags;
        }

        $names = [];

        foreach ($tags as $tag) {
            if (! is_string($tag)) {
                return $tags;
            }

            $names[] = $tag;
        }

        return CreateKnowledgeTag::canonicalNames($names);
    }

    /**
     * The input of a create, from arguments validated with {@see self::rules()}.
     *
     * @param  array<string, mixed>  $validated
     */
    public static function forCreate(array $validated, bool $withFolder): ArticleInput
    {
        return ArticleInput::from(
            $validated['title'],
            $validated['body'] ?? '',
            filter_var($validated['mark_sensitive'] ?? false, FILTER_VALIDATE_BOOLEAN),
            false,
            ArticleClassification::from(
                $withFolder ? ($validated['folder_id'] ?? null) : null,
                $validated['client_id'] ?? null,
                $validated['project_id'] ?? null,
                self::canonicalTags($validated['tags'] ?? []),
            ),
        );
    }
}
