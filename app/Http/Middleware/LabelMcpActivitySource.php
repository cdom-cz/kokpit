<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Audit\ActivitySource;
use App\Domain\Audit\ActivitySourceLabel;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Labels every activity row written while an MCP request runs with the source "mcp" (D-19, PD-24-8).
 *
 * The label comes from the execution context only: this middleware sits on the /mcp route group and nothing in the
 * request can choose it (Phase 3 D-08). The OAuth client of the connection that made the call is added to the row by
 * KokpitLogActivityAction, so the trail tells two AI clients of one Admin apart.
 */
final class LabelMcpActivitySource
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response */
        return app(ActivitySource::class)->as(ActivitySourceLabel::Mcp, fn (): Response => $next($request));
    }
}
