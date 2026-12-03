<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * How far a cause of an incident is established (INC-02, D-01): a hypothesis, confirmed or ruled out.
 *
 * The values equal the `incident_causes_state_check` constraint of the causes table. The labels come from
 * `enums.cause_state.*` (plan 21-03).
 */
enum CauseState: string implements HasColor, HasLabel
{
    case Hypothesis = 'hypothesis';
    case Confirmed = 'confirmed';
    case RuledOut = 'ruled_out';

    public function getLabel(): string
    {
        return __('enums.cause_state.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Hypothesis => 'warning',
            self::Confirmed => 'danger',
            self::RuledOut => 'gray',
        };
    }
}
