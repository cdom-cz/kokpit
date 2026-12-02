<?php

declare(strict_types=1);

use App\Domain\Identity\ApiAbility;
use App\Http\Middleware\LabelMcpActivitySource;
use App\Http\Middleware\ThrottleMcpCalls;
use App\Mcp\Servers\KokpitServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;

/*
 * The MCP surface, one endpoint at /mcp (loaded by the laravel/mcp service provider).
 *
 * The one route group carries the credential check (auth:sanctum, see ApiServiceProvider and config/sanctum.php:
 * an active Admin only, a Partner is answered 401), the any-of ability gate over the four MCP abilities and a
 * limit. Mcp::web() registers POST, GET and DELETE on the URI; wrapping the call in the group gives all three
 * the same checks, so no /mcp route exists without a credential check, an ability check and a limit (PD-24-1).
 * LabelMcpActivitySource gives every activity row written during a request the source "mcp" (PD-24-8), and
 * ThrottleMcpCalls counts a call of a write tool against the write bucket of the token and every other request
 * against the read bucket (PD-24-4).
 *
 * There is one endpoint, not one group per ability (the rule of routes/api.php), because an MCP client talks to
 * one URL. The tool is the authorisation unit instead: every tool class extends App\Mcp\Support\KokpitTool, declares
 * exactly one ability, is hidden from the tool list and from call resolution without it and re-checks it when
 * called. The tool registries (one per ability area) and a structural walk test replace the group-per-ability rule.
 *
 * Mcp::oauthRoutes() is never called (PD-24-2): OAuth is deferred, and advertising the discovery routes can make a
 * client ignore its static bearer header.
 */
Route::middleware([
    'auth:sanctum',
    'ability:'.implode(',', [
        ApiAbility::KnowledgeRead->value,
        ApiAbility::KnowledgeWrite->value,
        ApiAbility::CrmRead->value,
        ApiAbility::CrmWrite->value,
    ]),
    LabelMcpActivitySource::class,
    ThrottleMcpCalls::class,
])->group(static function (): void {
    Mcp::web('/mcp', KokpitServer::class);
});
