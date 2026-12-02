<?php

declare(strict_types=1);

use App\Http\Middleware\LabelApiActivitySource;
use App\Http\Middleware\SetNoReferrerPolicy;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ValidateSignature;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use League\OAuth2\Server\Exception\OAuthServerException;
use Spatie\WebhookClient\Exceptions\InvalidWebhookSignature;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // The public routes run outside the `web` group: no session, cookie or CSRF middleware (R11-04-5).
        then: static function (): void {
            Route::group([], __DIR__.'/../routes/public.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // The application containers are reachable only through the TLS-terminating Zerops
        // balancer, which sets the forwarded headers; without this every generated URL is http://.
        // Only the headers the balancer needs are trusted: client address, port and scheme. X-Forwarded-Host
        // stays untrusted, so a spoofed host header can never change the URLs Laravel generates (mail links,
        // Filament redirects).
        $middleware->trustProxies(
            at: '*',
            headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO,
        );

        // Laravel sorts the limiter ahead of every other route middleware. The invitation route (US-02)
        // needs the no-referrer header and the signature check in front of the limiter, so an unsigned
        // request answers 403 without being counted and the 429 still carries the header.
        $middleware->prependToPriorityList(before: ThrottleRequests::class, prepend: SetNoReferrerPolicy::class);
        $middleware->prependToPriorityList(before: ThrottleRequests::class, prepend: ValidateSignature::class);

        // Every route of routes/api.php writes its activity rows with the source 'api' (OD-4); the docs
        // routes are not in the api group.
        $middleware->api(append: [LabelApiActivitySource::class]);

        // Kokpit has no route named `login`; the framework default callback calls route('login') and turns every
        // unauthenticated non-JSON request behind `auth` into a 500 ("Route [login] not defined"). The guest goes
        // to the panel login instead; for api/* the shouldRenderJsonWhen rule below makes the handler answer a JSON 401.
        $middleware->redirectGuestsTo(static fn (Request $request): string => route('filament.admin.auth.login'));

        // Sanctum 4 registers no route middleware aliases, so `abilities:` and `ability:` on the
        // /api/v1 routes would otherwise fail with "Target class [abilities] does not exist".
        $middleware->alias([
            'abilities' => CheckAbilities::class,
            'ability' => CheckForAnyAbility::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // The webhook package throws a plain Exception for a bad signature, which would be a 500 and look like an
        // outage to Stripe. A forged or stale call is a 400 and is not reported: it carries nothing worth a trace (R11-04-2).
        $exceptions->dontReport(InvalidWebhookSignature::class);
        $exceptions->render(static fn (InvalidWebhookSignature $e, Request $request) => response()->json(['message' => 'invalid signature'], 400));

        // Passport's guard reports every rejected bearer, so an expired access token or an old API token sent to /mcp
        // would fill the log. The token endpoint turns league errors into Passport's own exception class, so server
        // errors there stay visible.
        $exceptions->dontReport(OAuthServerException::class);

        // /mcp answers JSON too (a 401 for a guest), also for a client whose Accept header lists text/event-stream first.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->is('mcp') || $request->expectsJson(),
        );
    })->create();
