<?php

declare(strict_types=1);

namespace App\Filament\Partner\Resources\PartnerKnowledgeResource\Pages;

use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Filament\Partner\Resources\PartnerKnowledgeResource;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/**
 * The read-only detail of one shared article: the title as heading, the meta line and the rendered body. Everything
 * that is not visible to the Partner answers the standard 404, on the page request and on every Livewire update.
 */
final class ViewPartnerKnowledge extends ViewRecord
{
    protected static string $resource = PartnerKnowledgeResource::class;

    public function getTitle(): string
    {
        $record = $this->getRecord();
        assert($record instanceof KnowledgeArticle);

        return $record->title;
    }

    /**
     * The title wraps fully, an unbroken string included, and is escaped.
     */
    public function getHeading(): string|Htmlable
    {
        return new HtmlString('<span style="overflow-wrap:anywhere">'.e($this->getTitle()).'</span>');
    }

    /**
     * The detail is read-only: no edit or archive action.
     *
     * @return array<never>
     */
    protected function getHeaderActions(): array
    {
        return [];
    }

    /**
     * Runs on mount and on every Livewire hydrate. The policy view re-asks the scoped query, so an article whose
     * sharing was withdrawn after the page was opened is refused with the same 404 as an unknown id (PD-23-7, PD-23-8).
     */
    protected function authorizeAccess(): void
    {
        abort_unless(self::getResource()::canView($this->getRecord()), 404);
    }

    /**
     * The infolist holds only View components, so no column of the record is copied into the Livewire snapshot.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [];
    }
}
