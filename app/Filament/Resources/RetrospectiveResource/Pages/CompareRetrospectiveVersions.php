<?php

declare(strict_types=1);

namespace App\Filament\Resources\RetrospectiveResource\Pages;

use App\Filament\Resources\KnowledgeArticleResource\Pages\CompareArticleVersions;
use App\Filament\Resources\RetrospectiveResource;

/**
 * The comparison of two versions of a retrospective: the reused article compare page under the retrospective resource
 * (D-17).
 */
final class CompareRetrospectiveVersions extends CompareArticleVersions
{
    protected static string $resource = RetrospectiveResource::class;
}
