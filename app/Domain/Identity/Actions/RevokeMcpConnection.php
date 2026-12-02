<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\OAuthClient;
use App\Domain\Identity\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

/**
 * Disconnects one AI client from the signed-in Admin: revokes that Admin's access tokens, refresh tokens and
 * authorization codes of the client, so the next /mcp call is refused and the client has to be approved again.
 *
 * Only the actor's own rows are touched, checked here on the server. The client registration stays. Returns false when
 * nothing was left to revoke (also for an id that is no uuid), and writes one activity row only when something was.
 */
final class RevokeMcpConnection
{
    /**
     * @throws AuthorizationException
     */
    public function handle(User $actor, string $clientId): bool
    {
        if (! $actor->isActiveAdmin()) {
            throw new AuthorizationException;
        }

        // A key that is no uuid would reach the uuid column and raise a database error.
        if (! Str::isUuid($clientId)) {
            return false;
        }

        return DB::transaction(static function () use ($actor, $clientId): bool {
            // The lock makes a concurrent token issue for this client wait (its foreign key needs the row).
            $client = OAuthClient::query()->whereKey($clientId)->lockForUpdate()->first();

            if (! $client instanceof OAuthClient) {
                return false;
            }

            $accessTokens = Passport::token()->newQuery()->where('client_id', $clientId)->where('user_id', $actor->id);
            $accessTokenIds = (clone $accessTokens)->pluck('id')->all();

            // Each kind is counted: a live refresh token must be revoked even when its access token already is.
            $revoked = (clone $accessTokens)->where('revoked', false)->update(['revoked' => true]);
            $revoked += Passport::refreshToken()->newQuery()->whereIn('access_token_id', $accessTokenIds)->where('revoked', false)->update(['revoked' => true]);
            $revoked += Passport::authCode()->newQuery()->where('client_id', $clientId)->where('user_id', $actor->id)->where('revoked', false)->update(['revoked' => true]);

            if ($revoked === 0) {
                return false;
            }

            activity()
                ->useLog('mcp_connection')
                ->causedBy($actor)
                ->event('mcp_connection.revoked')
                ->withProperties(['client_id' => $clientId, 'client_name' => $client->name])
                ->log('mcp_connection.revoked');

            return true;
        });
    }
}
