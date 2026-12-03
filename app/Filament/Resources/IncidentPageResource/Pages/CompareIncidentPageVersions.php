<?php

declare(strict_types=1);

namespace App\Filament\Resources\IncidentPageResource\Pages;

use App\Filament\Resources\IncidentPageResource;
use App\Filament\Resources\IncidentPageResource\Concerns\BelongsToIncidentHub;
use App\Filament\Resources\KnowledgeArticleResource\Pages\CompareArticleVersions;

/**
 * The comparison of two versions of an incident sub-page: the reused article compare page under the sub-page resource
 * (D-11).
 */
final class CompareIncidentPageVersions extends CompareArticleVersions
{
    use BelongsToIncidentHub;

    protected static string $resource = IncidentPageResource::class;
}
