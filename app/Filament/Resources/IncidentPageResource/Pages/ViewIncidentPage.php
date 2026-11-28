<?php

declare(strict_types=1);

namespace App\Filament\Resources\IncidentPageResource\Pages;

use App\Filament\Resources\IncidentPageResource;
use App\Filament\Resources\IncidentPageResource\Concerns\BelongsToIncidentHub;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ViewKnowledgeArticle;

/**
 * The own screen of one incident sub-page: the reused article view page under the sub-page resource, with the
 * breadcrumb back to the hub (D-11). The edit, archive and restore buttons and the Partner refusal are those of the
 * reused page.
 */
final class ViewIncidentPage extends ViewKnowledgeArticle
{
    use BelongsToIncidentHub;

    protected static string $resource = IncidentPageResource::class;
}
