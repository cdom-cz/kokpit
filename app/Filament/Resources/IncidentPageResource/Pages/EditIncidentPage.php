<?php

declare(strict_types=1);

namespace App\Filament\Resources\IncidentPageResource\Pages;

use App\Domain\Knowledge\Actions\ArticleInput;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Filament\Resources\IncidentPageResource;
use App\Filament\Resources\IncidentPageResource\Concerns\BelongsToIncidentHub;
use App\Filament\Resources\KnowledgeArticleResource\Pages\EditKnowledgeArticle;

/**
 * The edit screen of an incident sub-page: the reused article edit page under the sub-page resource, saved only
 * through the one write path with the version the screen was opened with (versions, diff, restore, secret guard and
 * images are those of the article).
 *
 * A sub-page carries no folder, client, project or tags, so the two hooks of the reused page leave the classification
 * out: the form state holds the title, the body and the sensitive toggle, and the input carries no classification, which
 * the save path reads as "keep the stored one" (D-04).
 */
final class EditIncidentPage extends EditKnowledgeArticle
{
    use BelongsToIncidentHub;

    protected static string $resource = IncidentPageResource::class;

    /**
     * @return array<string, mixed>
     */
    protected function articleFormData(KnowledgeArticle $article): array
    {
        return [
            'title' => $article->title,
            'body' => $article->body_md,
            'sensitive' => $article->sensitive,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function articleInput(array $data): ArticleInput
    {
        $sensitive = (bool) ($data['sensitive'] ?? false);

        return ArticleInput::from(
            $data['title'] ?? null,
            $data['body'] ?? null,
            $sensitive,
            clearSensitive: $this->loadedSensitive && ! $sensitive,
        );
    }
}
