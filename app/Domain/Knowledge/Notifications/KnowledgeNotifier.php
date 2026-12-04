<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Notifications;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\RoleName;
use App\Domain\Knowledge\Actions\SharingWithdrawal;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Shared\Auth\PartnerContext;
use Illuminate\Database\Eloquent\Builder;

/**
 * Tells the Admin about knowledge events that happen without a screen: today only that a write over MCP ended the
 * sharing of an article.
 *
 * Recipients are the active Admin accounts and nobody else; a Partner is never told. The notification is sent with
 * notifyNow() so it commits or rolls back together with the save that triggered it.
 */
final class KnowledgeNotifier
{
    public function __construct(private readonly PartnerContext $context) {}

    /**
     * One bell per withdrawal to every active Admin, with the reason and a link to the article.
     */
    public function sharingWithdrawn(KnowledgeArticle $article, SharingWithdrawal $reason): void
    {
        $notification = new ArticleSharingWithdrawnNotification(
            $reason,
            route('filament.admin.resources.knowledge-articles.view', ['record' => $article->getKey()]),
        );

        foreach ($this->admins() as $admin) {
            $admin->notifyNow($notification);
        }
    }

    /**
     * The active Admin accounts, read as system (the query of DocumentNotifier, which is private to that module).
     *
     * @return list<User>
     */
    private function admins(): array
    {
        /** @var list<User> $admins */
        $admins = $this->context->runAsSystem(
            static fn (): array => User::query()
                ->whereNull('deactivated_at')
                ->whereHas('roles', static fn (Builder $roles) => $roles->where('name', RoleName::Admin->value))
                ->orderBy('created_at')
                ->orderBy('id')
                ->get()
                ->all(),
        );

        return $admins;
    }
}
