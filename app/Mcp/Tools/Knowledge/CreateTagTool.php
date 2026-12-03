<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Knowledge;

use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\ArticleClassification;
use App\Domain\Knowledge\Actions\CreateKnowledgeTag;
use App\Mcp\Support\KokpitTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * create_tag (Phase 24, MCP-04, D-25, PD-24-7, PD-24-8): creates a knowledge tag, or returns the existing one when a
 * knowledge tag with the same name ignoring case and diacritics exists ({@see CreateKnowledgeTag}).
 *
 * Only knowledge tags are created or returned, never a client, project or task tag, and there is no rename or delete.
 * The call is a get-or-create, so it needs no idempotency key: a repeated call returns the same tag with created false.
 * The tag is attached to an article with the tags argument of create_article or update_article.
 */
#[Name('create_tag')]
#[Description('Create a knowledge tag, or return the existing knowledge tag with the same name ignoring letter case and diacritics (created is then false). Attach tags to an article with the tags argument of create_article or update_article.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent(true)]
final class CreateTagTool extends KokpitTool
{
    public static function requiredAbility(): ApiAbility
    {
        return ApiAbility::KnowledgeWrite;
    }

    public static function isWrite(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()
                ->max(ArticleClassification::MAX_TAG_LENGTH)
                ->description('The tag name, 1 to 40 characters. An existing tag with the same name ignoring case and diacritics is returned instead of a new one.')
                ->required(),
        ];
    }

    protected function run(Request $request, User $actor): ResponseFactory
    {
        // An empty or missing name is refused by the Action with the tag name text, not by a generic field rule.
        $validated = $request->validate(['name' => ['nullable', 'string']]);

        $result = app(CreateKnowledgeTag::class)->handle($actor, $validated['name'] ?? '');

        return $this->result([
            'tag_id' => $result['tag']->getKey(),
            'name' => (string) $result['tag']->name,
            'created' => $result['created'],
        ]);
    }
}
