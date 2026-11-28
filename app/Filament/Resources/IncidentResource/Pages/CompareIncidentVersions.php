<?php

declare(strict_types=1);

namespace App\Filament\Resources\IncidentResource\Pages;

use App\Filament\Resources\IncidentResource;
use App\Filament\Resources\KnowledgeArticleResource\Pages\CompareArticleVersions;

/**
 * The comparison of two versions of an incident: the reused article compare page under the incident resource (D-02, D-06).
 */
final class CompareIncidentVersions extends CompareArticleVersions
{
    protected static string $resource = IncidentResource::class;
}
