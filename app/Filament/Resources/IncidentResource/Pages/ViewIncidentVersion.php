<?php

declare(strict_types=1);

namespace App\Filament\Resources\IncidentResource\Pages;

use App\Filament\Resources\IncidentResource;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ViewArticleVersion;

/**
 * One stored version of an incident: the reused article version page under the incident resource (D-02, D-06).
 */
final class ViewIncidentVersion extends ViewArticleVersion
{
    protected static string $resource = IncidentResource::class;
}
