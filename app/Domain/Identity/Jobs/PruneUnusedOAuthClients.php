<?php

declare(strict_types=1);

namespace App\Domain\Identity\Jobs;

use App\Domain\Identity\Models\OAuthClient;
use App\Domain\Operations\Jobs\Idempotent;
use App\Domain\Operations\Jobs\KokpitJob;

/**
 * Deletes the OAuth client registrations nobody ever used: abandoned sign-ins and abusive dynamic registrations, which
 * anybody can create. Scheduled daily on one server.
 *
 * A registration is kept once an Admin approved it (approved_at), because passport:purge later removes its dead tokens
 * and codes while the client still holds its client id; and while it has any token or authorization code.
 */
#[Idempotent(how: 'deletes never approved clients without tokens and codes; a second run finds nothing to delete')]
final class PruneUnusedOAuthClients extends KokpitJob
{
    public function handle(): void
    {
        OAuthClient::query()
            ->whereNull('approved_at')
            ->where('created_at', '<', now()->subDay())
            ->whereDoesntHave('tokens')
            ->whereDoesntHave('authCodes')
            ->delete();
    }
}
