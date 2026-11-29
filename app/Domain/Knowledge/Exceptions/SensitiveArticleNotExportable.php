<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;

/**
 * A sensitive article was asked for an AI export (SEC-04, D-17). A sensitive article is left out of every export, so the
 * exporter refuses it instead of composing it. It extends AuthorizationException, so an uncaught refusal renders 403.
 * Only the Admin can ever reach it: every other account is answered not found before the sensitivity is read (D-18).
 * The message is fixed and names no title and no id.
 */
final class SensitiveArticleNotExportable extends AuthorizationException
{
    public function __construct()
    {
        parent::__construct('A sensitive article is never exported.');
    }
}
