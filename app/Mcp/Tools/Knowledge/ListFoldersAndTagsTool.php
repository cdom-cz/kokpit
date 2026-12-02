<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Knowledge;

use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Queries\FolderTree;
use App\Domain\Knowledge\Queries\KnowledgeTagCounts;
use App\Mcp\Support\ArticleReader;
use App\Mcp\Support\KokpitTool;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * list_folders_and_tags (Phase 24, MCP-02, D-06, D-13, D-27): the whole folder tree and every knowledge tag, each with
 * a count, so a client can find the id of a folder or the spelling of a tag before it filters, files or tags an article.
 *
 * Both counts are computed over the visibility base of {@see ArticleReader}: a sensitive or archived article is not
 * counted, so no count reveals a hidden article. The panel's own folder counts are unchanged.
 */
#[Name('list_folders_and_tags')]
#[Description('List all knowledge folders (id, parent_id, name, path from the root, depth, and the number of visible articles in the folder and its subfolders) and all knowledge tags (id, name, number of visible articles). Use the ids as the folder and tag filters of search_knowledge and list_recent.')]
#[IsReadOnly(true)]
final class ListFoldersAndTagsTool extends KokpitTool
{
    public static function requiredAbility(): ApiAbility
    {
        return ApiAbility::KnowledgeRead;
    }

    public static function isWrite(): bool
    {
        return false;
    }

    protected function run(Request $request, User $actor): Response|ResponseFactory
    {
        $folders = array_map(static fn (array $node): array => [
            'id' => $node['id'],
            'parent_id' => $node['parentId'],
            'name' => $node['name'],
            'path' => $node['path'],
            'depth' => $node['depth'],
            'count' => $node['count'],
        ], FolderTree::loadCounting(ArticleReader::base())->nodes());

        return $this->result([
            'folders' => $folders,
            'tags' => KnowledgeTagCounts::for(ArticleReader::base()),
        ]);
    }
}
