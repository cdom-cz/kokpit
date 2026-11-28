<?php

declare(strict_types=1);

namespace App\Filament\Resources\RetrospectiveResource\Pages;

use App\Filament\Resources\KnowledgeArticleResource\Pages\ListArticleVersions;
use App\Filament\Resources\RetrospectiveResource;

/**
 * The version history of a retrospective: the reused article versions page under the retrospective resource (D-17).
 */
final class ListRetrospectiveVersions extends ListArticleVersions
{
    protected static string $resource = RetrospectiveResource::class;
}
