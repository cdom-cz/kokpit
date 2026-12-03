<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers 404 on the Filament export and import download routes, which Kokpit does not use.
 *
 * filament/actions guards them with its own authentication middleware, which runs before route model binding and
 * would answer a guest 401. This middleware stands first in the `filament.actions` group (see
 * App\Providers\AccessServiceProvider), so the routes are dead for everyone, before any session or database work.
 */
final class CloseFilamentDownloadRoutes
{
    public function handle(Request $request, Closure $next): Response
    {
        abort(404);
    }
}
