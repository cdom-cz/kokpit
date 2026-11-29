<?php

declare(strict_types=1);

namespace App\Filament\Resources\KnowledgeArticleResource\Pages;

use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Filament\Resources\KnowledgeArticleResource;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

/**
 * The own screen of one article: the title as heading, the meta line and the body rendered by the one renderer.
 * The edit button comes first in the header, then the share switch, the AI copy action, the archive and restore buttons; an archived article has no edit button.
 */
class ViewKnowledgeArticle extends ViewRecord
{
    protected static string $resource = KnowledgeArticleResource::class;

    /**
     * A Partner is refused with 403 before the record is looked up: the deny-all scope of the article would answer
     * 404 first.
     */
    public function mount(int|string $record): void
    {
        abort_unless(static::getResource()::canAccess(), 403);

        parent::mount($record);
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
