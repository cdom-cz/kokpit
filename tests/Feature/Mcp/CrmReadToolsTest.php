<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Client;
use App\Domain\Identity\ApiAbility;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Money\Money;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ApiFixtures;
use Tests\Support\FictionalCompanyId;
use Tests\Support\McpHttp;

/*
 * The CRM read tools over POST /mcp (Phase 24, MCP-05; D-21, D-22, D-23, D-24, PD-24-11): list_projects and get_project
 * here, the client and task tools further down. Every tool returns exactly what the REST lookup of /api/v1 returns for
 * the same rows, so each list is compared with the REST answer of the same Admin. Every value is fictional.
 */

/**
 * The two tokens of one Admin: crm:read for the MCP tools and time:read for the REST lookups they must agree with.
 *
 * @return array{mcp: string, rest: string}
 */
function crmReadToolsTokens(): array
{
    $admin = ApiFixtures::admin();

    return [
        'mcp' => ApiFixtures::token($admin, [ApiAbility::CrmRead->value]),
        'rest' => ApiFixtures::token($admin, ['time:read']),
    ];
}

/**
 * The data of a REST lookup answer. The guards are forgotten first, so the token of an earlier MCP call does not stay
 * the current token of the cached user.
 *
 * @return array<int|string, mixed>
 */
function crmReadToolsRest(string $token, string $url): array
{
    Auth::forgetGuards();

    $data = test()->withToken($token)->getJson($url)->assertOk()->json('data');

    return is_array($data) ? $data : [];
}

/**
 * Archives a model the way the application does (a soft delete), as a system run.
 */
function crmReadToolsArchive(object $model): void
{
    app(PartnerContext::class)->runAsSystem(static fn (): mixed => $model->delete());
}

/**
 * The items of a successful list tool call.
 *
 * @param  array<string, mixed>  $arguments
 * @return list<array<string, mixed>>
 */
function crmReadToolsItems(string $token, string $tool, array $arguments = []): array
{
    $response = McpHttp::call($token, $tool, $arguments);

    $response->assertOk();

    expect(McpHttp::isError($response))->toBeFalse();

    $items = McpHttp::structured($response)['items'] ?? [];

    return is_array($items) ? array_values($items) : [];
}

/**
 * The ids of a list of items, in order.
 *
 * @param  array<int|string, mixed>  $items
 * @return list<string>
 */
function crmReadToolsIds(array $items): array
{
    return array_values(array_map(static fn (array $item): string => (string) $item['id'], $items));
}

/**
 * Three selectable projects: two of the first client and one of the second.
 *
 * @return array{clients: array{0: Client, 1: Client}, projects: array{0: Project, 1: Project, 2: Project}}
 */
function crmReadToolsProjects(): array
{
    $first = ApiFixtures::client();
    $second = ApiFixtures::client();

    return [
        'clients' => [$first, $second],
        'projects' => [
            ApiFixtures::project($first, 'ALPHA'),
            ApiFixtures::project($first, 'BRAVO'),
            ApiFixtures::project($second, 'CHARLIE'),
        ],
    ];
}

/**
 * The text of the one Czech not-found answer.
 */
function crmReadToolsNotFound(): string
{
    return __('api.errors.not_found');
}

it('lists the projects with exactly the REST keys and in the REST order', function (): void {
    $tokens = crmReadToolsTokens();
    crmReadToolsProjects();

    $response = McpHttp::call($tokens['mcp'], 'list_projects');
    $response->assertOk();

    $structured = McpHttp::structured($response);
    $items = $structured['items'];

    expect(McpHttp::isError($response))->toBeFalse()
        ->and($items)->toBe(crmReadToolsRest($tokens['rest'], '/api/v1/projects'))
        ->and(array_keys($items[0]))->toBe(['id', 'client_id', 'key', 'name', 'status', 'priority'])
        ->and(crmReadToolsIds($items))->toHaveCount(3)
        ->and($structured['page'])->toBe(1)
        ->and($structured['per_page'])->toBe(20)
        ->and($structured['total'])->toBe(3)
        ->and($structured['last_page'])->toBe(1);
});

it('reads one project by its key and by its uuid exactly as the REST lookup returns it', function (): void {
    $tokens = crmReadToolsTokens();
    $fixture = crmReadToolsProjects();
    $project = $fixture['projects'][1];

    $byKey = McpHttp::call($tokens['mcp'], 'get_project', ['project' => 'BRAVO']);
    $byId = McpHttp::call($tokens['mcp'], 'get_project', ['project' => $project->id]);

    $byKey->assertOk();
    $byId->assertOk();

    expect(McpHttp::isError($byKey))->toBeFalse()
        ->and(McpHttp::structured($byKey))->toBe(crmReadToolsRest($tokens['rest'], '/api/v1/projects/BRAVO'))
        ->and(McpHttp::structured($byId))->toBe(crmReadToolsRest($tokens['rest'], '/api/v1/projects/'.$project->id))
        ->and(McpHttp::structured($byKey)['key'])->toBe('BRAVO');
});

it('never lists an archived project or the project of an archived client and answers not found on get', function (): void {
    $tokens = crmReadToolsTokens();
    $fixture = crmReadToolsProjects();
    $archivedProject = $fixture['projects'][0];
    $orphaned = $fixture['projects'][2];

    crmReadToolsArchive($archivedProject);
    crmReadToolsArchive($fixture['clients'][1]);

    expect(crmReadToolsIds(crmReadToolsItems($tokens['mcp'], 'list_projects')))->toBe([$fixture['projects'][1]->id]);

    foreach ([$archivedProject->key, $archivedProject->id, $orphaned->key, $orphaned->id, 'NOPE', (string) Str::uuid(), 'demo', 'not a key'] as $reference) {
        $response = McpHttp::call($tokens['mcp'], 'get_project', ['project' => $reference]);

        expect(McpHttp::isError($response))->toBeTrue()
            ->and(McpHttp::errorText($response))->toBe(crmReadToolsNotFound());
    }
});

it('filters projects by client, by status and by a name typed without diacritics', function (): void {
    $tokens = crmReadToolsTokens();
    $fixture = crmReadToolsProjects();
    [$alpha, $bravo, $charlie] = $fixture['projects'];

    DB::table('projects')->where('id', $bravo->id)->update(['status' => 'in_progress']);
    DB::table('projects')->where('id', $charlie->id)->update(['name' => 'Příliš žluťoučký projekt']);

    $byClient = crmReadToolsItems($tokens['mcp'], 'list_projects', ['client' => $fixture['clients'][0]->id]);
    $byStatus = crmReadToolsItems($tokens['mcp'], 'list_projects', ['status' => 'in_progress']);
    $byName = crmReadToolsItems($tokens['mcp'], 'list_projects', ['name' => 'prilis zlutoucky']);
    $notAClient = crmReadToolsItems($tokens['mcp'], 'list_projects', ['client' => 'not-a-uuid']);

    expect(crmReadToolsIds($byClient))->toBe(crmReadToolsIds(crmReadToolsRest($tokens['rest'], '/api/v1/projects?filter[client]='.$fixture['clients'][0]->id)))
        ->and(crmReadToolsIds($byClient))->toEqualCanonicalizing([$alpha->id, $bravo->id])
        ->and(crmReadToolsIds($byStatus))->toBe([$bravo->id])
        ->and(crmReadToolsIds($byName))->toBe([$charlie->id])
        ->and($notAClient)->toBe([]);
});

it('answers a Czech field error for a status that is not a project status', function (): void {
    $tokens = crmReadToolsTokens();

    $response = McpHttp::call($tokens['mcp'], 'list_projects', ['status' => 'nonsense']);

    expect(McpHttp::isError($response))->toBeTrue()
        ->and(McpHttp::errorText($response))->toContain('status')
        ->and(McpHttp::errorText($response))->toContain('Neplatné vstupní údaje');
});

it('hides list_projects and refuses its call for a token with only the knowledge ability', function (): void {
    $token = ApiFixtures::token(ApiFixtures::admin(), [ApiAbility::KnowledgeRead->value]);
    crmReadToolsProjects();

    $listed = McpHttp::list($token);
    $called = McpHttp::call($token, 'list_projects');

    $listed->assertOk();

    expect(McpHttp::toolNames($listed))->not->toContain('list_projects')
        ->and(McpHttp::isError($called))->toBeTrue();
});

/**
 * A client with the given name, created as a system run.
 *
 * @param  array<string, mixed>  $attributes
 */
function crmReadToolsClient(string $name, array $attributes = []): Client
{
    return app(PartnerContext::class)->runAsSystem(
        static fn (): Client => Client::factory()->create(['name' => $name, ...$attributes]),
    );
}

it('lists the clients with exactly id and name in the REST order and never an archived one', function (): void {
    $tokens = crmReadToolsTokens();
    $oldest = crmReadToolsClient('Example client one');
    $newest = crmReadToolsClient('Example client two');
    crmReadToolsArchive(crmReadToolsClient('Example client archived'));

    $items = crmReadToolsItems($tokens['mcp'], 'list_clients');

    expect($items)->toBe(crmReadToolsRest($tokens['rest'], '/api/v1/clients'))
        ->and(crmReadToolsIds($items))->toBe([$newest->id, $oldest->id])
        ->and(array_keys($items[0]))->toBe(['id', 'name']);
});

it('reads one client by its uuid exactly as the REST lookup returns it', function (): void {
    $tokens = crmReadToolsTokens();
    $client = crmReadToolsClient('Example client one');

    $response = McpHttp::call($tokens['mcp'], 'get_client', ['client' => $client->id]);
    $response->assertOk();

    expect(McpHttp::isError($response))->toBeFalse()
        ->and(McpHttp::structured($response))->toBe(crmReadToolsRest($tokens['rest'], '/api/v1/clients/'.$client->id))
        ->and(McpHttp::structured($response))->toBe(['id' => $client->id, 'name' => 'Example client one']);
});

it('answers not found for an archived client, an unknown uuid and a malformed value', function (): void {
    $tokens = crmReadToolsTokens();
    $archived = crmReadToolsClient('Example client archived');
    crmReadToolsArchive($archived);

    foreach ([$archived->id, (string) Str::uuid(), 'not-a-uuid'] as $reference) {
        $response = McpHttp::call($tokens['mcp'], 'get_client', ['client' => $reference]);

        expect(McpHttp::isError($response))->toBeTrue()
            ->and(McpHttp::errorText($response))->toBe(crmReadToolsNotFound());
    }
});

it('filters clients by a name that ignores case and diacritics and matches a percent sign literally', function (): void {
    $tokens = crmReadToolsTokens();
    $diacritics = crmReadToolsClient('Fiktivní klient');
    $percent = crmReadToolsClient('Example 50% off');
    crmReadToolsClient('Example other');

    expect(crmReadToolsIds(crmReadToolsItems($tokens['mcp'], 'list_clients', ['name' => 'FIKTIVNI KL'])))->toBe([$diacritics->id])
        ->and(crmReadToolsIds(crmReadToolsItems($tokens['mcp'], 'list_clients', ['name' => 'fiktivní'])))->toBe([$diacritics->id])
        ->and(crmReadToolsIds(crmReadToolsItems($tokens['mcp'], 'list_clients', ['name' => '%'])))->toBe([$percent->id])
        ->and(crmReadToolsItems($tokens['mcp'], 'list_clients', ['name' => 'nothing-like-this']))->toBe([]);
});

it('never lets a company number, an invoice address or a rate of a client reach the answer', function (): void {
    $tokens = crmReadToolsTokens();
    $companyNumber = FictionalCompanyId::valid();
    $invoiceEmail = implode('', ['billing-', bin2hex(random_bytes(3)), '@example', '.com']);
    $client = crmReadToolsClient('Example client one', [
        'company_number' => $companyNumber,
        'invoice_email' => $invoiceEmail,
        'hourly_rate' => Money::ofMinor(7777700, 'CZK'),
    ]);

    $list = McpHttp::call($tokens['mcp'], 'list_clients');
    $one = McpHttp::call($tokens['mcp'], 'get_client', ['client' => $client->id]);

    foreach ([$list, $one] as $response) {
        $text = McpHttp::text($response).json_encode(McpHttp::structured($response));

        expect($text)->not->toContain($companyNumber)
            ->and($text)->not->toContain($invoiceEmail)
            ->and($text)->not->toContain('rate')
            ->and($text)->not->toContain('email');
    }
});
