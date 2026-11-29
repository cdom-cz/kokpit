<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Policies;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Shared\Auth\KokpitPolicy;
use Illuminate\Database\Eloquent\Model;

/**
 * A Partner of a client may list knowledge articles and view a shared one of the own client (Phase 23, D-10). The
 * Admin is admitted by KokpitPolicy::before() for every ability.
 *
 * `view` re-asks the scoped query instead of copying the share rule: Livewire restores a model from its key without
 * global scopes, so an instance whose sharing was withdrawn after it was loaded must be refused here (PD-23-8). The
 * scope is the single source of the rule.
 *
 * `share` and `export` exist for the Admin and for the Partner matrix: they are false for every Partner (PD-23-6).
 * Create, update, delete, restore, forceDelete and replicate stay the inherited false.
 */
final class KnowledgeArticlePolicy extends KokpitPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Model $record): bool
    {
        return $record instanceof KnowledgeArticle
            && $user->client_id !== null
            && $record->client_id === $user->client_id
            && KnowledgeArticle::query()->whereKey($record->getKey())->exists();
    }

    public function share(User $user, Model $record): bool
    {
        return false;
    }

    public function export(User $user, Model $record): bool
    {
        return false;
    }
}
