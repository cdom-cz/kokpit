<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Queries;

use App\Domain\Knowledge\Models\KnowledgeArticle;

/**
 * One row of the knowledge search result (SRCH-01). The article holds only the display columns of
 * {@see KnowledgeSearch::DISPLAY_COLUMNS}: never the body, the search vector or a row-section text. Only
 * KnowledgeSearch constructs it; later plans of the phase add the snippet fields.
 */
final readonly class SearchHit
{
    public function __construct(public KnowledgeArticle $article) {}
}
