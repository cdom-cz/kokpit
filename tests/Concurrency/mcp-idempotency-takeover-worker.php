<?php

declare(strict_types=1);

/*
 * Child process of the MCP idempotency takeover test (Phase 24, D-12, D-31, review WR-01).
 *
 *   php tests/Concurrency/mcp-idempotency-takeover-worker.php <token> <tool> <argumentsJson> <staleLockSeconds>
 *
 * Boots the application, lowers `kokpit.api.idempotency_stale_lock_seconds` to the given number of seconds (the setting is
 * not read from the environment, so the worker sets it after the bootstrap), then sends one `POST /mcp` with a `tools/call`
 * of the given tool and arguments through the real HTTP kernel: the bearer token and the stateless protocol headers. The
 * body has the shape tests/Support/McpHttp builds. Prints one JSON summary line:
 *
 *   {"pid": int, "status": int, "is_error": bool, "structured": array|null, "text": string, "error": string|null}
 *
 * `status` is the HTTP status, `is_error` is true for a JSON-RPC error or a failed tool call, `structured` is the
 * structured content of a successful call and `text` is the message of an error. `error` is set only when the request
 * itself blew up. Exits 0 when a response came back (whatever its status) and 1 when the request itself blew up.
 *
 * Refuses to run unless the database name ends in `_test`.
 */

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

$fail = static function (string $message): never {
    fwrite(STDERR, "mcp-idempotency-takeover-worker: {$message}\n");
    exit(2);
};

// Never touch anything but a dedicated test database.
$connection = (string) config('database.default');
$database = (string) config("database.connections.{$connection}.database");
if ($connection !== 'pgsql' || ! str_ends_with($database, '_test')) {
    $fail('refusing to run: the database name must end in _test');
}

if ($argc !== 5) {
    $fail('expected 4 arguments: token tool argumentsJson staleLockSeconds');
}

[, $token, $tool, $argumentsJson, $staleLockSeconds] = $argv;

if ($token === '' || $tool === '' || (int) $staleLockSeconds < 1) {
    $fail('the token and the tool must not be empty and the stale lock must be at least 1 second');
}

$arguments = json_decode($argumentsJson, true);

if (! is_array($arguments)) {
    $fail('the arguments must be a JSON object');
}

config(['kokpit.api.idempotency_stale_lock_seconds' => (int) $staleLockSeconds]);

$protocol = '2026-07-28';

$body = json_encode([
    'jsonrpc' => '2.0',
    'id' => 1,
    'method' => 'tools/call',
    'params' => [
        'name' => $tool,
        'arguments' => (object) $arguments,
        '_meta' => [
            'io.modelcontextprotocol/protocolVersion' => $protocol,
            'io.modelcontextprotocol/clientCapabilities' => (object) [],
        ],
    ],
], JSON_THROW_ON_ERROR);

$request = Request::create('/mcp', 'POST', [], [], [], [
    'HTTP_AUTHORIZATION' => 'Bearer '.$token,
    'HTTP_ACCEPT' => 'application/json, text/event-stream',
    'HTTP_MCP_PROTOCOL_VERSION' => $protocol,
    'HTTP_MCP_METHOD' => 'tools/call',
    'HTTP_MCP_NAME' => $tool,
    'CONTENT_TYPE' => 'application/json',
], $body);

// Open the connection before the request so the first query does not pay for it afterwards.
DB::select('select 1');

$pid = (int) getmypid();
$status = 0;
$content = '';
$error = null;

try {
    $response = $kernel->handle($request);

    $status = $response->getStatusCode();

    if ($response instanceof StreamedResponse) {
        // The answer of a stream is read the way Illuminate\Testing\TestResponse reads it: through an output buffer.
        ob_start(static function (string $buffer) use (&$content): string {
            $content .= $buffer;

            return '';
        });
        $response->sendContent();
        ob_end_clean();
    } else {
        $content = (string) $response->getContent();
    }
} catch (Throwable $e) {
    $error = $e::class.': '.substr($e->getMessage(), 0, 160);
}

// The JSON-RPC object of the answer: the JSON body, or the last `data:` line of an event stream.
$json = ltrim($content);

if (! str_starts_with($json, '{')) {
    $json = '';

    foreach (preg_split('/\R/', $content) ?: [] as $line) {
        if (str_starts_with($line, 'data:')) {
            $json = trim(substr($line, 5));
        }
    }
}

$message = json_decode($json, true);
$message = is_array($message) ? $message : [];

$isError = array_key_exists('error', $message) || ($message['result']['isError'] ?? false) === true;
$structured = $message['result']['structuredContent'] ?? null;
$text = '';

if (is_array($message['error'] ?? null)) {
    $text = (string) ($message['error']['message'] ?? '');
} else {
    foreach (is_array($message['result']['content'] ?? null) ? $message['result']['content'] : [] as $block) {
        if (is_array($block) && ($block['type'] ?? null) === 'text') {
            $text = (string) ($block['text'] ?? '');

            break;
        }
    }
}

echo json_encode([
    'pid' => $pid,
    'status' => $status,
    'is_error' => $error === null ? $isError : true,
    'structured' => is_array($structured) ? $structured : null,
    'text' => $isError ? $text : '',
    'error' => $error,
], JSON_THROW_ON_ERROR), "\n";

exit($error === null ? 0 : 1);
