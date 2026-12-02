<?php

declare(strict_types=1);

namespace App\Filament\Partner\Resources\PartnerProjectResource\Pages;

use App\Domain\Projects\Models\Project;
use App\Filament\Concerns\ShowsCodeBreadcrumbs;
use App\Filament\Partner\Resources\PartnerProjectResource;
use Filament\Resources\Pages\ViewRecord;

final class ViewPartnerProject extends ViewRecord
{
    use ShowsCodeBreadcrumbs;

    protected static string $resource = PartnerProjectResource::class;

    protected function breadcrumbCode(): string
    {
        $project = $this->getRecord();

        return $project instanceof Project ? $project->key : '';
    }

    /**
     * The detail is read-only: no edit or delete action.
     *
     * @return array<never>
     */
    protected function getHeaderActions(): array
    {
        return [];
    }
}
