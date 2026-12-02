<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Knowledge;

use App\Domain\Identity\ApiAbility;
use App\Mcp\Support\KokpitTool;

/**
 * The tools of the knowledge:read ability (Phase 24, PD-24-1, D-22): the read side of the knowledge center.
 *
 * One registry per ability area replaces one route group per ability. Every class listed here declares ABILITY as its
 * required ability and WRITES as its write flag; a structural test of the server walks all registries and fails on a
 * tool registered under the wrong one. Later plans append their tool classes to CLASSES and change nothing else.
 */
final class KnowledgeReadTools
{
    public const ApiAbility ABILITY = ApiAbility::KnowledgeRead;

    public const bool WRITES = false;

    /**
     * @var list<class-string<KokpitTool>>
     */
    public const array CLASSES = [
        GetArticleTool::class,
        SearchKnowledgeTool::class,
        ListRecentTool::class,
        ListFoldersAndTagsTool::class,
    ];
}
