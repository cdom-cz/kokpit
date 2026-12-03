<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * The severity of an incident (D-04): SEV1 (the most serious) to SEV4.
 *
 * The values equal the `knowledge_articles_severity_check` constraint.
 */
enum IncidentSeverity: string implements HasColor, HasLabel
{
    case Sev1 = 'sev1';
    case Sev2 = 'sev2';
    case Sev3 = 'sev3';
    case Sev4 = 'sev4';

    public function getLabel(): string
    {
        return __('enums.incident_severity.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Sev1 => 'danger',
            self::Sev2 => 'warning',
            self::Sev3 => 'info',
            self::Sev4 => 'gray',
        };
    }
}
