<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;

/**
 * Sensitive content (a sensitive article or incident, or a sub-page of a sensitive incident) was asked for an AI export
 * by the default path (SEC-04, D-17 as amended 2026-12-03). The exporter refuses it instead of composing it; the one way
 * through is the opt-in of the confirmed panel action. It extends AuthorizationException, so an uncaught refusal renders
 * 403. Only the Admin can ever reach it: every other account is answered not found before the sensitivity is read
 * (D-18). The message is fixed and names no title and no id.
 */
final class SensitiveArticleNotExportable extends AuthorizationException
{
    public function __construct()
    {
        parent::__construct('Sensitive content is exported only after the Admin confirmed the warning.');
    }
}
