<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\OAuth\McpConnection;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Knuckles\Scribe\Scribe;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

/**
 * Wires the REST API: who may hold a working token, and how fast it may be used.
 *
 * Sanctum already refuses an unknown, revoked or expired token. The callback
 * below is the single choke point that also refuses a token whose owner is not
 * an active Admin, so a Partner, a user without a role or a deactivated Admin
 * gets 401 even when a token row exists for them (a token created in tinker, or
 * kept from before a deactivation).
 */
final class ApiServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Sanctum::authenticateAccessTokensUsing(static function (PersonalAccessToken $token, bool $isValid): bool {
            $user = $token->tokenable;

            return $isValid && $user instanceof User && $user->isActiveAdmin();
        });

        // Reads and writes are separate buckets (D-16), and each API token and each OAuth connection of /mcp has its own. The limit is read
        // when the request arrives, so a changed config value applies at once. ThrottleRequests runs
        // after authentication, so the token is known; the IP address is only the fallback.
        RateLimiter::for('api-read', static fn (Request $request): Limit => Limit::perMinute((int) config('kokpit.api.rate_limit.read'))
            ->by(self::bucketKey($request)));
        RateLimiter::for('api-write', static fn (Request $request): Limit => Limit::perMinute((int) config('kokpit.api.rate_limit.write'))
            ->by(self::bucketKey($request)));

        // The docs are English, and Scribe appends one sentence per validation rule it can describe, taken from
        // the validation translations of the app locale. The Czech lines start with `:Attribute` (capital A),
        // which Scribe does not replace, so the page would show the raw placeholder. The locale is switched for
        // the generation command only; the answers of the API itself stay Czech.
        Scribe::bootstrap(static function (): void {
            app()->setLocale('en');
        });

        // The public documentation has no token, so its bucket is the client address (behind the balancer
        // the trusted-proxy configuration makes it the real one).
        RateLimiter::for('api-docs', static fn (Request $request): Limit => Limit::perMinute((int) config('kokpit.api.docs_rate_limit'))
            ->by((string) $request->ip()));
    }

    /**
     * The OAuth connection of an /mcp request (it outlives the hourly access token), else the id of the API token the
     * request authenticated with, else the client address.
     */
    private static function bucketKey(Request $request): string
    {
        $connection = McpConnection::of($request->user());

        if ($connection !== null) {
            return $connection->bucketKey();
        }

        $tokenId = $request->user()?->currentAccessToken()?->getKey();

        return is_scalar($tokenId) ? (string) $tokenId : (string) $request->ip();
    }
}
