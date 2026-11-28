<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Actions;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Support\RetrospectiveSections;
use App\Domain\Projects\Models\Project;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Opens the live retrospective of a project, or creates it (RETRO-01, RETRO-02, D-15, D-17).
 *
 * One project has at most one live retrospective. In one transaction the Action takes a per-project advisory lock,
 * reads the live retrospective (archived ones are out of the default scope) and returns it when there is one;
 * otherwise it creates exactly one with the four fixed sections as its body, one version and the first time-overview
 * snapshot (creation is the first open, D-18). The lock is the TaskBoard idiom (`pg_advisory_xact_lock`): the project
 * row is never locked FOR UPDATE, because that would block every time-entry insert of the project. Restoring an
 * archived retrospective takes the same lock ({@see lockKey()}), and the partial unique index of the table is the
 * backstop if some other writer skips it.
 *
 * A retrospective can be made for a finished project, but not for an archived project or one of an archived client.
 * The title is the Czech default title with the project as `KEY · name`, cut to the title limit of an article.
 * Admin only, like every Action of the knowledge module.
 */
final class CreateRetrospective
{
    public function __construct(
        private readonly SaveArticle $save,
        private readonly RetrospectiveOverviewBuilder $overview,
    ) {}

    /**
     * The advisory lock key of the retrospective of one project. Shared by creation and restore.
     */
    public static function lockKey(string $projectId): string
    {
        return 'retrospective:'.$projectId;
    }

    /**
     * @throws AuthorizationException
     * @throws ValidationException a project that is archived or belongs to an archived client (field `project`)
     */
    public function handle(User $actor, Project $project): RetrospectiveResult
    {
        Gate::forUser($actor)->authorize('create', KnowledgeArticle::class);

        return DB::transaction(function () use ($actor, $project): RetrospectiveResult {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', [self::lockKey((string) $project->getKey())]);

            $live = KnowledgeArticle::query()
                ->where('kind', ArticleKind::Retrospective->value)
                ->where('project_id', $project->getKey())
                ->first();

            if ($live !== null) {
                return RetrospectiveResult::opened($live);
            }

            $selectable = Project::query()->selectable()->whereKey($project->getKey())->first();

            if ($selectable === null) {
                throw ValidationException::withMessages(['project' => __('knowledge.retrospectives.errors.project_not_selectable')]);
            }

            $article = $this->save->createOfKind(
                $actor,
                ArticleKindColumns::retrospective($selectable),
                ArticleInput::from($this->title($selectable), RetrospectiveSections::compose([]), false),
            )->article;

            $this->overview->write($article, $selectable);

            return RetrospectiveResult::created($article);
        });
    }

    /**
     * The default title, `KEY · name` of the project inside the Czech pattern, cut to the title limit (multibyte-safe).
     */
    private function title(Project $project): string
    {
        $title = __('knowledge.retrospectives.default_title', ['project' => $project->key.' · '.$project->name]);

        return mb_substr($title, 0, KnowledgeArticle::MAX_TITLE_LENGTH);
    }
}
