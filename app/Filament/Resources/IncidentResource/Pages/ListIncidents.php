<?php

declare(strict_types=1);

namespace App\Filament\Resources\IncidentResource\Pages;

use App\Filament\Resources\IncidentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

/**
 * The list of the incidents. The header button opens the create screen (INC-01); the empty state of the table offers the
 * same action.
 */
final class ListIncidents extends ListRecords
{
    protected static string $resource = IncidentResource::class;

    /**
     * A Partner is refused with 403 before anything is read: the deny-all scope of the article would answer 404 or an
     * empty list first.
     */
    public function mount(): void
    {
        abort_unless(IncidentResource::canAccess(), 403);

        parent::mount();
    }

    public function getTitle(): string
    {
        return __('knowledge.incidents.navigation_label');
    }

    /**
     * @return array<CreateAction>
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('knowledge.incidents.actions.create'))
                ->icon(Heroicon::OutlinedPlus)
                ->url(fn (): string => IncidentResource::getUrl('create')),
        ];
    }
}
