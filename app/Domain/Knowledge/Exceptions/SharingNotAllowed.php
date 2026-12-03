<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Exceptions;

use RuntimeException;

/**
 * The article no longer qualifies for client sharing (SHARE-01, SEC-04): on the locked row it is not a general
 * article, has no client link or is marked sensitive, whatever the screen showed when the Admin opened the dialog.
 * The message is fixed and names neither the title nor an id, so it is safe to log and to show.
 */
final class SharingNotAllowed extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The article no longer qualifies for client sharing.');
    }
}
