<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * JSON-RPC body and header builder of every MCP HTTP test (Phase 24, PD-24-17).
 *
 * The tests default to the stateless 2026-07-28 request form of the protocol: every request carries the protocol
 * version and the client capabilities in `_meta` and the headers `MCP-Protocol-Version`, `Mcp-Method` and `Mcp-Name`,
 * whose values must equal the body (the server answers a header mismatch otherwise). One method sends the legacy
 * `initialize` handshake of 2025-11-25, which current clients may still send.
 *
 * Every request forgets the cached guards first, so a token of one call never leaks into the next one in the same
 * test, and is sent through the test case of the running test. The helper names no real value; tokens come from
 * ApiFixtures.
 */
final class McpHttp
{
    public const PROTOCOL = '2026-07-28';

    public const URI = '/mcp';

    /**
     * A tools/call of the stateless protocol form.
     *
     * @param  array<string, mixed>  $arguments
     */
    public static function call(?string $token, string $tool, array $arguments = []): TestResponse
    {
        $body = [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => [
                'name' => $tool,
                'arguments' => (object) $arguments,
                '_meta' => self::meta(),
            ],
        ];

        return self::post($token, $body, [
            'MCP-Protocol-Version' => self::PROTOCOL,
            'Mcp-Method' => 'tools/call',
            'Mcp-Name' => $tool,
        ]);
    }

    /**
     * A tools/list of the stateless protocol form.
     */
    public static function list(?string $token): TestResponse
    {
        $body = [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/list',
            'params' => ['_meta' => self::meta()],
        ];

        return self::post($token, $body, [
            'MCP-Protocol-Version' => self::PROTOCOL,
            'Mcp-Method' => 'tools/list',
        ]);
    }

    /**
     * Any request to the endpoint with a verbatim body and exactly the given headers (plus the bearer token): for the
     * HTTP methods other than POST, a body that is not JSON and a request without an Accept header.
     *
     * @param  array<string, string>  $headers
     */
    public static function raw(string $method, ?string $token, string $body, array $headers = []): TestResponse
    {
        Auth::forgetGuards();

        if ($token !== null) {
            $headers['Authorization'] = 'Bearer '.$token;
        }

        $server = ['CONTENT_TYPE' => 'application/json'];

        foreach ($headers as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        }

        return test()->call($method, self::URI, [], [], [], $server, $body);
    }

    /**
     * The `initialize` handshake of the legacy protocol form (no `_meta`, no mirrored headers).
     */
    public static function legacyInitialize(string $token, string $version = '2025-11-25'): TestResponse
    {
        $body = [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
            'params' => [
                'protocolVersion' => $version,
                'capabilities' => (object) [],
                'clientInfo' => ['name' => 'example-client', 'version' => '1.0.0'],
            ],
        ];

        return self::post($token, $body, []);
    }

    /**
     * The JSON-RPC object of a response: the JSON body, or the last `data:` line of an event stream.
     *
     * @return array<string, mixed>
     */
    public static function message(TestResponse $response): array
    {
        $content = $response->baseResponse instanceof StreamedResponse
            ? $response->streamedContent()
            : (string) $response->getContent();

        $json = ltrim($content);

        if (! str_starts_with($json, '{')) {
            $json = '';

            foreach (preg_split('/\R/', $content) ?: [] as $line) {
                if (str_starts_with($line, 'data:')) {
                    $json = trim(substr($line, 5));
                }
            }
        }

        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * The names of the tools of a tools/list answer, in the order of the answer.
     *
     * @return list<string>
     */
    public static function toolNames(TestResponse $response): array
    {
        $tools = self::message($response)['result']['tools'] ?? [];

        return array_values(array_map(
            static fn (array $tool): string => (string) $tool['name'],
            array_filter(is_array($tools) ? $tools : [], is_array(...)),
        ));
    }

    /**
     * True when the answer is a failed tool call or a JSON-RPC error.
     */
    public static function isError(TestResponse $response): bool
    {
        $message = self::message($response);

        return array_key_exists('error', $message) || ($message['result']['isError'] ?? false) === true;
    }

    /**
     * The error text: the text block of a failed tool call, or the message of a JSON-RPC error.
     */
    public static function errorText(TestResponse $response): string
    {
        $message = self::message($response);

        if (is_array($message['error'] ?? null)) {
            return (string) ($message['error']['message'] ?? '');
        }

        return self::text($response);
    }

    /**
     * The first text block of a tool call answer.
     */
    public static function text(TestResponse $response): string
    {
        $content = self::message($response)['result']['content'] ?? [];

        foreach (is_array($content) ? $content : [] as $block) {
            if (is_array($block) && ($block['type'] ?? null) === 'text') {
                return (string) ($block['text'] ?? '');
            }
        }

        return '';
    }

    /**
     * The structured content of a tool call answer.
     *
     * @return array<string, mixed>
     */
    public static function structured(TestResponse $response): array
    {
        $structured = self::message($response)['result']['structuredContent'] ?? [];

        return is_array($structured) ? $structured : [];
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     */
    private static function post(?string $token, array $body, array $headers): TestResponse
    {
        Auth::forgetGuards();

        $headers['Accept'] = 'application/json, text/event-stream';

        if ($token !== null) {
            $headers['Authorization'] = 'Bearer '.$token;
        }

        return test()->postJson(self::URI, $body, $headers);
    }

    /**
     * @return array<string, mixed>
     */
    private static function meta(): array
    {
        return [
            'io.modelcontextprotocol/protocolVersion' => self::PROTOCOL,
            'io.modelcontextprotocol/clientCapabilities' => (object) [],
        ];
    }
}
