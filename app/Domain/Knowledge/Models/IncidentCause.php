<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Models;

use App\Domain\Knowledge\Enums\CauseState;
use App\Domain\Shared\Auth\DeniesPartners;
use App\Domain\Shared\Auth\PartnerIsolated;
use App\Domain\Shared\Models\KokpitModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One cause of an incident with its state: hypothesis, confirmed or ruled out (INC-02, D-01). The composite foreign key
 * `(incident_id, incident_kind)` ties the row to an article of kind incident and nothing else.
 *
 * Rows have no versions (D-02): the Actions of the hub (plans 21-08 and 21-10) edit and delete them in place and write
 * one content-free activity row on the hub. This is not a logging model and no row text is ever logged.
 *
 * Closed to Partners by DeniesPartners and the admin-only policy. Nothing is fillable: rows are written by `forceFill`
 * in the Actions only.
 *
 * @property string $id
 * @property string $incident_id
 * @property string $incident_kind
 * @property CauseState $state
 * @property string $text
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class IncidentCause extends KokpitModel implements PartnerIsolated
{
    use DeniesPartners;

    public const int MAX_TEXT_LENGTH = 2000;

    protected $table = 'incident_causes';

    /**
     * @return BelongsTo<KnowledgeArticle, $this>
     */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(KnowledgeArticle::class, 'incident_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'state' => CauseState::class,
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
