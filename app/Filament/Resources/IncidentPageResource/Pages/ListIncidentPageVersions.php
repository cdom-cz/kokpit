<?php

declare(strict_types=1);

namespace App\Filament\Resources\IncidentPageResource\Pages;

use App\Filament\Resources\IncidentPageResource;
use App\Filament\Resources\IncidentPageResource\Concerns\BelongsToIncidentHub;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ListArticleVersions;

/**
 * The version history of an incident sub-page: the reused article versions page under the sub-page resource (D-11).
 */
final class ListIncidentPageVersions extends ListArticleVersions
{
    use BelongsToIncidentHub;

    protected static string $resource = IncidentPageResource::class;
}
