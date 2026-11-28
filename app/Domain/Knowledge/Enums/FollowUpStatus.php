<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * The state of a follow-up of an incident (INC-05, D-01; planning decision PD-4): open, done or cancelled.
 *
 * The values equal the `incident_follow_ups_status_check` constraint of the follow-ups table. The labels come from
 * `enums.follow_up_status.*` (plan 21-03).
 */
enum FollowUpStatus: string implements HasColor, HasLabel
{
    case Open = 'open';
    case Done = 'done';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return __('enums.follow_up_status.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Open => 'warning',
            self::Done => 'success',
            self::Cancelled => 'gray',
        };
    }
}
