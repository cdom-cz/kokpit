<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Actions;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Enums\IncidentPageType;
use App\Domain\Knowledge\Exceptions\ArticleWriteFailed;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Adds an empty sub-page of one of the six types to an active incident hub (INC-03; D-08, D-09; PD-4).
 *
 * The type must be a value of {@see IncidentPageType}; anything else is a field error on `type`. A null or blank title
 * becomes the label of the type (D-09), any other title goes through the same rules as every article title. There is
 * no template, no uniqueness per type (as many pages of one type as wanted, D-08) and no page is ever created on the
 * side: in particular, no Report is made automatically.
 *
 * Order: authorise `create` (the Admin only), validate the type, then in one transaction lock the hub row through the
 * scoped query of the incident kind and create the page through {@see SaveArticle::createOfKind()} with
 * {@see ArticleKindColumns::incidentPage()}. The hub lock is the first lock of the transaction, as in
 * UpdateIncidentDetails, so the hub-level Actions serialise per incident in one order and cannot deadlock. An archived
 * hub (PD-4: the archived hub is read-only), a general article or a sub-page given as the hub is a field error on
 * `type`. The page is created with an empty body as version 1 together with its version row, and the model's allowlist
 * records its kind and page type.
 *
 * A database failure surfaces only as ArticleWriteFailed with the SQLSTATE (SaveArticle).
 */
final class AddIncidentPage
{
    public function __construct(private readonly SaveArticle $save) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException a type that is no page type or a hub that is archived or no incident, a title that breaks the title rules
     * @throws ArticleWriteFailed
     */
    public function handle(User $actor, KnowledgeArticle $hub, mixed $type, mixed $title = null): KnowledgeArticle
    {
        Gate::forUser($actor)->authorize('create', KnowledgeArticle::class);

        $pageType = $type instanceof IncidentPageType ? $type : (is_string($type) ? IncidentPageType::tryFrom($type) : null);

        if ($pageType === null) {
            throw ValidationException::withMessages(['type' => __('knowledge.incident_pages.errors.type_invalid')]);
        }

        $input = ArticleInput::from(
            $title === null || (is_string($title) && trim($title) === '') ? $pageType->getLabel() : $title,
            '',
            false,
        );

        try {
            return DB::transaction(function () use ($actor, $hub, $pageType, $input): KnowledgeArticle {
                // The scoped query: an archived hub is a ModelNotFoundException, so is any kind but an incident.
                $locked = KnowledgeArticle::query()
                    ->where('kind', ArticleKind::Incident->value)
                    ->whereKey($hub->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                return $this->save->createOfKind($actor, ArticleKindColumns::incidentPage($locked, $pageType), $input)->article;
            });
        } catch (ModelNotFoundException) {
            throw ValidationException::withMessages(['type' => __('knowledge.incident_pages.errors.hub_archived')]);
        }
    }
}
