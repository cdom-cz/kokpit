<?php

declare(strict_types=1);

namespace App\Filament\Resources\IncidentPageResource\Pages;

use App\Filament\Resources\IncidentPageResource;
use App\Filament\Resources\IncidentPageResource\Concerns\BelongsToIncidentHub;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ViewArticleVersion;

/**
 * One stored version of an incident sub-page: the reused article version page under the sub-page resource (D-11).
 */
final class ViewIncidentPageVersion extends ViewArticleVersion
{
    use BelongsToIncidentHub;

    protected static string $resource = IncidentPageResource::class;
}
