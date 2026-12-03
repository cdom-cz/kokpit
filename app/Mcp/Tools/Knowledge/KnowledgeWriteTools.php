<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Knowledge;

use App\Domain\Identity\ApiAbility;
use App\Mcp\Support\KokpitTool;

/**
 * The article and attachment write tools of the knowledge:write ability (Phase 24, PD-24-1, D-22).
 *
 * One registry per ability area; the incident and the page and retrospective write tools have their own registries
 * under the same ability, so each registry is owned by one plan per wave. Every class listed here declares ABILITY as
 * its required ability and WRITES as its write flag. The list is filled by the knowledge write plans and changes
 * nothing else.
 */
final class KnowledgeWriteTools
{
    public const ApiAbility ABILITY = ApiAbility::KnowledgeWrite;

    public const bool WRITES = true;

    /**
     * @var list<class-string<KokpitTool>>
     */
    public const array CLASSES = [
        CreateArticleTool::class,
        UpdateArticleTool::class,
        CreateTagTool::class,
    ];
}
