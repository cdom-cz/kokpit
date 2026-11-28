<?php

declare(strict_types=1);

namespace App\Filament\Resources\IncidentResource\Pages;

use App\Filament\Resources\IncidentResource;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ListArticleVersions;

/**
 * The version history of an incident: the reused article versions page under the incident resource (D-02, D-06).
 */
final class ListIncidentVersions extends ListArticleVersions
{
    protected static string $resource = IncidentResource::class;
}
