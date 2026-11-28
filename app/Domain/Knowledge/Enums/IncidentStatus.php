<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * The status of an incident (D-04): open, resolved or closed.
 *
 * The values equal the `knowledge_articles_incident_status_check` constraint.
 */
enum IncidentStatus: string implements HasColor, HasLabel
{
    case Open = 'open';
    case Resolved = 'resolved';
    case Closed = 'closed';

    public function getLabel(): string
    {
        return __('enums.incident_status.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Open => 'danger',
            self::Resolved => 'success',
            self::Closed => 'gray',
        };
    }
}
