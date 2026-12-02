<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Crm;

use App\Domain\Identity\ApiAbility;
use App\Mcp\Support\KokpitTool;

/**
 * The tools of the crm:write ability (Phase 24, PD-24-1, D-22): the write side of the CRM.
 *
 * One registry per ability area. Every class listed here declares ABILITY as its required ability and WRITES as its
 * write flag. The list is filled by the CRM write plan and changes nothing else.
 */
final class CrmWriteTools
{
    public const ApiAbility ABILITY = ApiAbility::CrmWrite;

    public const bool WRITES = true;

    /**
     * @var list<class-string<KokpitTool>>
     */
    public const array CLASSES = [
        CreateTaskTool::class,
        UpdateTaskTool::class,
        AddTaskCommentTool::class,
    ];
}
