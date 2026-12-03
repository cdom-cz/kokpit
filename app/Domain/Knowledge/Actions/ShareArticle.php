<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Actions;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Exceptions\SharingNotAllowed;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Shares a general article with the client it is linked to (SHARE-01, D-01, D-02): the Partner of that client reads it
 * as it is now and after every later edit, with no approval step.
 *
 * The actor needs the `share` ability on the article (the Admin only, PD-23-6). Inside the transaction the article is
 * re-read through the scoped query with a row lock, so an archived article is a not-found error, and the eligibility is
 * checked again on the locked row: an article marked sensitive or stripped of its client between the render of the
 * dialog and the confirmation is refused with SharingNotAllowed and nothing is written (SEC-04). The save path locks the
 * same row, so a mark-sensitive save and a share can never both win; the database CHECK on `client_visible` and
 * `sensitive` stays the backstop for any other writer.
 *
 * Only the flag is written. The title, the body, `version_no` and `edited_at` are never touched, no version is made,
 * and neither the stale check nor the secret guard runs (those belong to SaveArticle). `client_visible` is in the
 * allowlist of the model, so the model itself writes the one metadata activity row; a row that is already shared is not
 * dirty, so sharing it again writes nothing.
 */
final class ShareArticle
{
    /**
     * The one eligibility rule of sharing: a live general article linked to a client and not marked sensitive. The
     * screen shows the action by it and the Action checks it again on the locked row.
     */
    public static function canBeShared(KnowledgeArticle $article): bool
    {
        return $article->kind === ArticleKind::General
            && $article->client_id !== null
            && ! $article->sensitive
            && ! $article->trashed();
    }

    /**
     * @throws AuthorizationException
     * @throws ModelNotFoundException an article that is archived or unknown
     * @throws SharingNotAllowed the locked article is not a general, non-sensitive article with a client link
     */
    public function handle(User $actor, KnowledgeArticle $article): KnowledgeArticle
    {
        Gate::forUser($actor)->authorize('share', $article);

        DB::transaction(function () use ($article): void {
            // The scoped query: an archived article is a ModelNotFoundException.
            $locked = KnowledgeArticle::query()->whereKey($article->getKey())->lockForUpdate()->firstOrFail();

            if (! self::canBeShared($locked)) {
                throw new SharingNotAllowed;
            }

            $locked->forceFill(['client_visible' => true])->save();
        });

        // The caller's instance shows the stored value, whatever it showed before.
        $article->refresh();

        return $article;
    }
}
