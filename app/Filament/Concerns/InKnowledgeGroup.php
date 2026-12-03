<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use UnitEnum;

/**
 * Puts a resource into the navigation group "Znalosti", which sits after the ungrouped entries, after "Signal" and before "Správa".
 */
trait InKnowledgeGroup
{
    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('knowledge.navigation_group');
    }
}
