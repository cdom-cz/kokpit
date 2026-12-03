<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Models;

use App\Domain\Shared\Auth\DeniesPartners;
use App\Domain\Shared\Auth\PartnerIsolated;
use App\Domain\Shared\Models\KokpitModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The stored snapshot of the time overview of a retrospective (RETRO-03, D-18): worked, billed, unbilled, non-billable
 * and estimated time in whole seconds, and the instant it was computed. One row per retrospective, tied to an article of
 * kind retrospective and nothing else by the composite foreign key `(retrospective_id, retrospective_kind)`. The four
 * sums add up (worked = billed + unbilled + non-billable) by a database CHECK, the invariant TimeTotals states.
 *
 * The table holds time figures only, so none of it can carry a rate or a price to a Partner or into a body. The snapshot
 * is written by the refresh Action of plan 21-10 and never logged.
 *
 * Closed to Partners by DeniesPartners and the admin-only policy. Nothing is fillable: rows are written by `forceFill`
 * in that Action only.
 *
 * @property string $id
 * @property string $retrospective_id
 * @property string $retrospective_kind
 * @property int $worked_seconds
 * @property int $billed_seconds
 * @property int $unbilled_seconds
 * @property int $non_billable_seconds
 * @property int|null $estimate_seconds
 * @property CarbonImmutable $computed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class RetrospectiveTimeOverview extends KokpitModel implements PartnerIsolated
{
    use DeniesPartners;

    protected $table = 'retrospective_time_overviews';

    /**
     * @return BelongsTo<KnowledgeArticle, $this>
     */
    public function retrospective(): BelongsTo
    {
        return $this->belongsTo(KnowledgeArticle::class, 'retrospective_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'worked_seconds' => 'integer',
            'billed_seconds' => 'integer',
            'unbilled_seconds' => 'integer',
            'non_billable_seconds' => 'integer',
            'estimate_seconds' => 'integer',
            'computed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
