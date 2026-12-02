<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Knowledge;

use App\Domain\Identity\ApiAbility;
use App\Mcp\Support\KokpitTool;

/**
 * The incident write tools of the knowledge:write ability (Phase 24, PD-24-1, D-22).
 *
 * A separate registry from KnowledgeWriteTools so the incident plan and the article plan never edit the same file in
 * one wave. Every class listed here declares ABILITY as its required ability and WRITES as its write flag.
 */
final class IncidentWriteTools
{
    public const ApiAbility ABILITY = ApiAbility::KnowledgeWrite;

    public const bool WRITES = true;

    /**
     * @var list<class-string<KokpitTool>>
     */
    public const array CLASSES = [
        CreateIncidentTool::class,
        AddIncidentRowTool::class,
        UpdateIncidentRowTool::class,
        RemoveIncidentRowTool::class,
    ];
}
