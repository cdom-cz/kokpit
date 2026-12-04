<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Actions;

use App\Domain\Clients\Models\Client;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Projects\Models\Project;

/**
 * Why the Partner of the client cannot see an article that is, or is about to be, shared: the client is archived, or
 * the linked project is archived or not visible to the client. Sharing stays allowed in all three cases (the scope hides
 * the article, D-09), so the screens say the reason instead of claiming that the client reads it.
 *
 * The cases mirror the two conditions of `KnowledgeArticle::constrainForPartner()` that `ShareArticle::canBeShared()`
 * does not check; change them together. The other conditions are either part of eligibility or shown on the screen on
 * their own (the archived article). It is meant for Admin screens only: it reads clients and projects through the scoped
 * queries, which answer a Partner differently.
 */
enum SharingHiddenReason: string
{
    case ClientArchived = 'client_archived';
    case ProjectArchived = 'project_archived';
    case ProjectHidden = 'project_hidden';

    /**
     * The first reason that hides the article from the Partner, the client before the project, or null when neither
     * the client nor the project hides it (also for an article without a client, which cannot be shared at all).
     */
    public static function of(KnowledgeArticle $article): ?self
    {
        if ($article->client_id === null) {
            return null;
        }

        if (Client::query()->whereKey($article->client_id)->doesntExist()) {
            return self::ClientArchived;
        }

        if ($article->project_id === null) {
            return null;
        }

        $project = Project::query()->withTrashed()->whereKey($article->project_id)->first(['id', 'client_visible', 'deleted_at']);

        if ($project?->trashed() === true) {
            return self::ProjectArchived;
        }

        return $project?->client_visible === true ? null : self::ProjectHidden;
    }

    /**
     * The reason as a Czech fragment that completes a sentence of the screens; it names neither the client nor the
     * project.
     */
    public function label(): string
    {
        return trans()->string('knowledge.sharing.hidden_reason.'.$this->value);
    }
}
