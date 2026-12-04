<?php

declare(strict_types=1);

namespace App\Filament\Resources\KnowledgeArticleResource\Pages;

use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Filament\Resources\KnowledgeArticleResource;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Components\Attributes\Unexposed;
use Livewire\Attributes\Locked;

/**
 * The own screen of one article: the title as heading, the meta line and the body rendered by the one renderer.
 * The edit button comes first in the header, then the share switch, the AI copy action, the archive and restore buttons; an archived article has no edit button.
 * The screen carries the AI copy action, so every non-Admin is refused with 404 on every request (D-18, owner resolution of 2026-11-29); the incident, sub-page and retrospective screens inherit that.
 * On sensitive content that action first shows a warning; its confirm button opens a second modal, the preview, which the page resolves by copyMarkdownForAiConfirmedAction() (D-17 as amended 2026-12-03).
 */
class ViewKnowledgeArticle extends ViewRecord
{
    protected static string $resource = KnowledgeArticleResource::class;

    /**
     * The export text of sensitive content on its way from the confirm step to the preview. Only the confirm step sets
     * it, the preview fill consumes it in the same request, and the client can never write it.
     */
    #[Locked]
    public ?string $sensitiveExportMarkdown = null;

    /**
     * Every non-Admin is refused with 404 before the record is looked up, for every id: this page carries the AI copy
     * action, and D-18 (owner resolution of 2026-11-29) makes the whole export path answer 404, so a missing, an
     * unshared and a shared article cannot be told apart. The incident, sub-page and retrospective view screens inherit
     * this refusal and the one of hydrate().
     */
    public function mount(int|string $record): void
    {
        abort_unless(static::getResource()::canAccess(), 404);

        parent::mount($record);
    }

    /**
     * The same refusal on every Livewire request to this page (a refresh, an action mount such as the AI copy action,
     * any call), before Filament's resource-access hooks and the policy would answer 403 and before any action body
     * runs. The Livewire update endpoint is public, so a snapshot the Admin rendered can be replayed by anyone.
     */
    #[Unexposed]
    public function hydrate(): void
    {
        abort_unless(static::getResource()::canAccess(), 404);

        parent::hydrate();
    }

    public function getTitle(): string
    {
        $record = $this->getRecord();
        assert($record instanceof KnowledgeArticle);

        return $record->title;
    }

    /**
     * The preview of sensitive content after the confirmed warning. Filament resolves the action through this method on
     * all four view screens; it is not a header action.
     */
    public function copyMarkdownForAiConfirmedAction(): Action
    {
        return static::getResource()::copyMarkdownForAiConfirmedAction();
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            static::getResource()::editAction(EditAction::make())->color('primary'),
            static::getResource()::shareAction(),
            static::getResource()::stopSharingAction(),
            static::getResource()::copyMarkdownForAiAction(),
            static::getResource()::archiveAction(),
            static::getResource()::restoreAction(),
        ];
    }
}
