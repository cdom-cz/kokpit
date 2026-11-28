<?php

declare(strict_types=1);

namespace App\Filament\Resources\IncidentResource\Pages;

use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Filament\Resources\IncidentResource;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ViewKnowledgeArticle;

/**
 * The hub of one incident: the metadata block on top and the description below it. The edit, archive and restore buttons
 * and the Partner refusal are those of the reused article page; only the heading differs, it leads with the number.
 */
final class ViewIncident extends ViewKnowledgeArticle
{
    protected static string $resource = IncidentResource::class;

    public function getTitle(): string
    {
        $record = $this->getRecord();
        assert($record instanceof KnowledgeArticle);

        return $record->incidentReference().' · '.$record->title;
    }
}
