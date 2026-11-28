<?php

declare(strict_types=1);

namespace App\Filament\Resources\RetrospectiveResource\Pages;

use App\Filament\Resources\KnowledgeArticleResource\Pages\ViewArticleVersion;
use App\Filament\Resources\RetrospectiveResource;

/**
 * One stored version of a retrospective: the reused article version page under the retrospective resource (D-17).
 */
final class ViewRetrospectiveVersion extends ViewArticleVersion
{
    protected static string $resource = RetrospectiveResource::class;
}
