<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Exceptions;

use RuntimeException;

/**
 * An archived retrospective cannot be restored while another retrospective of the same project is live (D-15). Nothing
 * was restored. `liveRetrospectiveId` names the live one so the screen can offer to open it. The message is fixed and
 * carries no title or text.
 */
final class RetrospectiveAlreadyLive extends RuntimeException
{
    public function __construct(public readonly string $liveRetrospectiveId)
    {
        parent::__construct('The project already has a live retrospective.');
    }
}
