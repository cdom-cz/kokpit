<?php

declare(strict_types=1);

namespace App\Filament\Resources\RetrospectiveResource\Pages;

use App\Filament\Resources\RetrospectiveResource;
use Filament\Resources\Pages\ListRecords;

/**
 * The list of the retrospectives of all projects. It has no create action: a retrospective is made by the button of
 * the project detail (D-16).
 */
final class ListRetrospectives extends ListRecords
{
    protected static string $resource = RetrospectiveResource::class;

    /**
     * A Partner is refused with 403 before anything is read: the deny-all scope of the article would answer 404 or an
     * empty list first.
     */
    public function mount(): void
    {
        abort_unless(RetrospectiveResource::canAccess(), 403);

        parent::mount();
    }

    public function getTitle(): string
    {
        return __('knowledge.retrospectives.navigation_label');
    }

    /**
     * @return array<never>
     */
    protected function getHeaderActions(): array
    {
        return [];
    }
}
