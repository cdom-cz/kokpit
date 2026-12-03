<?php

declare(strict_types=1);

use App\Domain\Identity\Actions\RevokeMcpConnection;
use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Http\Middleware\LabelMcpActivitySource;
use App\Http\Middleware\ThrottleMcpCalls;
use App\Mcp\Servers\KokpitServer;
use App\Mcp\Support\KokpitTool;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Mcp\Request as McpRequest;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Middleware\AddWwwAuthenticateHeader;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Http\Middleware\CheckTokenForAnyScope;
use Laravel\Passport\TransientToken;
use Tests\Support\ApiFixtures;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;
use Tests\Support\McpHttp;
use Tests\Support\PartnerMatrix;

/*
 * The MCP surface walk (Phase 24, MCP-01, MCP-08; D-02, D-03, D-05, D-22, PD-24-1, PD-24-14, PD-24-20): the one /mcp
 * endpoint and every one of its twenty-two tools are declared Admin-only in the Partner matrix, and the audit proves the
 * declaration against the real server in both directions. One endpoint with one scope gate replaces the route group per
 * ability of the REST API, so the structural proof is per tool: every tool class is registered under exactly one ability
 * and write flag, and is hidden and refused without an OAuth connection that grants it.
 *
 * The walk covers the routes (methods and middleware), every credential state that must be refused (a guest, a malformed
 * bearer, a Sanctum token of an active Admin, a revoked and an expired access token, a deactivated Admin, a user without
 * a role, a Partner without and with a client, each on GET, POST and DELETE, with and without an Accept header), an
 * access token without the scope mcp:use, every tool for a user whose token lacks the scope, the tool list of an approved
 * connection, the methods the server does not offer and the English descriptions. Helpers carry the prefix `mcpAccess`, because Pest loads every
 * test file into one namespace. Every value is fictional.
 */

/**
 * The four MCP abilities, as their values.
 *
 * @return list<string>
 */
function mcpAccessAbilities(): array
{
    return array_map(
        static fn (ApiAbility $ability): string => $ability->value,
        [ApiAbility::KnowledgeRead, ApiAbility::KnowledgeWrite, ApiAbility::CrmRead, ApiAbility::CrmWrite],
    );
}

/**
 * Every route of the MCP endpoint, as its methods and middleware names.
 *
 * @return list<array{methods: list<string>, middleware: list<string>}>
 */
function mcpAccessRoutes(): array
{
    $routes = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (! $route instanceof LaravelRoute || $route->uri() !== 'mcp') {
            continue;
        }

        $routes[] = [
            'methods' => array_values($route->methods()),
            'middleware' => array_values(array_filter($route->gatherMiddleware(), is_string(...))),
        ];
    }

    return $routes;
}

/**
 * What is wrong with the routes of the endpoint against its declaration: no route, a method that is declared but not
 * served or served but not declared, a route without the resource-metadata header in front of the guard, without the
 * OAuth guard, without the declared scope gate, or without the activity label and the limit.
 *
 * @param  list<array{methods: list<string>, middleware: list<string>}>  $routes
 * @param  array{methods: list<string>, scope: string}  $row
 * @return list<string>
 */
function mcpAccessRouteProblems(array $routes, array $row): array
{
    if ($routes === []) {
        return ['the endpoint has no route'];
    }

    $problems = [];
    $served = [];

    foreach ($routes as $index => $route) {
        $served = [...$served, ...array_diff($route['methods'], ['HEAD'])];

        $header = array_search(AddWwwAuthenticateHeader::class, $route['middleware'], true);
        $guard = array_search('auth:mcp', $route['middleware'], true);

        if ($guard === false) {
            $problems[] = "route {$index} has no auth:mcp";
        }

        if ($header === false || ($guard !== false && $header > $guard)) {
            $problems[] = "route {$index} needs the resource metadata header in front of the guard";
        }

        foreach ([CheckTokenForAnyScope::using($row['scope']), LabelMcpActivitySource::class, ThrottleMcpCalls::class] as $required) {
            if (! in_array($required, $route['middleware'], true)) {
                $problems[] = "route {$index} has no {$required}";
            }
        }
    }

    $served = array_values(array_unique($served));
    sort($served);
    $methods = $row['methods'];
    sort($methods);

    if ($served !== $methods) {
        $problems[] = 'the endpoint serves ['.implode(',', $served).'] but declares ['.implode(',', $methods).']';
    }

    return $problems;
}

/**
 * What is wrong with the registered tools against the matrix: a tool without a row, a row without a tool, an ability or
 * a write flag that differs from the row, or from the registry the tool is listed in.
 *
 * @param  array<string, array{ability: string, write: bool, registry_ability: string, registry_writes: bool}>  $registered
 * @param  array<string, array{ability: string, write: bool}>  $declared
 * @return list<string>
 */
function mcpAccessToolProblems(array $registered, array $declared): array
{
    $problems = [];

    foreach ($registered as $name => $tool) {
        if (! array_key_exists($name, $declared)) {
            $problems[] = "tool {$name} has no matrix row";

            continue;
        }

        if ($tool['ability'] !== $declared[$name]['ability']) {
            $problems[] = "tool {$name} requires {$tool['ability']} but the matrix says {$declared[$name]['ability']}";
        }

        if ($tool['write'] !== $declared[$name]['write']) {
            $problems[] = "tool {$name} write flag differs from the matrix";
        }

        if ($tool['ability'] !== $tool['registry_ability']) {
            $problems[] = "tool {$name} requires {$tool['ability']} but sits in a registry of {$tool['registry_ability']}";
        }

        if ($tool['write'] !== $tool['registry_writes']) {
            $problems[] = "tool {$name} write flag differs from its registry";
        }
    }

    foreach (array_keys($declared) as $name) {
        if (! array_key_exists($name, $registered)) {
            $problems[] = "matrix row {$name} has no tool";
        }
    }

    return $problems;
}

/**
 * The tools the server registers, by MCP name, resolved through the container like the server does, with the ability and
 * write flag of the class and of the registry that lists it.
 *
 * @return array<string, array{class: class-string<KokpitTool>, ability: string, write: bool, registry_ability: string, registry_writes: bool}>
 */
function mcpAccessRegistered(): array
{
    $registries = [];

    foreach (KokpitServer::REGISTRIES as $registry) {
        foreach ($registry::CLASSES as $class) {
            $registries[$class] = $registry;
        }
    }

    $tools = [];

    foreach (KokpitServer::toolClasses() as $class) {
        $registry = $registries[$class];

        $tools[app($class)->name()] = [
            'class' => $class,
            'ability' => $class::requiredAbility()->value,
            'write' => $class::isWrite(),
            'registry_ability' => $registry::ABILITY->value,
            'registry_writes' => $registry::WRITES,
        ];
    }

    return $tools;
}

/**
 * The names of the matrix tools that need the ability, sorted.
 *
 * @return list<string>
 */
function mcpAccessMatrixNames(string $ability): array
{
    $names = array_keys(array_filter(
        PartnerMatrix::mcpTools(),
        static fn (array $row): bool => $row['ability'] === $ability,
    ));

    sort($names);

    return $names;
}

/**
 * The tool names of a tools/list answer, sorted.
 *
 * @return list<string>
 */
function mcpAccessListed(string $token): array
{
    $response = McpHttp::list($token);

    $response->assertOk();

    $names = McpHttp::toolNames($response);
    sort($names);

    return $names;
}

/**
 * The access token of a connection a fresh Admin approved.
 */
function mcpAccessToken(): string
{
    return ApiFixtures::mcpToken(ApiFixtures::admin());
}

/**
 * Passport's access token object of a user with these scopes, as the mcp guard would set it.
 *
 * @param  list<string>  $scopes
 */
function mcpAccessPassportToken(User $user, array $scopes): AccessToken
{
    return new AccessToken([
        'oauth_access_token_id' => bin2hex(random_bytes(40)),
        'oauth_client_id' => (string) ApiFixtures::mcpClient()->getKey(),
        'oauth_user_id' => $user->id,
        'oauth_scopes' => $scopes,
    ]);
}

/**
 * A JSON-RPC request of the stateless protocol form with any method, for the methods the helper of the tests does not
 * build.
 */
function mcpAccessRpc(string $token, string $method): TestResponse
{
    $body = (string) json_encode([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => $method,
        'params' => ['_meta' => [
            'io.modelcontextprotocol/protocolVersion' => McpHttp::PROTOCOL,
            'io.modelcontextprotocol/clientCapabilities' => (object) [],
        ]],
    ]);

    return McpHttp::raw('POST', $token, $body, [
        'Accept' => 'application/json, text/event-stream',
        'MCP-Protocol-Version' => McpHttp::PROTOCOL,
        'Mcp-Method' => $method,
    ]);
}

/**
 * The bearer of a state that must be refused, or null for a guest. Every access token carries the scope mcp:use and the
 * Sanctum token every ability, so only the state of the credential can be the reason of the refusal.
 */
function mcpAccessStateToken(string $state): ?string
{
    if ($state === 'guest') {
        return null;
    }

    if ($state === 'malformed bearer') {
        return 'abc|def';
    }

    if ($state === 'Sanctum token of an active Admin') {
        return ApiFixtures::token(ApiFixtures::admin(), ApiAbility::values());
    }

    if ($state === 'revoked access token') {
        $admin = ApiFixtures::admin();
        $client = ApiFixtures::mcpClient();
        $token = ApiFixtures::mcpToken($admin, client: $client);
        app(RevokeMcpConnection::class)->handle($admin, (string) $client->getKey());

        return $token;
    }

    if ($state === 'expired access token') {
        return ApiFixtures::mcpToken(ApiFixtures::admin(), expiresAt: Carbon::now()->subMinute());
    }

    if ($state === 'deactivated Admin') {
        $admin = ApiFixtures::admin();
        $admin->forceFill(['deactivated_at' => now()])->save();

        return ApiFixtures::mcpToken($admin);
    }

    if ($state === 'user without a role') {
        return ApiFixtures::mcpToken(Canary::userWithoutRole(null));
    }

    if ($state === 'Partner without a client') {
        return ApiFixtures::mcpToken(Canary::partnerFor(null));
    }

    return ApiFixtures::mcpToken(Canary::partnerFor(ApiFixtures::client()->id));
}

/**
 * The request of one HTTP method to the endpoint, with the headers of an MCP client and, when asked for, an Accept
 * header.
 */
function mcpAccessRequest(string $method, ?string $token, bool $withAccept): TestResponse
{
    $headers = ['Mcp-Method' => 'tools/list', 'MCP-Protocol-Version' => McpHttp::PROTOCOL];

    if ($withAccept) {
        $headers['Accept'] = 'application/json, text/event-stream';
    }

    $body = $method === 'POST' ? '{"jsonrpc":"2.0","id":1,"method":"tools/list"}' : '';

    return McpHttp::raw($method, $token, $body, $headers);
}

/**
 * A snapshot of the row counts of every table a tool of the server can write to.
 *
 * @return array<string, int>
 */
function mcpAccessCounts(): array
{
    $counts = [];

    foreach (['knowledge_articles', 'tags', 'tasks', 'task_comments', 'activity_log', 'api_idempotency_keys', 'incident_causes', 'incident_timeline_entries', 'incident_actions', 'incident_follow_ups'] as $table) {
        $counts[$table] = DB::table($table)->count();
    }

    return $counts;
}

/**
 * Valid arguments for every tool, aimed at rows that exist, so a call that was wrongly let through would succeed and
 * change a row. The fixtures are fictional.
 *
 * @return array<string, array<string, mixed>>
 */
function mcpAccessArguments(): array
{
    $project = ApiFixtures::project(ApiFixtures::client());
    $task = ApiFixtures::task($project);
    $article = KnowledgeFixtures::article(['title' => 'Example article']);
    $hub = KnowledgeFixtures::incident(['title' => 'Example incident']);
    $missing = (string) Str::uuid();

    return [
        'get_article' => ['article_id' => (string) $article->getKey()],
        'search_knowledge' => ['query' => 'Example'],
        'list_recent' => [],
        'list_folders_and_tags' => [],
        'create_article' => ['title' => 'Example created article', 'body' => 'Example body'],
        'update_article' => ['article_id' => (string) $article->getKey(), 'base_version' => 1, 'base_redaction_no' => 0, 'title' => 'Example changed title'],
        'create_tag' => ['name' => 'Example tag'],
        'create_incident' => [
            'title' => 'Example created incident',
            'body' => 'Example body',
            'occurred_at' => '2026-11-30T21:15:00+01:00',
            'occurred_timezone' => 'Europe/Prague',
            'severity' => 'sev2',
            'incident_status' => 'open',
            'affected_system' => 'Example system',
        ],
        'add_incident_row' => ['hub_id' => (string) $hub->getKey(), 'list' => 'causes', 'state' => 'hypothesis', 'text' => 'Example cause'],
        'update_incident_row' => ['hub_id' => (string) $hub->getKey(), 'list' => 'causes', 'row_id' => $missing, 'text' => 'Example change'],
        'remove_incident_row' => ['hub_id' => (string) $hub->getKey(), 'list' => 'causes', 'row_id' => $missing],
        'add_incident_page' => ['hub_id' => (string) $hub->getKey(), 'page_type' => 'report'],
        'open_retrospective' => ['project' => (string) $project->key],
        'list_clients' => [],
        'get_client' => ['client' => (string) $project->client_id],
        'list_projects' => [],
        'get_project' => ['project' => (string) $project->key],
        'list_tasks' => [],
        'get_task' => ['task' => (string) $task->reference],
        'create_task' => ['project' => (string) $project->key, 'title' => 'Example created task'],
        'update_task' => ['task' => (string) $task->reference, 'title' => 'Example changed task'],
        'add_task_comment' => ['task' => (string) $task->reference, 'body' => 'Example comment'],
    ];
}

/**
 * Every description of a tool list: the tool descriptions and the descriptions of the parameters of each tool, by label.
 * A nested property (a section of a retrospective) names a fixed Czech heading of the panel and is not part of it.
 *
 * @param  array<int|string, mixed>  $tools
 * @return array<string, string>
 */
function mcpAccessDescriptions(array $tools): array
{
    $descriptions = [];

    foreach ($tools as $tool) {
        if (! is_array($tool)) {
            continue;
        }

        $name = (string) ($tool['name'] ?? '');
        $descriptions[$name] = (string) ($tool['description'] ?? '');

        $properties = $tool['inputSchema']['properties'] ?? [];

        foreach (is_array($properties) ? $properties : [] as $property => $schema) {
            $descriptions["{$name}.{$property}"] = is_array($schema) ? (string) ($schema['description'] ?? '') : '';
        }
    }

    return $descriptions;
}

it('declares the endpoint and every tool Admin-only in the Partner matrix without a problem', function (): void {
    expect(PartnerMatrix::mcpEndpointProblems(PartnerMatrix::mcpEndpoint()))->toBe([])
        ->and(PartnerMatrix::mcpToolProblems(PartnerMatrix::mcpTools()))->toBe([])
        ->and(PartnerMatrix::problems())->toBe([])
        ->and(PartnerMatrix::mcpTools())->toHaveCount(22);

    foreach (PartnerMatrix::mcpTools() as $name => $row) {
        expect([$name => $row['admin']])->toBe([$name => true])
            ->and([$name => $row['partner']])->toBe([$name => false]);
    }
});

it('reports a planted tool row without a reason, admitting a Partner, with a string write flag or an unknown ability', function (): void {
    $good = PartnerMatrix::mcpTools()['get_article'];

    expect(PartnerMatrix::mcpToolProblems(['get_article' => $good]))->toBe([])
        ->and(PartnerMatrix::mcpToolProblems(['get_article' => [...$good, 'reason' => ' ']]))->toContain('MCP tool get_article has an empty reason')
        ->and(PartnerMatrix::mcpToolProblems(['get_article' => [...$good, 'partner' => true]]))->toContain('MCP tool get_article must declare admin true and partner false')
        ->and(PartnerMatrix::mcpToolProblems(['get_article' => [...$good, 'write' => 'no']]))->toContain('MCP tool get_article must declare write as a boolean')
        ->and(PartnerMatrix::mcpToolProblems(['get_article' => [...$good, 'ability' => 'time:read']]))->toContain('MCP tool get_article names an ability the endpoint does not gate');

    unset($good['ability']);

    expect(PartnerMatrix::mcpToolProblems(['get_article' => $good]))->toContain('MCP tool get_article has no ability');
});

it('serves the endpoint on exactly the declared methods behind the OAuth guard, the scope gate, the label and the limit', function (): void {
    $routes = mcpAccessRoutes();

    expect($routes)->not->toBeEmpty()
        ->and(mcpAccessRouteProblems($routes, PartnerMatrix::mcpEndpoint()))->toBe([]);

    $others = array_filter(
        Route::getRoutes()->getRoutes(),
        static fn (LaravelRoute $route): bool => str_starts_with($route->uri(), 'mcp') && $route->uri() !== 'mcp',
    );

    // One endpoint and no other route of the MCP namespace; the OAuth routes live under oauth and .well-known.
    expect($others)->toBe([]);
});

it('reports a planted route walk that is empty, misses a method, a guard, the scope gate or a limit', function (): void {
    $row = PartnerMatrix::mcpEndpoint();
    $scope = CheckTokenForAnyScope::using($row['scope']);
    $middleware = [AddWwwAuthenticateHeader::class, 'auth:mcp', $scope, LabelMcpActivitySource::class, ThrottleMcpCalls::class];
    $good = ['methods' => ['GET', 'HEAD', 'POST', 'DELETE'], 'middleware' => $middleware];
    $without = static fn (string $name): array => [[...$good, 'middleware' => array_values(array_diff($middleware, [$name]))]];

    expect(mcpAccessRouteProblems([$good], $row))->toBe([])
        ->and(mcpAccessRouteProblems([], $row))->toBe(['the endpoint has no route'])
        ->and(mcpAccessRouteProblems([[...$good, 'methods' => ['POST']]], $row))->not->toBe([])
        ->and(mcpAccessRouteProblems([[...$good, 'methods' => ['GET', 'POST', 'DELETE', 'PUT']]], $row))->not->toBe([])
        ->and(mcpAccessRouteProblems($without('auth:mcp'), $row))->toContain('route 0 has no auth:mcp')
        ->and(mcpAccessRouteProblems($without(AddWwwAuthenticateHeader::class), $row))->toContain('route 0 needs the resource metadata header in front of the guard')
        ->and(mcpAccessRouteProblems([[...$good, 'middleware' => ['auth:mcp', AddWwwAuthenticateHeader::class, $scope, LabelMcpActivitySource::class, ThrottleMcpCalls::class]]], $row))->toContain('route 0 needs the resource metadata header in front of the guard')
        ->and(mcpAccessRouteProblems($without($scope), $row))->toContain('route 0 has no '.$scope)
        ->and(mcpAccessRouteProblems($without(ThrottleMcpCalls::class), $row))->toContain('route 0 has no '.ThrottleMcpCalls::class)
        ->and(mcpAccessRouteProblems($without(LabelMcpActivitySource::class), $row))->toContain('route 0 has no '.LabelMcpActivitySource::class);
});

it('answers every refused token state 401 as JSON on GET, POST and DELETE, with and without an Accept header', function (string $state): void {
    $token = mcpAccessStateToken($state);

    foreach (['GET', 'POST', 'DELETE'] as $method) {
        foreach ([true, false] as $withAccept) {
            $response = mcpAccessRequest($method, $token, $withAccept);
            $label = "{$state} {$method} ".($withAccept ? 'with' : 'without').' Accept';

            expect([$label => $response->getStatusCode()])->toBe([$label => 401])
                ->and([$label => str_contains((string) $response->headers->get('Content-Type'), 'json')])->toBe([$label => true]);
        }
    }
})->with([
    'guest',
    'malformed bearer',
    'Sanctum token of an active Admin',
    'revoked access token',
    'expired access token',
    'deactivated Admin',
    'user without a role',
    'Partner without a client',
    'Partner with a client',
]);

it('answers an access token without the scope mcp:use 403 on GET, POST and DELETE', function (): void {
    $token = ApiFixtures::mcpToken(ApiFixtures::admin(), []);

    foreach (['GET', 'POST', 'DELETE'] as $method) {
        foreach ([true, false] as $withAccept) {
            $label = "{$method} ".($withAccept ? 'with' : 'without').' Accept';

            expect([$label => mcpAccessRequest($method, $token, $withAccept)->getStatusCode()])->toBe([$label => 403]);
        }
    }
});

it('registers exactly the tools of the matrix, 22 of them, each with the ability and the write flag of the matrix and of its registry', function (): void {
    $registered = mcpAccessRegistered();

    expect($registered)->toHaveCount(22)
        ->and(array_keys($registered))->toEqualCanonicalizing(array_keys(PartnerMatrix::mcpTools()))
        ->and(mcpAccessToolProblems($registered, PartnerMatrix::mcpTools()))->toBe([]);

    $classes = KokpitServer::toolClasses();

    expect($classes)->toHaveCount(22)
        ->and(array_values(array_unique($classes)))->toBe($classes);

    foreach ($classes as $class) {
        $reflection = new ReflectionClass($class);

        expect([$class => $reflection->isFinal()])->toBe([$class => true])
            ->and([$class => $reflection->isSubclassOf(KokpitTool::class)])->toBe([$class => true]);
    }
});

it('reports a planted tool walk with a tool without a row, a row without a tool and a differing ability or write flag', function (): void {
    $declared = ['alpha' => ['ability' => 'knowledge:read', 'write' => false]];
    $tool = ['ability' => 'knowledge:read', 'write' => false, 'registry_ability' => 'knowledge:read', 'registry_writes' => false];

    expect(mcpAccessToolProblems(['alpha' => $tool], $declared))->toBe([])
        ->and(mcpAccessToolProblems(['alpha' => $tool, 'beta' => $tool], $declared))->toBe(['tool beta has no matrix row'])
        ->and(mcpAccessToolProblems([], $declared))->toBe(['matrix row alpha has no tool'])
        ->and(mcpAccessToolProblems(['alpha' => [...$tool, 'ability' => 'crm:read', 'registry_ability' => 'crm:read']], $declared))->toBe(['tool alpha requires crm:read but the matrix says knowledge:read'])
        ->and(mcpAccessToolProblems(['alpha' => [...$tool, 'write' => true, 'registry_writes' => true]], $declared))->toBe(['tool alpha write flag differs from the matrix'])
        ->and(mcpAccessToolProblems(['alpha' => [...$tool, 'registry_ability' => 'crm:read']], $declared))->toBe(['tool alpha requires knowledge:read but sits in a registry of crm:read'])
        ->and(mcpAccessToolProblems(['alpha' => [...$tool, 'registry_writes' => true]], $declared))->toBe(['tool alpha write flag differs from its registry']);
});

it('splits the twenty-two tools over the four abilities without a rest', function (): void {
    $all = [];

    foreach (mcpAccessAbilities() as $ability) {
        $all = [...$all, ...mcpAccessMatrixNames($ability)];
    }

    sort($all);

    $names = array_keys(PartnerMatrix::mcpTools());
    sort($names);

    expect($all)->toBe($names)
        ->and(mcpAccessMatrixNames('knowledge:read'))->toHaveCount(4)
        ->and(mcpAccessMatrixNames('knowledge:write'))->toHaveCount(9)
        ->and(mcpAccessMatrixNames('crm:read'))->toHaveCount(6)
        ->and(mcpAccessMatrixNames('crm:write'))->toHaveCount(3);
});

it('hides and refuses every tool for a user whose current token does not grant it, and changes nothing', function (Closure $token): void {
    $admin = ApiFixtures::admin();
    $this->actingAs($admin->withAccessToken($token($admin)));
    $before = mcpAccessCounts();

    foreach (KokpitServer::toolClasses() as $class) {
        $tool = app($class);

        expect([$class => $tool->shouldRegister(new McpRequest)])->toBe([$class => false]);

        $response = $tool->handle(new McpRequest);

        expect($response)->toBeInstanceOf(Response::class)
            ->and([$class => $response->isError()])->toBe([$class => true])
            ->and((string) $response->content())->toBe(__('mcp.errors.ability_missing'));
    }

    expect(mcpAccessCounts())->toBe($before);
})->with([
    'an access token without the scope' => [fn (): Closure => static fn (User $user): AccessToken => mcpAccessPassportToken($user, [])],
    'the transient token of the cookie path, which can() every scope' => [fn (): Closure => static fn (User $user): TransientToken => new TransientToken],
]);

it('offers every tool for a user whose current token grants it, so the refusals above are not vacuous', function (): void {
    $admin = ApiFixtures::admin();
    $this->actingAs($admin->withAccessToken(mcpAccessPassportToken($admin, ['mcp:use'])));

    foreach (KokpitServer::toolClasses() as $class) {
        expect([$class => app($class)->shouldRegister(new McpRequest)])->toBe([$class => true]);
    }
});

it('lets an approved connection call tools of every area', function (): void {
    $arguments = mcpAccessArguments();

    expect(array_keys($arguments))->toEqualCanonicalizing(array_keys(PartnerMatrix::mcpTools()));

    foreach (['get_article', 'list_recent', 'list_clients', 'get_task'] as $name) {
        $response = McpHttp::call(mcpAccessToken(), $name, $arguments[$name]);

        $response->assertOk();

        expect([$name => McpHttp::isError($response)])->toBe([$name => false]);
    }

    $before = mcpAccessCounts();
    $created = McpHttp::call(mcpAccessToken(), 'create_tag', $arguments['create_tag']);

    expect(McpHttp::isError($created))->toBeFalse()
        ->and(mcpAccessCounts()['tags'])->toBe($before['tags'] + 1);
});

it('lists all twenty-two tools on one page to an approved connection', function (): void {
    $response = McpHttp::list(mcpAccessToken());

    $response->assertOk();

    $names = McpHttp::toolNames($response);

    expect($names)->toHaveCount(22)
        ->and($names)->toEqualCanonicalizing(array_keys(PartnerMatrix::mcpTools()))
        ->and(McpHttp::message($response)['result'])->not->toHaveKey('nextCursor');
});

it('answers the resources and prompts methods with a JSON-RPC error and no result', function (string $method): void {
    $response = mcpAccessRpc(mcpAccessToken(), $method);
    $message = McpHttp::message($response);

    // None of these methods names a tool, a prompt or a resource, so no header of the request can be what refuses it.
    expect(McpHttp::isError($response))->toBeTrue()
        ->and($message['error']['code'] ?? null)->toBe(-32601)
        ->and($message)->not->toHaveKey('result');
})->with(['resources/list', 'resources/templates/list', 'prompts/list', 'completion/complete']);

it('describes every tool and every parameter in English printable ASCII', function (): void {
    $tools = McpHttp::message(McpHttp::list(mcpAccessToken()))['result']['tools'] ?? [];

    expect($tools)->toHaveCount(22);

    $descriptions = mcpAccessDescriptions($tools);

    expect(count($descriptions))->toBeGreaterThan(22);

    foreach ($descriptions as $label => $description) {
        expect([$label => preg_match('/^[\x20-\x7E]+$/', $description)])->toBe([$label => 1]);
    }
});

it('annotates remove_incident_row as destructive and every read tool as read-only', function (): void {
    $tools = McpHttp::message(McpHttp::list(mcpAccessToken()))['result']['tools'] ?? [];
    $byName = [];

    foreach ($tools as $tool) {
        $byName[(string) $tool['name']] = $tool['annotations'] ?? [];
    }

    expect($byName['remove_incident_row']['destructiveHint'] ?? null)->toBeTrue();

    foreach (PartnerMatrix::mcpTools() as $name => $row) {
        if ($name !== 'remove_incident_row') {
            expect([$name => $byName[$name]['destructiveHint'] ?? false])->toBe([$name => false]);
        }

        expect([$name => $byName[$name]['readOnlyHint'] ?? false])->toBe([$name => ! $row['write']]);
    }
});

it('keeps the tool areas of the matrix equal to the four MCP abilities of the token model', function (): void {
    $abilities = mcpAccessAbilities();
    $declared = array_values(array_unique(array_column(PartnerMatrix::mcpTools(), 'ability')));
    sort($abilities);
    sort($declared);

    expect($declared)->toBe($abilities)
        ->and(array_map(static fn (ApiAbility $ability): string => $ability->value, ApiAbility::mcp()))->toEqualCanonicalizing($abilities);
});
