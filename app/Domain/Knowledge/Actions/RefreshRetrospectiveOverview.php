<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Actions;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\RetrospectiveTimeOverview;
use App\Domain\Projects\Models\Project;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Recomputes the time overview of a retrospective (RETRO-03, D-18).
 *
 * The actor needs the `update` ability on the retrospective (the Admin only). Inside the transaction the
 * retrospective is re-read through the scoped query with a row lock, so an archived one is a not-found error. The
 * snapshot is rewritten by {@see RetrospectiveOverviewBuilder} for the project, archived or not, and one activity row,
 * event `retrospective_overview_refreshed`, with the actor as causer and no properties, records the step: no figure
 * is ever logged.
 *
 * A refresh makes no version, does not move the edit time and does not write the article: the overview is outside
 * the body.
 */
final class RefreshRetrospectiveOverview
{
    public function __construct(private readonly RetrospectiveOverviewBuilder $builder) {}

    /**
     * @throws AuthorizationException
     * @throws ModelNotFoundException an archived or unknown retrospective
     */
    public function handle(User $actor, KnowledgeArticle $retrospective): RetrospectiveTimeOverview
    {
        Gate::forUser($actor)->authorize('update', $retrospective);

        return DB::transaction(function () use ($actor, $retrospective): RetrospectiveTimeOverview {
            // The scoped query: an archived retrospective is a ModelNotFoundException.
            $locked = KnowledgeArticle::query()
                ->where('kind', ArticleKind::Retrospective->value)
                ->whereKey($retrospective->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $project = Project::query()->withTrashed()->findOrFail($locked->project_id);

            $overview = $this->builder->write($locked, $project);

            activity()
                ->useLog($locked->getMorphClass())
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('retrospective_overview_refreshed')
                ->log('retrospective_overview_refreshed');

            return $overview;
        });
    }
}
