<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Actions;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Ends the sharing of an article with its client (SHARE-01, D-01): the Partner stops seeing it at once, and the Admin
 * may share it again at any time.
 *
 * The actor needs the `share` ability on the article (the Admin only, PD-23-6). Inside the transaction the article is
 * re-read through the scoped query with a row lock, so an archived article is a not-found error. Stopping needs no
 * eligibility check: any live article may be taken back. Only the flag is written, so no version is made and the
 * title, body, `version_no` and `edited_at` stay; the model writes the one metadata activity row because
 * `client_visible` is in its allowlist. An article that is not shared is not dirty, so nothing is written.
 */
final class StopSharingArticle
{
    /**
     * @throws AuthorizationException
     * @throws ModelNotFoundException an article that is archived or unknown
     */
    public function handle(User $actor, KnowledgeArticle $article): KnowledgeArticle
    {
        Gate::forUser($actor)->authorize('share', $article);

        DB::transaction(function () use ($article): void {
            // The scoped query: an archived article is a ModelNotFoundException.
            $locked = KnowledgeArticle::query()->whereKey($article->getKey())->lockForUpdate()->firstOrFail();

            $locked->forceFill(['client_visible' => false])->save();
        });

        // The caller's instance shows the stored value, whatever it showed before.
        $article->refresh();

        return $article;
    }
}
