<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Actions;

use App\Domain\Knowledge\Models\KnowledgeArticle;

/**
 * The outcome of {@see CreateRetrospective}: the live retrospective of a project and whether this call made it
 * (`created`) or found it already there (`opened`). The screen shows a different notification for each (RETRO-01).
 */
final readonly class RetrospectiveResult
{
    private function __construct(
        public bool $created,
        public KnowledgeArticle $article,
    ) {}

    public static function created(KnowledgeArticle $article): self
    {
        return new self(true, $article);
    }

    public static function opened(KnowledgeArticle $article): self
    {
        return new self(false, $article);
    }
}
