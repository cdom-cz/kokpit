<?php

declare(strict_types=1);

/*
 * Child process of the MCP idempotency concurrency test (Phase 24, D-12, PD-24-7).
 *
 *   php tests/Concurrency/mcp-idempotency-worker.php <token> <key> <title> <barrierAt>
 *
 * Boots the application, waits for the shared start barrier so the workers' requests truly overlap, then sends one
 * `POST /mcp` with a `tools/call` of `create_article` through the real HTTP kernel: the bearer token, the stateless
 * protocol headers and a fixed fictional body (the same bytes in every worker, so the request hash of the idempotency
 * key is identical), with the idempotency_key as a tool argument. The body has the shape tests/Support/McpHttp builds.
 * Prints one JSON summary line:
 *
 *   {"pid": int, "status": int, "is_error": bool, "article_id": string|null, "text": string, "error": string|null}
 *
 * `status` is the HTTP status, `is_error` is true for a JSON-RPC error or a failed tool call, `article_id` is the
 * article of a successful call and `text` is the message of an error. `error` is set only when the request itself
 * blew up. Exits 0 when a response came back (whatever its status) and 1 when the request itself blew up.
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
    fwrite(STDERR, "mcp-idempotency-worker: {$message}\n");
    exit(2);
};

// Never touch anything but a dedicated test database.
$connection = (string) config('database.default');
$database = (string) config("database.connections.{$connection}.database");
if ($connection !== 'pgsql' || ! str_ends_with($database, '_test')) {
    $fail('refusing to run: the database name must end in _test');
}

if ($argc !== 5) {
    $fail('expected 4 arguments: token key title barrierAt');
}

[, $token, $key, $title, $barrierArg] = $argv;

if ($token === '' || $key === '' || $title === '') {
    $fail('the token, the key and the title must not be empty');
}

$protocol = '2026-07-28';

$body = json_encode([
    'jsonrpc' => '2.0',
    'id' => 1,
    'method' => 'tools/call',
    'params' => [
        'name' => 'create_article',
        'arguments' => [
            'title' => $title,
            'body' => "Fictional body of a concurrent article.\n",
            'idempotency_key' => $key,
        ],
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
    'HTTP_MCP_NAME' => 'create_article',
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
$articleId = $message['result']['structuredContent']['article_id'] ?? null;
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
    'article_id' => is_string($articleId) ? $articleId : null,
    'text' => $isError ? $text : '',
    'error' => $error,
], JSON_THROW_ON_ERROR), "\n";

exit($error === null ? 0 : 1);
