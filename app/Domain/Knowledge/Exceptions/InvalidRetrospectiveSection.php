<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Exceptions;

use RuntimeException;

/**
 * A retrospective section cannot be composed into the one stored body (D-17): it holds a NUL byte (`nul`), a line equal
 * to one of the fixed section headings or another level-2 heading (`heading`), or a code fence that is never closed and
 * would swallow the headings that follow (`fence`). `section` is the key of the section to blame, one of
 * RetrospectiveSections::KEYS. Nothing was written; the screen keeps the typed texts. The message is fixed and never
 * carries any of the text.
 */
final class InvalidRetrospectiveSection extends RuntimeException
{
    public const string REASON_HEADING = 'heading';

    public const string REASON_FENCE = 'fence';

    public const string REASON_NUL = 'nul';

    public function __construct(
        public readonly string $section,
        public readonly string $reason,
    ) {
        parent::__construct('A retrospective section cannot be composed into one body.');
    }
}
