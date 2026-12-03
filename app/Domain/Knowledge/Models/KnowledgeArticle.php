<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Models;

use App\Domain\Audit\ActivitySource;
use App\Domain\Audit\ActivitySourceLabel;
use App\Domain\Audit\LoggedAttributes;
use App\Domain\Audit\LogsAllowlistedActivity;
use App\Domain\Clients\Models\Client;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Enums\IncidentPageType;
use App\Domain\Knowledge\Enums\IncidentSeverity;
use App\Domain\Knowledge\Enums\IncidentStatus;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\IsolatesPartners;
use App\Domain\Shared\Auth\PartnerIsolated;
use App\Domain\Shared\Models\KokpitModel;
use ArrayAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Tags\HasTags;

/**
 * A knowledge article of any kind (KB-01): a general article, an incident, an incident sub-page or a
 * retrospective. The row holds the title and the Markdown body of the current version; every version,
 * the current one included, is a full snapshot in `knowledge_article_versions` (D-11).
 *
 * A Partner reads exactly the shared articles of the own client and nothing else (Phase 23, D-05, D-09, D-10): shared,
 * of kind general, not sensitive, not archived, with a project only while that project is visible to the Partner, and
 * of a client that is not archived. `constrainForPartner()` is the one place of that rule; every Partner screen, route
 * and image read goes through it. `deleted_at` is checked explicitly, because the image controller reads articles with
 * `withTrashed()`, which removes only the SoftDeletes scope, and the project rule goes through the scoped Project query,
 * so the two rules cannot diverge. Archiving is the soft delete (KB-07); an article is never hard deleted.
 *
 * Only metadata is written to the activity log through the allowlist: the kind, the folder, the
 * client and project links, the share and sensitive flags and the version number. The title and the
 * body are never logged, because an article may hold anything an Admin pastes into it, including
 * what the secret guard only warns about.
 *
 * Phase 21 adds the incident metadata (number, time and zone, severity, status, affected system), the page type of an
 * incident sub-page and the kind of its parent. Only the number, the time, the zone, the severity, the status and the
 * page type are logged: the affected system is free text and stays out of the log like a title or a body.
 *
 * The article carries tags of the type `knowledge` (ORG-03). No tag name is ever written to the activity log:
 * tags are not in the allowlist, and the article row does not change when a tag is attached.
 *
 * Nothing is fillable: every content write is a `forceFill` inside the Knowledge Actions, so a
 * request can never change the body, the version number or the sharing by mass assignment.
 *
 * `MAX_TITLE_LENGTH` and `MAX_BODY_LENGTH` equal the literals of the database CHECK constraints.
 * `MAX_SEARCH_SECTION_LENGTH` equals the CHECK literal of the four search section columns and the `left()` cap of the
 * refresh function.
 *
 * The search columns (`search_vector` and the four row-section texts) are written only by the database, the vector as a
 * generated column and the sections by the triggers of the incident row tables, never by PHP. They are hidden from
 * serialisation, because they are derived copies of text that is already on the hub and its rows.
 *
 * @property string $id
 * @property ArticleKind $kind
 * @property string|null $parent_id
 * @property string $title
 * @property string $body_md
 * @property int $version_no
 * @property int $redaction_no
 * @property CarbonImmutable $edited_at
 * @property bool $sensitive
 * @property string|null $folder_id
 * @property string|null $client_id
 * @property string|null $project_id
 * @property bool $client_visible
 * @property int|null $incident_number
 * @property CarbonImmutable|null $occurred_at
 * @property string|null $occurred_timezone
 * @property IncidentSeverity|null $severity
 * @property IncidentStatus|null $incident_status
 * @property string|null $affected_system
 * @property IncidentPageType|null $page_type
 * @property string|null $parent_kind
 * @property string|null $search_vector
 * @property string|null $search_causes
 * @property string|null $search_timeline
 * @property string|null $search_actions
 * @property string|null $search_follow_ups
 * @property CarbonImmutable|null $deleted_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[LoggedAttributes([
    'kind',
    'folder_id',
    'client_id',
    'project_id',
    'client_visible',
    'sensitive',
    'version_no',
    'incident_number',
    'occurred_at',
    'occurred_timezone',
    'severity',
    'incident_status',
    'page_type',
])]
final class KnowledgeArticle extends KokpitModel implements PartnerIsolated
{
    use HasTags {
        detachTags as private detachTagsFromTrait;
    }
    use IsolatesPartners, LogsAllowlistedActivity, SoftDeletes;

    public const int MAX_TITLE_LENGTH = 200;

    public const int MAX_BODY_LENGTH = 100000;

    public const int MAX_SEARCH_SECTION_LENGTH = 50000;

    protected $table = 'knowledge_articles';

    /**
     * The search document is database-derived and never serialised.
     *
     * @var list<string>
     */
    protected $hidden = ['search_vector', 'search_causes', 'search_timeline', 'search_actions', 'search_follow_ups'];

    /**
     * The sharing withdrawal (D-04, PD-23-14): a stored shared row that becomes sensitive, or whose client link is
     * removed or changed, stops being shared in the same write. The hook flips `client_visible` before the UPDATE, so
     * the two CHECK constraints (a shared row needs a client, a sensitive row is never shared) stay the backstop and
     * are never the error path, and the activity row of the save logs the flag next to the change that caused it.
     *
     * A title or body written while an MCP request runs ends the sharing too (review WR-03): no Admin has read that
     * text, and the Partner would see it at once. The request is recognised by the execution context
     * ({@see ActivitySource}), never by an argument, so no tool can leave it out. A write on the panel keeps the
     * sharing (D-06).
     *
     * It covers every writer of an existing row: the four write branches of `SaveArticle::update()`, the incident
     * entry Actions that set `sensitive`, fixtures and future code. A new row is never touched, so a row written
     * shared in one insert stays shared. There is no kind branch: the trigger `knowledge_articles_kind_frozen` refuses
     * any change of kind (PD-23-1).
     */
    protected static function booted(): void
    {
        self::saving(static function (KnowledgeArticle $article): void {
            if (! $article->exists || ! $article->getOriginal('client_visible')) {
                return;
            }

            if ($article->sensitive || $article->isDirty('client_id') || self::isRewrittenOverMcp($article)) {
                $article->client_visible = false;
            }
        });
    }

    /**
     * Whether this write changes the title or the body while an MCP request runs.
     */
    private static function isRewrittenOverMcp(self $article): bool
    {
        return $article->isDirty(['title', 'body_md'])
            && app(ActivitySource::class)->current() === ActivitySourceLabel::Mcp;
    }

    /**
     * The Partner share rule (D-05, D-09, D-10, PD-23-2). Every column is qualified with the table name, because the
     * scope also runs inside subqueries (the image scope and the policy re-check).
     *
     * @param  Builder<covariant Model>  $query
     */
    public function constrainForPartner(Builder $query, string $clientId): void
    {
        $table = $this->getTable();

        $query
            ->where("{$table}.client_id", $clientId)
            ->where("{$table}.client_visible", true)
            ->where("{$table}.kind", ArticleKind::General->value)
            ->where("{$table}.sensitive", false)
            ->whereNull("{$table}.deleted_at")
            ->where(static fn (Builder $nested) => $nested
                ->whereNull("{$table}.project_id")
                ->orWhereIn("{$table}.project_id", Project::query()->select('projects.id')))
            ->whereExists(static fn ($sub) => $sub->selectRaw('1')
                ->from('clients')
                ->whereColumn('clients.id', "{$table}.client_id")
                ->whereNull('clients.deleted_at'));
    }

    /**
     * The package detaches every tag when a model is deleted. Archiving is a soft delete and keeps the
     * tags, so a restore brings them back (D-04); only a force delete detaches them.
     *
     * @param  array<mixed>|ArrayAccess<int|string, mixed>  $tags
     */
    public function detachTags(array|ArrayAccess $tags, ?string $type = null): static
    {
        if ($this->trashed() && ! $this->isForceDeleting()) {
            return $this;
        }

        return $this->detachTagsFromTrait($tags, $type);
    }

    /**
     * @return HasMany<KnowledgeArticleVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(KnowledgeArticleVersion::class, 'article_id')->orderBy('version_no');
    }

    /**
     * The images of this article, pending uploads excluded (a pending image has no article yet).
     *
     * @return HasMany<KnowledgeArticleImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(KnowledgeArticleImage::class, 'article_id');
    }

    /**
     * @return BelongsTo<KnowledgeFolder, $this>
     */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(KnowledgeFolder::class, 'folder_id');
    }

    /**
     * @return BelongsTo<KnowledgeArticle, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * The sub-pages of an incident hub (kind incident_page), archived ones excluded, in no particular order: the hub
     * orders them by IncidentPageType::sortOrder(). Empty for any other kind.
     *
     * @return HasMany<KnowledgeArticle, $this>
     */
    public function pages(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->where('kind', ArticleKind::IncidentPage->value);
    }

    /**
     * The causes of an incident hub, unordered: the table of the hub orders them (R-21-11-1). Empty for any other kind.
     *
     * @return HasMany<IncidentCause, $this>
     */
    public function causes(): HasMany
    {
        return $this->hasMany(IncidentCause::class, 'incident_id');
    }

    /**
     * The timeline entries of an incident hub, unordered.
     *
     * @return HasMany<IncidentTimelineEntry, $this>
     */
    public function timelineEntries(): HasMany
    {
        return $this->hasMany(IncidentTimelineEntry::class, 'incident_id');
    }

    /**
     * The actions taken on an incident hub, unordered.
     *
     * @return HasMany<IncidentAction, $this>
     */
    public function actionsTaken(): HasMany
    {
        return $this->hasMany(IncidentAction::class, 'incident_id');
    }

    /**
     * The follow-ups of an incident hub, unordered.
     *
     * @return HasMany<IncidentFollowUp, $this>
     */
    public function followUps(): HasMany
    {
        return $this->hasMany(IncidentFollowUp::class, 'incident_id');
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * The number of an incident as shown to the Admin, INC-0001 (D-07); null for any other kind. A number above 9999
     * prints five digits.
     */
    public function incidentReference(): ?string
    {
        return $this->incident_number === null ? null : sprintf('INC-%04d', $this->incident_number);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ArticleKind::class,
            'sensitive' => 'boolean',
            'client_visible' => 'boolean',
            'version_no' => 'integer',
            'redaction_no' => 'integer',
            'edited_at' => 'immutable_datetime',
            'incident_number' => 'integer',
            'occurred_at' => 'immutable_datetime',
            'severity' => IncidentSeverity::class,
            'incident_status' => IncidentStatus::class,
            'page_type' => IncidentPageType::class,
        ];
    }
}
