<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Mcp\Servers\KokpitServer;
use Closure;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

/**
 * The rate limit of the one /mcp endpoint: the write bucket of the OAuth connection for a call of a write tool, the read bucket for
 * everything else (D-17, PD-24-4).
 *
 * The REST API puts reads and writes on separate routes, so a route picks its limiter. MCP has one URL, so the decision
 * is made per JSON-RPC message: a `tools/call` of a tool named by {@see KokpitServer::writeToolNames} consumes the
 * `api-write` bucket, every other request (a list, a read tool, a ping, a body that is not JSON, any other HTTP method)
 * consumes `api-read`. A batch counts as a write when any of its messages is a write call. Both limiters are the named
 * limiters of the REST API, one bucket per connection (client and Admin), so the limits are the ones of
 * kokpit.api.rate_limit and a token rotation does not reset them.
 *
 * An exhausted bucket is answered 429 with the Retry-After header and a Czech message, like the REST API answers it.
 */
final class ThrottleMcpCalls
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            /** @var Response */
            return app(ThrottleRequests::class)->handle($request, $next, self::limiterFor($request));
        } catch (ThrottleRequestsException $e) {
            return response()->json(['message' => __('mcp.errors.rate_limited')], 429, $e->getHeaders());
        }
    }

    /**
     * The name of the limiter this request counts against.
     */
    public static function limiterFor(Request $request): string
    {
        if (! $request->isMethod('POST')) {
            return 'api-read';
        }

        $body = json_decode($request->getContent(), true);

        if (! is_array($body)) {
            return 'api-read';
        }

        $messages = array_is_list($body) ? $body : [$body];

        foreach ($messages as $message) {
            if (self::isWriteCall($message)) {
                return 'api-write';
            }
        }

        return 'api-read';
    }

    private static function isWriteCall(mixed $message): bool
    {
        if (! is_array($message) || ($message['method'] ?? null) !== 'tools/call') {
            return false;
        }

        $params = $message['params'] ?? null;

        return is_array($params) && in_array($params['name'] ?? null, KokpitServer::writeToolNames(), true);
    }
}
