<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Exceptions;

use PDOException;
use RuntimeException;
use Throwable;

/**
 * A knowledge search failed. The message is fixed and carries the class of the original failure and its SQLSTATE only
 * (PD-22-10, T-22-14).
 *
 * The original exception is deliberately not accepted as the previous one: Laravel's query exception substitutes the
 * bound values (here the typed query and the LIKE patterns built from it) into its own message, and the log line
 * formatter appends the message of every previous exception to the logged line. Chaining the original would therefore
 * write what the Admin typed into the log and into an error report. The class and the SQLSTATE (five characters, no
 * content) are the diagnostic that remains.
 */
final class KnowledgeSearchFailed extends RuntimeException
{
    public static function from(Throwable $failure): self
    {
        $info = $failure instanceof PDOException ? $failure->errorInfo : null;
        $state = is_array($info) && is_string($info[0] ?? null) && preg_match('/^[0-9A-Z]{5}$/', $info[0]) === 1
            ? $info[0]
            : 'unknown';

        return new self('The knowledge search failed: '.get_debug_type($failure).' (SQLSTATE '.$state.')');
    }
}
