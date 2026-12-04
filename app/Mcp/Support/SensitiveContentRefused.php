<?php

declare(strict_types=1);

namespace App\Mcp\Support;

use RuntimeException;

/**
 * A write reached sensitive content after the tool had resolved it (owner decision of 2026-12-03). {@see IncidentRows}
 * throws it when a hub turns sensitive between its resolution and the row lock; {@see ToolErrors} answers it with the
 * fixed sensitive text. The message is fixed and never carries a title or an id.
 */
final class SensitiveContentRefused extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Sensitive content is never read or written over MCP.');
    }
}
