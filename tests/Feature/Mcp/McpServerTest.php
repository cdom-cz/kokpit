<?php

declare(strict_types=1);

use App\Domain\Identity\ApiAbility;
use App\Mcp\Servers\KokpitServer;
use App\Mcp\Support\KokpitTool;
use App\Mcp\Tools\Knowledge\GetArticleTool;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Http\Middleware\CheckTokenForAnyScope;
use Tests\Support\ApiFixtures;
use Tests\Support\McpHttp;
use Tests\Support\PartnerMatrix;

/*
 * The shape of the MCP server (Phase 24, MCP-01, MCP-02, MCP-08; D-03, D-04, D-05, D-22, PD-24-1, PD-24-14, PD-24-17,
 * PD-24-20): the six ability registries the server takes its tools from, what an approved connection sees,
 * the Admin-only declaration of the endpoint in the Partner matrix, and the legacy handshake. Nothing here names a real
 * value.
 */

/**
 * The tool names of one registry, resolved through the container like the server does.
 *
 * @param  class-string  $registry
 * @return list<string>
 */
function mcpServerRegistryToolNames(string $registry): array
{
    $names = [];

    foreach ($registry::CLASSES as $class) {
        $names[] = app($class)->name();
    }

    return $names;
}

/**
 * The tool names of a tools/list answer, sorted.
 *
 * @return list<string>
 */
function mcpServerListedNames(string $token): array
{
    $response = McpHttp::list($token);

    $response->assertOk();

    $names = McpHttp::toolNames($response);
    sort($names);

    return $names;
}

/**
 * Every route of the MCP endpoint.
 *
 * @return list<LaravelRoute>
 */
function mcpServerRoutes(): array
{
    return array_values(array_filter(
        Route::getRoutes()->getRoutes(),
        static fn (LaravelRoute $route): bool => $route->uri() === 'mcp',
    ));
}

it('takes its tools from the six ability registries in a fixed order', function (): void {
    expect(KokpitServer::REGISTRIES)->toHaveCount(6);

    $expected = [];

    foreach (KokpitServer::REGISTRIES as $registry) {
        $expected = [...$expected, ...$registry::CLASSES];
    }

    expect(KokpitServer::toolClasses())->toBe($expected)
        ->and(KokpitServer::toolClasses())->toContain(GetArticleTool::class);
});

it('registers every tool under the ability and the write flag of its registry', function (): void {
    foreach (KokpitServer::REGISTRIES as $registry) {
        foreach ($registry::CLASSES as $class) {
            expect([$class => is_subclass_of($class, KokpitTool::class)])->toBe([$class => true])
                ->and([$class => $class::requiredAbility()])->toBe([$class => $registry::ABILITY])
                ->and([$class => $class::isWrite()])->toBe([$class => $registry::WRITES]);
        }
    }
});

it('registers no tool twice and gives no two tools the same name', function (): void {
    $classes = KokpitServer::toolClasses();
    $names = array_map(static fn (string $class): string => app($class)->name(), $classes);

    expect($classes)->toBe(array_values(array_unique($classes)))
        ->and($names)->toBe(array_values(array_unique($names)));
});

it('keeps the write ability on the write registries and the read ability on the read registries', function (): void {
    foreach (KokpitServer::REGISTRIES as $registry) {
        $isWriteAbility = in_array($registry::ABILITY, [ApiAbility::KnowledgeWrite, ApiAbility::CrmWrite], true);

        expect([$registry => $registry::WRITES])->toBe([$registry => $isWriteAbility]);
    }
});

it('names as write tools exactly the tools of the registries that write', function (): void {
    $expected = [];

    foreach (KokpitServer::REGISTRIES as $registry) {
        if ($registry::WRITES) {
            $expected = [...$expected, ...mcpServerRegistryToolNames($registry)];
        }
    }

    expect(KokpitServer::writeToolNames())->toBe($expected)
        ->and(KokpitServer::writeToolNames())->not->toContain('get_article');
});

it('lists every tool to an approved connection, whatever its ability area', function (): void {
    $all = array_map(static fn (string $class): string => app($class)->name(), KokpitServer::toolClasses());
    sort($all);

    expect(mcpServerListedNames(ApiFixtures::mcpToken(ApiFixtures::admin())))->toBe($all);
});

it('serves the endpoint on exactly the methods and the scope its Partner matrix row declares', function (): void {
    $row = PartnerMatrix::mcpEndpoint();
    $routes = mcpServerRoutes();

    expect($routes)->not->toBeEmpty();

    $methods = [];

    foreach ($routes as $route) {
        $methods = [...$methods, ...array_diff($route->methods(), ['HEAD'])];

        $middleware = array_values(array_filter($route->gatherMiddleware(), is_string(...)));

        expect($middleware)->toContain('auth:mcp')
            ->and($middleware)->toContain(CheckTokenForAnyScope::using($row['scope']))
            ->and($middleware)->not->toContain('auth:sanctum');
    }

    $methods = array_values(array_unique($methods));
    sort($methods);

    $declaredMethods = $row['methods'];
    sort($declaredMethods);

    expect($methods)->toBe($declaredMethods);
});

it('declares the endpoint Admin-only in the Partner matrix and keeps the matrix free of problems', function (): void {
    $row = PartnerMatrix::mcpEndpoint();

    expect($row['uri'])->toBe('mcp')
        ->and($row['admin'])->toBeTrue()
        ->and($row['partner'])->toBeFalse()
        ->and(PartnerMatrix::mcpEndpointProblems($row))->toBe([])
        ->and(PartnerMatrix::problems())->toBe([]);
});

it('reports a planted endpoint row that admits a Partner, has no reason or loses a key', function (): void {
    $row = PartnerMatrix::mcpEndpoint();

    expect(PartnerMatrix::mcpEndpointProblems([...$row, 'partner' => true]))->toContain('MCP endpoint must declare admin true and partner false')
        ->and(PartnerMatrix::mcpEndpointProblems([...$row, 'admin' => false]))->toContain('MCP endpoint must declare admin true and partner false')
        ->and(PartnerMatrix::mcpEndpointProblems([...$row, 'reason' => '  ']))->toContain('MCP endpoint has an empty reason');

    unset($row['scope']);

    expect(PartnerMatrix::mcpEndpointProblems($row))->toContain('MCP endpoint has no scope');
});

/**
 * A JSON-RPC request of one protocol era to the endpoint: the legacy form (2025-11-25) carries no `_meta` and no
 * mirrored headers, the stateless form (2026-07-28) carries both.
 */
function mcpServerRequest(string $token, string $method, bool $legacy): TestResponse
{
    $params = $legacy
        ? (object) []
        : ['_meta' => [
            'io.modelcontextprotocol/protocolVersion' => McpHttp::PROTOCOL,
            'io.modelcontextprotocol/clientCapabilities' => (object) [],
        ]];

    $headers = ['Accept' => 'application/json, text/event-stream'];

    $headers += $legacy
        ? ['MCP-Protocol-Version' => '2025-11-25']
        : ['MCP-Protocol-Version' => McpHttp::PROTOCOL, 'Mcp-Method' => $method];

    return McpHttp::raw('POST', $token, (string) json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params]), $headers);
}

it('completes the 2025-11-25 handshake of a legacy client and offers tools only', function (): void {
    $token = ApiFixtures::mcpToken(ApiFixtures::admin());

    $response = McpHttp::legacyInitialize($token, '2025-11-25');

    $response->assertOk();

    $result = McpHttp::message($response)['result'] ?? [];
    $capabilities = array_keys((array) ($result['capabilities'] ?? []));

    expect(McpHttp::isError($response))->toBeFalse()
        ->and($result['protocolVersion'] ?? null)->toBe('2025-11-25')
        ->and($capabilities)->toContain('tools')
        ->and($capabilities)->not->toContain('resources')
        ->and($capabilities)->not->toContain('prompts');
});

it('lists get_article to a legacy client after its handshake', function (): void {
    $token = ApiFixtures::mcpToken(ApiFixtures::admin());

    McpHttp::legacyInitialize($token, '2025-11-25')->assertOk();

    $response = mcpServerRequest($token, 'tools/list', true);

    $response->assertOk();

    expect(McpHttp::toolNames($response))->toContain('get_article', 'search_knowledge', 'list_recent', 'list_folders_and_tags');
});

it('answers resources/list and prompts/list with a JSON-RPC error in both protocol eras', function (bool $legacy, string $method): void {
    $token = ApiFixtures::mcpToken(ApiFixtures::admin());

    $response = mcpServerRequest($token, $method, $legacy);

    expect(McpHttp::isError($response))->toBeTrue()
        ->and(McpHttp::message($response)['error']['code'] ?? null)->toBe(-32601)
        ->and(McpHttp::message($response))->not->toHaveKey('result');
})->with([
    'legacy resources/list' => [true, 'resources/list'],
    'legacy prompts/list' => [true, 'prompts/list'],
    'stateless resources/list' => [false, 'resources/list'],
    'stateless prompts/list' => [false, 'prompts/list'],
]);

it('describes every tool and every parameter in non-empty printable ASCII English', function (): void {
    $token = ApiFixtures::mcpToken(ApiFixtures::admin());

    $tools = McpHttp::message(McpHttp::list($token))['result']['tools'] ?? [];

    expect($tools)->not->toBeEmpty();

    foreach ($tools as $tool) {
        expect(preg_match('/^[\x20-\x7E]+$/', (string) ($tool['description'] ?? '')))->toBe(1);

        foreach ($tool['inputSchema']['properties'] ?? [] as $property) {
            expect(preg_match('/^[\x20-\x7E]+$/', (string) ($property['description'] ?? '')))->toBe(1);
        }
    }
});
