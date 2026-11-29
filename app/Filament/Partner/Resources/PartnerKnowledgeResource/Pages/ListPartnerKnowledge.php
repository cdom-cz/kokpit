<?php

declare(strict_types=1);

namespace App\Filament\Partner\Resources\PartnerKnowledgeResource\Pages;

use App\Filament\Partner\Resources\PartnerKnowledgeResource;
use Filament\Resources\Pages\ListRecords;

/**
 * The flat, read-only list of the shared articles of the own client. The filters already live in the query string
 * (`ListRecords` keeps `tableFilters` under `filters`), so nothing is overridden for that (PD-23-10).
 */
final class ListPartnerKnowledge extends ListRecords
{
    protected static string $resource = PartnerKnowledgeResource::class;

    public function getTitle(): string
    {
        return __('knowledge.partner.plural_model_label');
    }

    /**
     * The list is read-only: no create action.
     *
     * @return array<never>
     */
    protected function getHeaderActions(): array
    {
        return [];
    }
}
