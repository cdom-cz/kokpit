<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\Knowledge\Actions\SharingWithdrawal;
use Filament\Notifications\Notification;

/**
 * The one persistent warning of a save that ended the sharing of an article (D-04): the fixed title and exactly one
 * reason line. It names neither the client nor the title, so the notification carries no content of the article.
 */
final class SharingWithdrawalNotification
{
    /**
     * Sends the warning, or nothing when the save withdrew no sharing.
     */
    public static function send(?SharingWithdrawal $withdrawn): void
    {
        if ($withdrawn === null) {
            return;
        }

        Notification::make()
            ->warning()
            ->persistent()
            ->title(trans()->string('knowledge.sharing.withdrawn_title'))
            ->body($withdrawn->message())
            ->send();
    }
}
