<?php

declare(strict_types=1);

namespace App\Mcp\Support;

use App\Domain\Knowledge\Actions\ArticleClassification;
use App\Domain\Knowledge\Actions\ArticleInput;
use Illuminate\Contracts\JsonSchema\JsonSchema;

/**
 * The one place that turns the arguments of an MCP write tool into the domain input of SaveArticle (Phase 24, D-11,
 * D-26, PD-24-9).
 *
 * It names the title, the body, the folder, the client and project links, the knowledge tag names and the request to
 * mark the article sensitive, and nothing else. The share flag of an article is never named here, so no argument can set
 * it, and the manual clear of the sensitive flag is always false, so no argument can clear it (D-11, D-14). A secret-guard
 * acknowledgment is not part of the input at all (D-15): the tool passes it to the Action as a constant false.
 *
 * The tag names are written as given to SaveArticle, which trims, de-duplicates and limits them; a tag name that does not
 * exist yet is created as a knowledge tag by the save.
 */
final class ArticleWriteInput
{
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
                ->description('true marks the article sensitive and hides it from this server; there is no way to clear the mark here.'),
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
                $validated['tags'] ?? [],
            ),
        );
    }
}
