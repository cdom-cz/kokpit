<?php

declare(strict_types=1);

use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Enums\IncidentSeverity;
use App\Domain\Knowledge\Enums\IncidentStatus;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Tag;
use Illuminate\Support\Facades\DB;
use Tests\Support\ApiFixtures;
use Tests\Support\McpHttp;

/*
 * create_incident, add_incident_row, update_incident_row and remove_incident_row over POST /mcp (Phase 24, MCP-02,
 * MCP-03, MCP-07; D-09, D-12, D-14, D-15, D-19, PD-24-13, PD-24-19): an Admin's token with knowledge:write creates an
 * incident hub with its metadata and rows through SaveArticle and the row Actions of the panel, and keeps the rows of
 * a visible hub current. Helpers carry the prefix `incidentTools`, because Pest loads every test file into one
 * namespace. Every title, text and name is fictional; secret-shaped text comes from SecretFixtures, assembled at runtime.
 */

/**
 * A token of a fresh Admin with knowledge:read and knowledge:write by default.
 *
 * @param  list<ApiAbility>  $abilities
 * @return array{0: User, 1: string}
 */
function incidentToolsToken(array $abilities = [ApiAbility::KnowledgeRead, ApiAbility::KnowledgeWrite]): array
{
    $admin = ApiFixtures::admin();

    return [$admin, ApiFixtures::token($admin, array_map(static fn (ApiAbility $ability): string => $ability->value, $abilities))];
}

/**
 * Runs the callback as the system, so the partner scope never hides a row the test wants to inspect.
 *
 * @template TReturn
 *
 * @param  Closure(): TReturn  $callback
 * @return TReturn
 */
function incidentToolsSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

function incidentToolsStored(string $id): KnowledgeArticle
{
    return incidentToolsSystem(static fn (): KnowledgeArticle => KnowledgeArticle::query()->withTrashed()->findOrFail($id));
}

function incidentToolsCount(): int
{
    return incidentToolsSystem(static fn (): int => KnowledgeArticle::query()->withTrashed()->count());
}

/**
 * The arguments of a valid create_incident call; the given ones win.
 *
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function incidentToolsArguments(array $changes = []): array
{
    return [
        'title' => 'Ukázkový výpadek služby',
        'body' => "Krátký popis ukázkového výpadku.\n",
        'occurred_at' => '2026-11-30T21:15:00+01:00',
        'occurred_timezone' => 'Europe/Prague',
        'severity' => 'sev2',
        'incident_status' => 'open',
        'affected_system' => 'Ukázkový systém',
        ...$changes,
    ];
}

/**
 * The number of an incident reference such as INC-0007.
 */
function incidentToolsNumber(mixed $reference): int
{
    preg_match('/^INC-(\d{4,})$/', (string) $reference, $matches);

    return (int) ($matches[1] ?? 0);
}

it('creates an incident with its metadata, a client and tags and returns the next INC number', function (): void {
    [, $token] = incidentToolsToken();
    $client = ApiFixtures::client();

    $response = McpHttp::call($token, 'create_incident', incidentToolsArguments([
        'client_id' => $client->getKey(),
        'tags' => ['ukázka', 'výpadek'],
    ]));

    $response->assertOk();

    $structured = McpHttp::structured($response);
    $stored = incidentToolsStored((string) $structured['article_id']);
    $tags = incidentToolsSystem(static fn (): array => $stored->tagsWithType('knowledge')
        ->map(static fn (Tag $tag): string => (string) $tag->name)->sort()->values()->all());

    expect(McpHttp::isError($response))->toBeFalse()
        ->and($structured['kind'])->toBe('incident')
        ->and((string) $structured['incident'])->toMatch('/^INC-\d{4,}$/')
        ->and($structured['incident'])->toBe($stored->incidentReference())
        ->and($structured['version'])->toBe(1)
        ->and($structured['redaction_no'])->toBe($stored->redaction_no)
        ->and($structured['sensitive'])->toBeFalse()
        ->and($stored->occurred_at->utc()->format('Y-m-d H:i'))->toBe('2026-11-30 20:15')
        ->and($stored->occurred_timezone)->toBe('Europe/Prague')
        ->and($stored->severity)->toBe(IncidentSeverity::Sev2)
        ->and($stored->incident_status)->toBe(IncidentStatus::Open)
        ->and($stored->affected_system)->toBe('Ukázkový systém')
        ->and($stored->client_id)->toBe($client->getKey())
        ->and($stored->folder_id)->toBeNull()
        ->and($tags)->toBe(['ukázka', 'výpadek']);
});

it('lets a knowledge:read token read the created incident as its export afterwards', function (): void {
    [, $token] = incidentToolsToken();

    $created = McpHttp::call($token, 'create_incident', incidentToolsArguments());
    $id = (string) McpHttp::structured($created)['article_id'];

    $read = McpHttp::call($token, 'get_article', ['article_id' => $id]);
    $text = McpHttp::text($read);

    expect(McpHttp::isError($read))->toBeFalse()
        ->and(McpHttp::structured($read)['kind'])->toBe('incident')
        ->and($text)->toContain('Ukázkový výpadek služby')
        ->and($text)->toContain('sev2')
        ->and($text)->toContain('open')
        ->and($text)->toContain(McpHttp::structured($created)['incident']);
});

it('gives the next incident the next number', function (): void {
    [, $token] = incidentToolsToken();

    $first = McpHttp::structured(McpHttp::call($token, 'create_incident', incidentToolsArguments()));
    $second = McpHttp::structured(McpHttp::call($token, 'create_incident', incidentToolsArguments(['title' => 'Druhý ukázkový výpadek'])));

    expect(incidentToolsNumber($second['incident']))->toBe(incidentToolsNumber($first['incident']) + 1);
});

it('logs the create with the source mcp and the token, holding neither the title nor the affected system', function (): void {
    [$admin, $token] = incidentToolsToken();
    $title = 'Ukázkový název '.bin2hex(random_bytes(4));
    $system = 'Ukázkový systém '.bin2hex(random_bytes(4));

    $response = McpHttp::call($token, 'create_incident', incidentToolsArguments(['title' => $title, 'affected_system' => $system]));
    $id = (string) McpHttp::structured($response)['article_id'];

    $rows = DB::table('activity_log')->where('subject_id', $id)->where('event', 'created')->get();
    $properties = (array) json_decode((string) $rows[0]->properties, true);
    $everything = DB::table('activity_log')->get()->map(static fn (object $row): string => json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))->implode("\n");

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->source)->toBe('mcp')
        ->and($rows[0]->causer_id)->toBe($admin->getKey())
        ->and($properties['token_id'])->toBe(explode('|', $token)[0])
        ->and($everything)->not->toContain($title)
        ->and($everything)->not->toContain($system);
});

it('refuses a missing affected system, an unknown zone and an unknown severity in Czech and consumes no number', function (): void {
    [, $token] = incidentToolsToken();

    $withoutSystem = McpHttp::call($token, 'create_incident', incidentToolsArguments(['affected_system' => null]));
    $unknownZone = McpHttp::call($token, 'create_incident', incidentToolsArguments(['occurred_timezone' => 'Mars/Olympus']));
    $badSeverity = McpHttp::call($token, 'create_incident', incidentToolsArguments(['severity' => 'sev9']));
    $withoutOffset = McpHttp::call($token, 'create_incident', incidentToolsArguments(['occurred_at' => '2026-11-30T21:15:00']));

    $first = McpHttp::structured(McpHttp::call($token, 'create_incident', incidentToolsArguments()));
    $second = McpHttp::structured(McpHttp::call($token, 'create_incident', incidentToolsArguments()));

    expect(McpHttp::isError($withoutSystem))->toBeTrue()
        ->and(McpHttp::errorText($withoutSystem))->toContain('affected_system')
        ->and(McpHttp::isError($unknownZone))->toBeTrue()
        ->and(McpHttp::errorText($unknownZone))->toContain(__('knowledge.incidents.errors.timezone_unknown'))
        ->and(McpHttp::isError($badSeverity))->toBeTrue()
        ->and(McpHttp::errorText($badSeverity))->toContain(__('knowledge.incidents.errors.severity_invalid'))
        ->and(McpHttp::isError($withoutOffset))->toBeTrue()
        ->and(McpHttp::errorText($withoutOffset))->toContain('occurred_at')
        ->and(incidentToolsCount())->toBe(2)
        ->and(incidentToolsNumber($second['incident']))->toBe(incidentToolsNumber($first['incident']) + 1);
});

it('hides create_incident from a knowledge:read-only token and refuses its call', function (): void {
    [, $token] = incidentToolsToken([ApiAbility::KnowledgeRead]);

    $list = McpHttp::list($token);
    $call = McpHttp::call($token, 'create_incident', incidentToolsArguments());

    expect(McpHttp::toolNames($list))->not->toContain('create_incident')
        ->and(McpHttp::isError($call))->toBeTrue()
        ->and(incidentToolsCount())->toBe(0);
});

it('lists create_incident for a knowledge:write token', function (): void {
    [, $token] = incidentToolsToken([ApiAbility::KnowledgeWrite]);

    expect(McpHttp::toolNames(McpHttp::list($token)))->toContain('create_incident');
});
