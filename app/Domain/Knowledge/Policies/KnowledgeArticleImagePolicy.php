<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Policies;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Models\KnowledgeArticleImage;
use App\Domain\Shared\Auth\KokpitPolicy;
use Illuminate\Database\Eloquent\Model;

/**
 * A Partner of a client may list images and view the image of a shared article of the own client (Phase 23, D-11).
 * The Admin is admitted by KokpitPolicy::before(); every other ability stays the inherited false.
 *
 * `view` re-asks the scoped query, which follows the article scope, so a pending image (no article) and an image whose
 * article is no longer visible are refused (PD-23-8).
 */
final class KnowledgeArticleImagePolicy extends KokpitPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Model $record): bool
    {
        return $record instanceof KnowledgeArticleImage
            && $record->article_id !== null
            && KnowledgeArticleImage::query()->whereKey($record->getKey())->exists();
    }
}
