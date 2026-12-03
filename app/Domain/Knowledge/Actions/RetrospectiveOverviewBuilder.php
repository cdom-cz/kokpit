<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Actions;

use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\RetrospectiveTimeOverview;
use App\Domain\Projects\Models\Project;
use App\Domain\TimeTracking\Queries\TimeTotals;

/**
 * Writes the time-overview snapshot of a retrospective (RETRO-03, D-18).
 *
 * The figures are those of {@see TimeTotals::forProject()}, unchanged: worked time is every entry, billed time is
 * billable and billed, unbilled time is billable and not yet billed (a running entry and time held by a draft
 * included), non-billable time is the fourth figure so the numbers add up, and the estimate is the project estimate,
 * null while none is set. All of it is whole seconds and no rate, price or amount is formed here.
 *
 * Documented limitation (planning decision PD-2): a timer that is still running counts with its elapsed time up to
 * the instant of the computation, because TimeTotals counts it that way. The snapshot therefore shows its
 * computation time (`computed_at`) and the Refresh action recomputes it. There is deliberately no finished-only
 * variant.
 *
 * The one row of a retrospective is read with a row lock and updated, or created. The writer logs no activity, never
 * logs a figure and never touches the article, its versions or its edit time: the overview lives outside the body.
 * Callers authorise first (time entries are Admin-only rows) and call this inside their transaction.
 */
final class RetrospectiveOverviewBuilder
{
    public function write(KnowledgeArticle $retrospective, Project $project): RetrospectiveTimeOverview
    {
        $now = now();
        $totals = app(TimeTotals::class)->forProject($project, $now);

        $overview = RetrospectiveTimeOverview::query()
            ->where('retrospective_id', $retrospective->getKey())
            ->lockForUpdate()
            ->first() ?? new RetrospectiveTimeOverview;

        $overview->forceFill([
            'retrospective_id' => $retrospective->getKey(),
            'retrospective_kind' => ArticleKind::Retrospective->value,
            'worked_seconds' => $totals['worked'],
            'billed_seconds' => $totals['billed'],
            'unbilled_seconds' => $totals['unbilled'],
            'non_billable_seconds' => $totals['non_billable'],
            'estimate_seconds' => $totals['estimate'],
            'computed_at' => $now,
        ])->save();

        return $overview;
    }
}
