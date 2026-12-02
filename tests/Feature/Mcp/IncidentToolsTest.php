<?php

declare(strict_types=1);

use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Enums\CauseState;
use App\Domain\Knowledge\Enums\FollowUpStatus;
use App\Domain\Knowledge\Enums\IncidentSeverity;
use App\Domain\Knowledge\Enums\IncidentStatus;
use App\Domain\Knowledge\Export\ArticleMarkdownExport;
use App\Domain\Knowledge\Models\IncidentAction;
use App\Domain\Knowledge\Models\IncidentCause;
use App\Domain\Knowledge\Models\IncidentFollowUp;
use App\Domain\Knowledge\Models\IncidentTimelineEntry;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Tag;
use App\Domain\Tasks\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Tests\Support\ApiFixtures;
use Tests\Support\KnowledgeFixtures;
use Tests\Support\McpHttp;
use Tests\Support\SecretFixtures;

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

/**
 * The stored rows of one list of an incident, in the order the tools read them.
 *
 * @param  class-string<Model>  $model
 * @return list<Model>
 */
function incidentToolsRows(string $model, string $incidentId): array
{
    return incidentToolsSystem(static fn (): array => $model::query()
        ->where('incident_id', $incidentId)
        ->orderBy('created_at')
        ->orderBy('id')
        ->get()
        ->all());
}

function incidentToolsActivityCount(string $event): int
{
    return DB::table('activity_log')->where('event', $event)->count();
}

/**
 * The arguments of a create_incident call with one row of each list, and two causes.
 *
 * @return array<string, mixed>
 */
function incidentToolsWithRows(): array
{
    return incidentToolsArguments([
        'causes' => [
            ['state' => 'hypothesis', 'text' => 'Ukázková hypotéza o přetížení fronty.'],
            ['state' => 'confirmed', 'text' => 'Potvrzená ukázková příčina: plný disk.'],
        ],
        'timeline' => [
            ['occurred_at' => '2026-11-30T21:20:00+01:00', 'text' => 'Ukázkový monitoring ohlásil chybu.'],
        ],
        'actions' => [
            ['text' => 'Ukázkové restartování služby.', 'taken_at' => '2026-11-30T21:40:00+01:00'],
        ],
        'follow_ups' => [
            ['title' => 'Ukázkové rozšíření disku', 'details' => 'Navýšit kapacitu.', 'due_date' => '2026-12-05'],
        ],
    ]);
}

it('creates the hub and its rows of every list in one call and counts them', function (): void {
    [, $token] = incidentToolsToken();

    $response = McpHttp::call($token, 'create_incident', incidentToolsWithRows());
    $structured = McpHttp::structured($response);
    $id = (string) $structured['article_id'];

    $causes = incidentToolsRows(IncidentCause::class, $id);
    $timeline = incidentToolsRows(IncidentTimelineEntry::class, $id);
    $actions = incidentToolsRows(IncidentAction::class, $id);
    $followUps = incidentToolsRows(IncidentFollowUp::class, $id);

    expect(McpHttp::isError($response))->toBeFalse()
        ->and($structured['rows'])->toBe(['causes' => 2, 'timeline' => 1, 'actions' => 1, 'follow_ups' => 1])
        ->and($causes)->toHaveCount(2)
        ->and($causes[0]->state)->toBe(CauseState::Hypothesis)
        ->and($causes[1]->state)->toBe(CauseState::Confirmed)
        ->and($causes[1]->text)->toBe('Potvrzená ukázková příčina: plný disk.')
        ->and($timeline)->toHaveCount(1)
        ->and($timeline[0]->occurred_at->utc()->format('Y-m-d H:i'))->toBe('2026-11-30 20:20')
        ->and($actions)->toHaveCount(1)
        ->and($actions[0]->taken_at?->utc()->format('Y-m-d H:i'))->toBe('2026-11-30 20:40')
        ->and($followUps)->toHaveCount(1)
        ->and($followUps[0]->due_date?->format('Y-m-d'))->toBe('2026-12-05')
        ->and($followUps[0]->status)->toBe(FollowUpStatus::Open);
});

it('returns the rows of a visible hub beside the unchanged export and never a task id', function (): void {
    [$admin, $token] = incidentToolsToken();

    $id = (string) McpHttp::structured(McpHttp::call($token, 'create_incident', incidentToolsWithRows()))['article_id'];
    $followUp = incidentToolsRows(IncidentFollowUp::class, $id)[0];
    $taskId = incidentToolsSystem(static fn (): string => (string) Task::factory()->create()->getKey());

    incidentToolsSystem(static fn (): bool => $followUp->forceFill(['task_id' => $taskId, 'task_linked_at' => CarbonImmutable::parse('2026-12-01 09:00:00', 'UTC')])->save());

    $read = McpHttp::call($token, 'get_article', ['article_id' => $id]);
    $rows = McpHttp::structured($read)['incident_rows'];
    $export = app(ArticleMarkdownExport::class)->handle($admin, $id);

    expect(McpHttp::text($read))->toBe($export)
        ->and(array_keys($rows))->toBe(['causes', 'timeline', 'actions', 'follow_ups'])
        ->and(array_column($rows['causes'], 'state'))->toBe(['hypothesis', 'confirmed'])
        ->and(array_column($rows['causes'], 'text'))->toBe(['Ukázková hypotéza o přetížení fronty.', 'Potvrzená ukázková příčina: plný disk.'])
        ->and($rows['causes'][0]['id'])->toBe((string) incidentToolsRows(IncidentCause::class, $id)[0]->getKey())
        ->and($rows['timeline'][0]['occurred_at'])->toBe('2026-11-30T20:20:00+00:00')
        ->and($rows['actions'][0]['taken_at'])->toBe('2026-11-30T20:40:00+00:00')
        ->and($rows['follow_ups'][0])->toBe([
            'id' => (string) $followUp->getKey(),
            'title' => 'Ukázkové rozšíření disku',
            'details' => 'Navýšit kapacitu.',
            'due_date' => '2026-12-05',
            'status' => 'open',
        ])
        ->and(json_encode(McpHttp::structured($read)))->not->toContain($taskId);
});

it('gives a general article no incident_rows key', function (): void {
    [, $token] = incidentToolsToken();
    $article = KnowledgeFixtures::article(['title' => 'Ukázkový obecný článek']);

    $read = McpHttp::call($token, 'get_article', ['article_id' => $article->getKey()]);

    expect(McpHttp::isError($read))->toBeFalse()
        ->and(McpHttp::structured($read))->not->toHaveKey('incident_rows');
});

it('refuses the whole incident for a secret in a later row and leaves no hub, no row, no activity and no consumed number', function (): void {
    [, $token] = incidentToolsToken();
    $secret = SecretFixtures::stripeLiveSecret();

    $before = McpHttp::structured(McpHttp::call($token, 'create_incident', incidentToolsArguments()));
    $countBefore = incidentToolsCount();
    $addedBefore = incidentToolsActivityCount('incident_entry_added');

    $refused = McpHttp::call($token, 'create_incident', incidentToolsArguments([
        'title' => 'Ukázkový incident s tajemstvím',
        'causes' => [
            ['state' => 'hypothesis', 'text' => 'Ukázková nevinná hypotéza.'],
            ['state' => 'confirmed', 'text' => 'Klíč je '.$secret],
        ],
    ]));

    $after = McpHttp::structured(McpHttp::call($token, 'create_incident', incidentToolsArguments()));

    expect(McpHttp::isError($refused))->toBeTrue()
        ->and(McpHttp::errorText($refused))->toContain(__('knowledge.guard.rules.stripe_secret'))
        ->and(incidentToolsCount())->toBe($countBefore + 1)
        ->and(incidentToolsSystem(static fn (): int => IncidentCause::query()->count()))->toBe(0)
        ->and(incidentToolsActivityCount('incident_entry_added'))->toBe($addedBefore)
        ->and(incidentToolsNumber($after['incident']))->toBe(incidentToolsNumber($before['incident']) + 1);

    foreach (SecretFixtures::needles($secret) as $needle) {
        expect($refused->getContent())->not->toContain($needle);
    }
});

it('refuses an ambiguous finding in a row too and stores nothing', function (): void {
    [, $token] = incidentToolsToken();
    $secret = SecretFixtures::passwordAssignment();

    $refused = McpHttp::call($token, 'create_incident', incidentToolsArguments([
        'actions' => [['text' => $secret]],
    ]));

    expect(McpHttp::isError($refused))->toBeTrue()
        ->and(McpHttp::errorText($refused))->toContain(__('knowledge.guard.rules.password_assignment'))
        ->and(incidentToolsCount())->toBe(0);

    foreach (SecretFixtures::needles($secret) as $needle) {
        expect($refused->getContent())->not->toContain($needle);
    }
});

it('keys a field error of a row with its list and index and writes nothing', function (): void {
    [, $token] = incidentToolsToken();

    $badState = McpHttp::call($token, 'create_incident', incidentToolsArguments([
        'causes' => [
            ['state' => 'hypothesis', 'text' => 'Ukázková hypotéza.'],
            ['state' => 'maybe', 'text' => 'Ukázková nejasná příčina.'],
        ],
    ]));
    $blankText = McpHttp::call($token, 'create_incident', incidentToolsArguments([
        'timeline' => [['occurred_at' => '2026-11-30T21:20:00+01:00', 'text' => '   ']],
    ]));

    expect(McpHttp::isError($badState))->toBeTrue()
        ->and(McpHttp::errorText($badState))->toContain('causes.1.state')
        ->and(McpHttp::isError($blankText))->toBeTrue()
        ->and(McpHttp::errorText($blankText))->toContain('timeline.0.text')
        ->and(incidentToolsCount())->toBe(0);
});

it('refuses a follow-up without a due date, a timeline entry without an offset and 51 causes in Czech', function (): void {
    [, $token] = incidentToolsToken();

    $noDue = McpHttp::call($token, 'create_incident', incidentToolsArguments([
        'follow_ups' => [['title' => 'Ukázkový úkol bez termínu']],
    ]));
    $noOffset = McpHttp::call($token, 'create_incident', incidentToolsArguments([
        'timeline' => [['occurred_at' => '2026-11-30T21:20:00', 'text' => 'Ukázková událost.']],
    ]));
    $tooMany = McpHttp::call($token, 'create_incident', incidentToolsArguments([
        'causes' => array_fill(0, 51, ['state' => 'hypothesis', 'text' => 'Ukázková hypotéza.']),
    ]));

    expect(McpHttp::isError($noDue))->toBeTrue()
        ->and(McpHttp::errorText($noDue))->toContain('follow_ups.0.due_date')
        ->and(McpHttp::isError($noOffset))->toBeTrue()
        ->and(McpHttp::errorText($noOffset))->toContain('timeline.0.occurred_at')
        ->and(McpHttp::isError($tooMany))->toBeTrue()
        ->and(McpHttp::errorText($tooMany))->toContain('causes')
        ->and(incidentToolsCount())->toBe(0);
});

it('ignores a folder sent to create_incident', function (): void {
    [, $token] = incidentToolsToken();
    $folder = KnowledgeFixtures::folder('Example folder');

    $response = McpHttp::call($token, 'create_incident', incidentToolsArguments(['folder_id' => $folder->getKey()]));
    $stored = incidentToolsStored((string) McpHttp::structured($response)['article_id']);

    expect(McpHttp::isError($response))->toBeFalse()
        ->and($stored->folder_id)->toBeNull();
});

it('creates one incident for two calls with the same idempotency key and arguments', function (): void {
    [, $token] = incidentToolsToken();
    $arguments = incidentToolsWithRows();
    $arguments['idempotency_key'] = 'incident-'.bin2hex(random_bytes(4));

    $first = McpHttp::structured(McpHttp::call($token, 'create_incident', $arguments));
    $second = McpHttp::structured(McpHttp::call($token, 'create_incident', $arguments));

    expect($second['incident'])->toBe($first['incident'])
        ->and($second['article_id'])->toBe($first['article_id'])
        ->and(incidentToolsCount())->toBe(1)
        ->and(incidentToolsSystem(static fn (): int => IncidentCause::query()->count()))->toBe(2);
});

it('stores a sensitive incident when mark_sensitive is true and then answers not found for it', function (): void {
    [, $token] = incidentToolsToken();

    $response = McpHttp::call($token, 'create_incident', incidentToolsWithRows() + ['mark_sensitive' => true]);
    $structured = McpHttp::structured($response);
    $read = McpHttp::call($token, 'get_article', ['article_id' => $structured['article_id']]);

    expect($structured['sensitive'])->toBeTrue()
        ->and(McpHttp::isError($read))->toBeTrue()
        ->and(McpHttp::errorText($read))->toBe(__('api.errors.not_found'));
});
