<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Knowledge;

use App\Domain\Identity\ApiAbility;
use App\Mcp\Support\KokpitTool;

/**
 * The incident sub-page and retrospective write tools of the knowledge:write ability (Phase 24, PD-24-1, D-22).
 *
 * A separate registry from KnowledgeWriteTools and IncidentWriteTools so each plan of a wave owns one file. Every
 * class listed here declares ABILITY as its required ability and WRITES as its write flag.
 */
final class PageRetrospectiveWriteTools
{
    public const ApiAbility ABILITY = ApiAbility::KnowledgeWrite;

    public const bool WRITES = true;

    /**
     * @var list<class-string<KokpitTool>>
     */
    public const array CLASSES = [
        AddIncidentPageTool::class,
        OpenRetrospectiveTool::class,
    ];
}
