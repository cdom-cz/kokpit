<?php

declare(strict_types=1);

namespace App\Filament\Resources\KnowledgeArticleResource\Pages;

use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Filament\Resources\KnowledgeArticleResource;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Components\Attributes\Unexposed;

/**
 * The own screen of one article: the title as heading, the meta line and the body rendered by the one renderer.
 * The edit button comes first in the header, then the share switch, the AI copy action, the archive and restore buttons; an archived article has no edit button.
 * The screen carries the AI copy action, so every non-Admin is refused with 404 on every request (D-18, owner resolution of 2026-11-29); the incident, sub-page and retrospective screens inherit that.
 */
class ViewKnowledgeArticle extends ViewRecord
{
    protected static string $resource = KnowledgeArticleResource::class;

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
