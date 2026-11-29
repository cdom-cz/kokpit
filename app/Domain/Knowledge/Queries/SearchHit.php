<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Queries;

use App\Domain\Knowledge\Models\KnowledgeArticle;
use Illuminate\Support\HtmlString;

/**
 * One row of the knowledge search result (SRCH-01). The article holds only the display columns of
 * {@see KnowledgeSearch::DISPLAY_COLUMNS}: never the body, the search vector or a row-section text. Only
 * KnowledgeSearch constructs it.
 *
 * The snippet is already escaped and highlighted by SearchSnippet (an empty one when the headline phase returned
 * nothing for the article). `matchedSection` is the key of the incident section the snippet was taken from (causes,
 * timeline, actions or follow_ups), or null when it comes from the body or the title. `cutStart` and `cutEnd` tell
 * whether the snippet was cut from a longer text at that side, so the view can print an ellipsis.
 */
final readonly class SearchHit
{
    public function __construct(
        public KnowledgeArticle $article,
        public HtmlString $snippet = new HtmlString(''),
        public ?string $matchedSection = null,
        public bool $cutStart = false,
        public bool $cutEnd = false,
    ) {}
}
