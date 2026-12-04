<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Actions;

use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Enums\IncidentPageType;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Sequences\SequenceAllocator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * The columns a kind of knowledge article carries besides the ones every article has (Phase 21; D-03, D-07, D-08, D-11,
 * D-15; PD-4). It is built only from typed objects (never from a request array) and handed to
 * {@see SaveArticle::createOfKind()}, so the one save path serves all four kinds.
 *
 * - `general()`: nothing extra.
 * - `incident($details)`: the incident metadata and, when resolved, the next number of the series `incident:all`.
 * - `incidentPage($hub, $type)`: the parent (an incident, anything else is a programming error), its kind and the
 *   page type. A sub-page carries no client and no project.
 * - `retrospective($project)`: the client and the project of the retrospective.
 *
 * `resolve()` is called by SaveArticle after every refusable step of the save (the secret guard, the field rules and
 * the image lock) and before the insert, inside the transaction the save opened, so a refused save consumes no
 * incident number and a rolled-back one gives its number back (SequenceAllocator holds its row lock to commit).
 * The number has to be known before the insert because the incident CHECK needs it in the inserted row.
 *
 * The classification rule per kind (`assertClassificationFor`): a general article takes any classification, an
 * incident takes client, project and tags but no folder (PD-4), and a sub-page or a retrospective takes none at all
 * (their links come from the kind, not from a form).
 *
 * `guardedTexts()` names the kind's own free texts (the affected system of an incident). SaveArticle scans them for
 * secrets before `resolve()`, so a refused create consumes no number (21 WR-02).
 */
final class ArticleKindColumns
{
    public const string INCIDENT_SEQUENCE = 'incident:all';

    /**
     * @param  array<string, mixed>  $columns  the kind's own columns, without the number
     */
    private function __construct(
        public readonly ArticleKind $kind,
        private readonly array $columns,
    ) {}

    public static function general(): self
    {
        return new self(ArticleKind::General, []);
    }

    public static function incident(IncidentDetails $details): self
    {
        return new self(ArticleKind::Incident, $details->columns());
    }

    /**
     * @throws InvalidArgumentException when the hub is not an incident
     */
    public static function incidentPage(KnowledgeArticle $hub, IncidentPageType $type): self
    {
        if ($hub->kind !== ArticleKind::Incident) {
            throw new InvalidArgumentException('The parent of an incident sub-page must be an incident.');
        }

        return new self(ArticleKind::IncidentPage, [
            'parent_id' => $hub->getKey(),
            'parent_kind' => ArticleKind::Incident->value,
            'page_type' => $type->value,
        ]);
    }

    public static function retrospective(Project $project): self
    {
        return new self(ArticleKind::Retrospective, [
            'client_id' => $project->client_id,
            'project_id' => $project->getKey(),
        ]);
    }

    /**
     * The free texts of this kind that the save must scan for secrets, by their field name.
     *
     * @return array<string, string|null>
     */
    public function guardedTexts(): array
    {
        if ($this->kind !== ArticleKind::Incident) {
            return [];
        }

        $system = $this->columns['affected_system'] ?? null;

        return ['affected_system' => is_string($system) ? $system : null];
    }

    /**
     * The columns to write besides `kind`. For an incident this allocates the next number, so it must run inside
     * the creating transaction (SequenceAllocator throws outside one) and exactly once per save.
     *
     * @return array<string, mixed>
     */
    public function resolve(): array
    {
        if ($this->kind !== ArticleKind::Incident) {
            return $this->columns;
        }

        return [
            ...$this->columns,
            'incident_number' => app(SequenceAllocator::class)->next(self::INCIDENT_SEQUENCE),
        ];
    }

    /**
     * @throws ValidationException an incident given a folder
     * @throws InvalidArgumentException a sub-page or a retrospective given any classification (no form offers it)
     */
    public static function assertClassificationFor(ArticleKind $kind, ?ArticleClassification $classification): void
    {
        if ($classification === null) {
            return;
        }

        match ($kind) {
            ArticleKind::General => null,
            ArticleKind::Incident => $classification->folderId === null
                ? null
                : throw ValidationException::withMessages(['folder_id' => __('knowledge.incidents.errors.folder_not_allowed')]),
            ArticleKind::IncidentPage, ArticleKind::Retrospective => throw new InvalidArgumentException('An incident sub-page or a retrospective takes no classification.'),
        };
    }
}
