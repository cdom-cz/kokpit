<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Actions;

use App\Domain\Knowledge\Models\KnowledgeArticle;

/**
 * The result of a save: what happened, the stored article, whether this save marked it sensitive through the
 * acknowledgment of an ambiguous secret finding (true only on that path), and the sharing withdrawal this save caused,
 * or null when the article was not shared or stayed shared (D-04). The model hook does the withdrawal; this field only
 * reports it, so the screens can tell the Admin why.
 */
final readonly class SaveResult
{
    public function __construct(
        public SaveOutcome $outcome,
        public KnowledgeArticle $article,
        public bool $markedSensitive,
        public ?SharingWithdrawal $withdrawn = null,
    ) {}
}
