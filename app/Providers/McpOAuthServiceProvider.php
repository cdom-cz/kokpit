<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Identity\Auth\ActiveAdminUserProvider;
use App\Domain\Identity\Models\OAuthClient;
use App\Domain\Identity\Models\User;
use App\Http\Controllers\McpAuthorizationController;
use Carbon\CarbonInterval;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\Passport;

/**
 * Wires Laravel Passport as the OAuth 2.1 server of the one MCP endpoint (the REST API stays on Sanctum, see
 * ApiServiceProvider). The routes are in routes/ai.php.
 */
final class McpOAuthServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Only the routes the MCP sign-in needs are registered, each with Kokpit's own middleware (routes/ai.php).
        Passport::ignoreRoutes();
        Passport::$deviceCodeGrantEnabled = false;

        // Passport binds the guard for its own controller class only; the subclass of routes/ai.php needs it too.
        $this->app->when(McpAuthorizationController::class)
            ->needs(StatefulGuard::class)
            ->give(static fn (): mixed => Auth::guard((string) config('passport.guard')));
    }

    public function boot(): void
    {
        Passport::useClientModel(OAuthClient::class);

        // These two calls must stay here, not in a route file. Production runs `php artisan optimize`, a cached route
        // file never executes routes/ai.php, so Mcp::oauthRoutes() would never add the scope and every authorization
        // would fail with invalid_scope. The default scope gives a client that sends none the one scope there is.
        Passport::tokensCan([Registrar::OAUTH_SCOPE => 'Use the Kokpit MCP server']);
        Passport::setDefaultScope([Registrar::OAUTH_SCOPE]);

        // Passport's default access token lives a year. Refresh token rotation stays on, the Passport default.
        Passport::tokensExpireIn(CarbonInterval::minutes((int) config('kokpit.mcp.oauth.access_token_minutes')));
        Passport::refreshTokensExpireIn(CarbonInterval::days((int) config('kokpit.mcp.oauth.refresh_token_days')));

        Passport::authorizationView('oauth.authorize');

        Auth::provider('kokpit-active-admins', static fn (Application $app): ActiveAdminUserProvider => new ActiveAdminUserProvider($app->make('hash'), User::class));

        $this->registerRateLimiters();
    }

    /**
     * The anonymous OAuth endpoints, limited per client address (behind the balancer the trusted-proxy configuration
     * makes it the real one). The limits are read when the request arrives, so a changed config value applies at once.
     */
    private function registerRateLimiters(): void
    {
        $limit = static fn (string $key): int => (int) config('kokpit.mcp.oauth.rate_limit.'.$key);

        $answer = static fn (Request $request, array $headers): JsonResponse => new JsonResponse(
            ['error' => 'temporarily_unavailable', 'error_description' => 'Too many requests.'],
            429,
            $headers,
        );

        RateLimiter::for('mcp-oauth-register', static fn (Request $request): array => [
            Limit::perMinute($limit('register_per_minute'))->by('minute|'.$request->ip())->response($answer),
            Limit::perDay($limit('register_per_day'))->by('day|'.$request->ip())->response($answer),
        ]);

        RateLimiter::for('mcp-oauth-token', static fn (Request $request): Limit => Limit::perMinute($limit('token_per_minute'))
            ->by((string) $request->ip())->response($answer));

        RateLimiter::for('mcp-oauth-metadata', static fn (Request $request): Limit => Limit::perMinute($limit('metadata_per_minute'))
            ->by((string) $request->ip())->response($answer));
    }
}
