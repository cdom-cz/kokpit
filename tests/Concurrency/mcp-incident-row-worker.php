<?php

declare(strict_types=1);

/*
 * Child process of the MCP incident row concurrency test (Phase 24, MCP-03, D-09, PD-24-13, review WR-03).
 *
 *   php tests/Concurrency/mcp-incident-row-worker.php <token> <argumentsJson> <barrierAt>
 *
 * Boots the application, waits for the shared start barrier so the workers' requests truly overlap, then sends one
 * `POST /mcp` with a `tools/call` of `update_incident_row` through the real HTTP kernel: the bearer token, the stateless
 * protocol headers and the given tool arguments (a JSON object). The body has the shape tests/Support/McpHttp builds.
 * Prints one JSON summary line:
 *
 *   {"pid": int, "status": int, "is_error": bool, "row_id": string|null, "text": string, "error": string|null}
 *
 * `status` is the HTTP status, `is_error` is true for a JSON-RPC error or a failed tool call, `row_id` is the id of the
 * row of a successful call and `text` is the message of an error. `error` is set only when the request itself blew
 * up. Exits 0 when a response came back (whatever its status) and 1 when the request itself blew up.
 *
 * <barrierAt> is the shared start instant (microtime as a decimal string); the environment variable
 * KOKPIT_BARRIER_AT takes precedence.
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
    fwrite(STDERR, "mcp-incident-row-worker: {$message}\n");
    exit(2);
};

// Never touch anything but a dedicated test database.
$connection = (string) config('database.default');
$database = (string) config("database.connections.{$connection}.database");
if ($connection !== 'pgsql' || ! str_ends_with($database, '_test')) {
    $fail('refusing to run: the database name must end in _test');
}

if ($argc !== 4) {
    $fail('expected 3 arguments: token argumentsJson barrierAt');
}

[, $token, $argumentsJson, $barrierArg] = $argv;

$arguments = json_decode($argumentsJson, true);

if ($token === '' || ! is_array($arguments) || $arguments === []) {
    $fail('the token must not be empty and the arguments must be a JSON object');
}

$protocol = '2026-07-28';

$body = json_encode([
    'jsonrpc' => '2.0',
    'id' => 1,
    'method' => 'tools/call',
    'params' => [
        'name' => 'update_incident_row',
        'arguments' => $arguments,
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
    'HTTP_MCP_NAME' => 'update_incident_row',
    'CONTENT_TYPE' => 'application/json',
], $body);

// The barrier timestamp is shared through the environment; the argument is the fallback.
$barrierEnv = getenv('KOKPIT_BARRIER_AT');
$barrierAt = (float) ($barrierEnv !== false && $barrierEnv !== '' ? $barrierEnv : $barrierArg);

// Open the connection before the barrier so the first query does not pay for it afterwards.
DB::select('select 1');

while (microtime(true) < $barrierAt) {
    usleep(100);
}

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
$rowId = $message['result']['structuredContent']['row']['id'] ?? null;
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
    'row_id' => is_string($rowId) ? $rowId : null,
    'text' => $isError ? $text : '',
    'error' => $error,
], JSON_THROW_ON_ERROR), "\n";

exit($error === null ? 0 : 1);
