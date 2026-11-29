<?php

declare(strict_types=1);

namespace App\Filament\Resources\RetrospectiveResource\Pages;

use App\Domain\Knowledge\Actions\RetrospectiveOverviewBuilder;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\RetrospectiveTimeOverview;
use App\Domain\Projects\Models\Project;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ViewKnowledgeArticle;
use App\Filament\Resources\RetrospectiveResource;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The own screen of one retrospective: the meta line, the time overview with its Refresh action and the composed body
 * (RETRO-01, RETRO-03; D-17, D-18). The header has the edit, archive and restore buttons. The Partner refusal is that
 * of the reused article page.
 */
final class ViewRetrospective extends ViewKnowledgeArticle
{
    protected static string $resource = RetrospectiveResource::class;

    /**
     * After the access check: a live retrospective without a stored overview gets one now, so the overview is computed
     * on the first open (D-18). Creation writes it too; this only heals a row that is missing.
     */
    public function mount(int|string $record): void
    {
        parent::mount($record);

        $retrospective = $this->getRecord();

        if (! $retrospective instanceof KnowledgeArticle || $retrospective->trashed() || $retrospective->project_id === null) {
            return;
        }

        if (RetrospectiveTimeOverview::query()->where('retrospective_id', $retrospective->getKey())->exists()) {
            return;
        }

        $project = Project::query()->withTrashed()->find($retrospective->project_id);

        if (! $project instanceof Project) {
            return;
        }

        try {
            DB::transaction(static fn () => app(RetrospectiveOverviewBuilder::class)->write($retrospective, $project));
        } catch (UniqueConstraintViolationException) {
            // Another request wrote the same row first; the screen shows that one.
        }
    }

    /**
     * Edit first, then the AI copy action, then archive and restore (R-21-12-3, R-21-15-4, R-23-07-5). An archived retrospective has no edit button.
     *
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            RetrospectiveResource::editAction(EditAction::make())->color('primary'),
            RetrospectiveResource::copyMarkdownForAiAction(),
            RetrospectiveResource::archiveAction(),
            RetrospectiveResource::restoreAction(),
        ];
    }
}
