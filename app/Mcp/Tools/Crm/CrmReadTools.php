<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Crm;

use App\Domain\Identity\ApiAbility;
use App\Mcp\Support\KokpitTool;

/**
 * The tools of the crm:read ability (Phase 24, PD-24-1, D-22): the read side of clients, projects and tasks.
 *
 * One registry per ability area. Every class listed here declares ABILITY as its required ability and WRITES as its
 * write flag. The list is filled by the CRM read plan and changes nothing else.
 */
final class CrmReadTools
{
    public const ApiAbility ABILITY = ApiAbility::CrmRead;

    public const bool WRITES = false;

    /**
     * @var list<class-string<KokpitTool>>
     */
    public const array CLASSES = [
        ListClientsTool::class,
        GetClientTool::class,
        ListProjectsTool::class,
        GetProjectTool::class,
        ListTasksTool::class,
        GetTaskTool::class,
    ];
}
