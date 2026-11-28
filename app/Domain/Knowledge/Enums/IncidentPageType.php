<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * The type of an incident sub-page (D-08): six fixed types, many pages of one type allowed. The case order is the
 * display order of the hub (D-10).
 *
 * The values equal the `knowledge_articles_page_type_value_check` constraint.
 */
enum IncidentPageType: string implements HasLabel
{
    case Overview = 'overview';
    case Report = 'report';
    case Changes = 'changes';
    case Runbook = 'runbook';
    case Monitoring = 'monitoring';
    case Tasks = 'tasks';

    public function getLabel(): string
    {
        return __('enums.incident_page_type.'.$this->value);
    }

    /**
     * The position of the type in the hub, 1 to 6.
     */
    public function sortOrder(): int
    {
        return match ($this) {
            self::Overview => 1,
            self::Report => 2,
            self::Changes => 3,
            self::Runbook => 4,
            self::Monitoring => 5,
            self::Tasks => 6,
        };
    }

    /**
     * The types in display order.
     *
     * @return list<self>
     */
    public static function ordered(): array
    {
        return self::cases();
    }
}
