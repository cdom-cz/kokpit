<?php

declare(strict_types=1);

namespace App\Filament\Resources\IncidentResource\Pages;

use App\Filament\Resources\IncidentResource;
use App\Filament\Resources\KnowledgeArticleResource\Pages\EditKnowledgeArticle;

/**
 * The edit screen of the description of an incident: the reused article edit page under the incident resource. It
 * changes the title, the description and the classification only; the metadata is not part of the versioned save (PD-4).
 */
final class EditIncident extends EditKnowledgeArticle
{
    protected static string $resource = IncidentResource::class;
}
