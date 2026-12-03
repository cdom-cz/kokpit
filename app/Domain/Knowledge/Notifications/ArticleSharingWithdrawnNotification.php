<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Notifications;

use App\Domain\Knowledge\Actions\SharingWithdrawal;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Notifications\Notification;

/**
 * The persistent bell entry an Admin gets when a write over MCP ends the sharing of an article (D-04, review WR-03). A
 * save on the panel says it on the screen (SharingWithdrawalNotification); an MCP write has no screen.
 *
 * Deliberately not queueable: KnowledgeNotifier sends it with notifyNow() inside the save transaction, so a rolled-back
 * save sends nothing (pattern of PartnerUploadedFilesNotification).
 *
 * The texts are fixed: the title, one reason line and the button. They name neither the client nor the title of the
 * article, so the notification carries no content of it; the button leads to the article.
 *
 * Database channel only.
 */
final class ArticleSharingWithdrawnNotification extends Notification
{
    /**
     * @param  SharingWithdrawal  $reason  why the sharing ended
     * @param  string  $url  the Admin view screen of the article
     */
    public function __construct(
        public readonly SharingWithdrawal $reason,
        public readonly string $url,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return FilamentNotification::make()
            ->title(trans()->string('knowledge.sharing.withdrawn_mcp_title'))
            ->body($this->reason->message())
            ->warning()
            ->persistent()
            ->icon(Heroicon::OutlinedEyeSlash)
            ->actions([
                Action::make('open')
                    ->label(trans()->string('knowledge.sharing.withdrawn_open'))
                    ->url($this->url),
            ])
            ->getDatabaseMessage();
    }
}
