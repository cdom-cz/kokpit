<?php

declare(strict_types=1);

use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\ArchiveArticle;
use App\Domain\Knowledge\Actions\ChangeIncidentActions;
use App\Domain\Knowledge\Actions\ChangeIncidentCauses;
use App\Domain\Knowledge\Actions\ChangeIncidentFollowUps;
use App\Domain\Knowledge\Actions\ChangeIncidentTimeline;
use App\Domain\Knowledge\Enums\ArticleKind;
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
use App\Mcp\Support\IncidentRows;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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

/**
 * A visible incident hub with one row of each list, written through the row Actions of the panel.
 *
 * @return array{hub: KnowledgeArticle, cause: IncidentCause, timeline: IncidentTimelineEntry, action: IncidentAction, follow_up: IncidentFollowUp}
 */
function incidentToolsSeed(User $admin): array
{
    $hub = KnowledgeFixtures::incident(['title' => 'Ukázkový incident s řádky']);

    return [
        'hub' => $hub,
        'cause' => app(ChangeIncidentCauses::class)->add($admin, $hub, 'hypothesis', 'Ukázková původní hypotéza.'),
        'timeline' => app(ChangeIncidentTimeline::class)->add($admin, $hub, CarbonImmutable::parse('2026-11-30 20:20:00', 'UTC'), 'Ukázková původní událost.'),
        'action' => app(ChangeIncidentActions::class)->add($admin, $hub, 'Ukázkový původní zásah.', null),
        'follow_up' => app(ChangeIncidentFollowUps::class)->add($admin, $hub, 'Ukázkový původní úkol', 'Původní podrobnosti.', '2026-12-05'),
    ];
}

/**
 * The activity rows of an event on a hub, oldest first.
 *
 * @return list<object>
 */
function incidentToolsActivity(string $hubId, string $event): array
{
    return DB::table('activity_log')->where('subject_id', $hubId)->where('event', $event)->orderBy('created_at')->get()->all();
}

it('adds a timeline row to a visible hub and logs it with the source mcp, the token and no row text', function (): void {
    [$admin, $token] = incidentToolsToken();
    $this->actingAs($admin);
    $seed = incidentToolsSeed($admin);
    $hubId = (string) $seed['hub']->getKey();
    $text = 'Ukázková nová událost '.bin2hex(random_bytes(4));

    $response = McpHttp::call($token, 'add_incident_row', [
        'hub_id' => $hubId,
        'list' => 'timeline',
        'occurred_at' => '2026-11-30T21:30:00+01:00',
        'text' => $text,
    ]);
    $structured = McpHttp::structured($response);
    $read = McpHttp::structured(McpHttp::call($token, 'get_article', ['article_id' => $hubId]));
    $rows = array_values(array_filter(
        incidentToolsActivity($hubId, 'incident_entry_added'),
        static fn (object $row): bool => $row->source === 'mcp',
    ));
    $last = $rows[0];
    $properties = (array) json_decode((string) $last->properties, true);
    $everything = DB::table('activity_log')->get()->map(static fn (object $row): string => json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))->implode("\n");

    expect(McpHttp::isError($response))->toBeFalse()
        ->and($structured['hub_id'])->toBe($hubId)
        ->and($structured['list'])->toBe('timeline')
        ->and($rows)->toHaveCount(1)
        ->and($structured['row']['text'])->toBe($text)
        ->and($structured['row']['occurred_at'])->toBe('2026-11-30T20:30:00+00:00')
        ->and(array_column($read['incident_rows']['timeline'], 'id'))->toContain($structured['row']['id'])
        ->and($last->source)->toBe('mcp')
        ->and($last->causer_id)->toBe($admin->getKey())
        ->and($properties['token_id'])->toBe(explode('|', $token)[0])
        ->and($everything)->not->toContain($text);
});

it('adds a cause, an action and a follow-up to a visible hub', function (): void {
    [$admin, $token] = incidentToolsToken();
    $this->actingAs($admin);
    $hubId = (string) incidentToolsSeed($admin)['hub']->getKey();

    $cause = McpHttp::structured(McpHttp::call($token, 'add_incident_row', ['hub_id' => $hubId, 'list' => 'causes', 'state' => 'ruled_out', 'text' => 'Ukázková vyloučená příčina.']));
    $action = McpHttp::structured(McpHttp::call($token, 'add_incident_row', ['hub_id' => $hubId, 'list' => 'actions', 'text' => 'Ukázkový nový zásah.', 'taken_at' => '2026-11-30T22:00:00+01:00']));
    $followUp = McpHttp::structured(McpHttp::call($token, 'add_incident_row', ['hub_id' => $hubId, 'list' => 'follow_ups', 'title' => 'Ukázkový nový úkol', 'due_date' => '2026-12-10', 'status' => 'cancelled']));

    expect($cause['row']['state'])->toBe('ruled_out')
        ->and($action['row']['taken_at'])->toBe('2026-11-30T21:00:00+00:00')
        ->and($followUp['row'])->toMatchArray(['title' => 'Ukázkový nový úkol', 'details' => null, 'due_date' => '2026-12-10', 'status' => 'cancelled'])
        ->and(incidentToolsRows(IncidentCause::class, $hubId))->toHaveCount(2)
        ->and(incidentToolsRows(IncidentAction::class, $hubId))->toHaveCount(2)
        ->and(incidentToolsRows(IncidentFollowUp::class, $hubId))->toHaveCount(2);
});

it('changes only the given fields of a cause and of a follow-up', function (): void {
    [$admin, $token] = incidentToolsToken();
    $this->actingAs($admin);
    $seed = incidentToolsSeed($admin);
    $hubId = (string) $seed['hub']->getKey();

    $cause = McpHttp::structured(McpHttp::call($token, 'update_incident_row', [
        'hub_id' => $hubId,
        'list' => 'causes',
        'row_id' => (string) $seed['cause']->getKey(),
        'state' => 'ruled_out',
    ]));
    $followUp = McpHttp::structured(McpHttp::call($token, 'update_incident_row', [
        'hub_id' => $hubId,
        'list' => 'follow_ups',
        'row_id' => (string) $seed['follow_up']->getKey(),
        'status' => 'done',
    ]));
    $changed = incidentToolsRows(IncidentFollowUp::class, $hubId)[0];

    expect($cause['row']['state'])->toBe('ruled_out')
        ->and($cause['row']['text'])->toBe('Ukázková původní hypotéza.')
        ->and($followUp['row'])->toBe([
            'id' => (string) $seed['follow_up']->getKey(),
            'title' => 'Ukázkový původní úkol',
            'details' => 'Původní podrobnosti.',
            'due_date' => '2026-12-05',
            'status' => 'done',
        ])
        ->and($changed->status)->toBe(FollowUpStatus::Done)
        ->and($changed->title)->toBe('Ukázkový původní úkol');
});

it('clears the details of a follow-up and the time of an action when they are sent as null', function (): void {
    [$admin, $token] = incidentToolsToken();
    $this->actingAs($admin);
    $seed = incidentToolsSeed($admin);
    $hubId = (string) $seed['hub']->getKey();

    McpHttp::call($token, 'update_incident_row', ['hub_id' => $hubId, 'list' => 'actions', 'row_id' => (string) $seed['action']->getKey(), 'taken_at' => '2026-11-30T22:00:00+01:00']);
    $action = McpHttp::structured(McpHttp::call($token, 'update_incident_row', ['hub_id' => $hubId, 'list' => 'actions', 'row_id' => (string) $seed['action']->getKey(), 'taken_at' => null]));
    $followUp = McpHttp::structured(McpHttp::call($token, 'update_incident_row', ['hub_id' => $hubId, 'list' => 'follow_ups', 'row_id' => (string) $seed['follow_up']->getKey(), 'details' => null]));

    expect($action['row']['taken_at'])->toBeNull()
        ->and($action['row']['text'])->toBe('Ukázkový původní zásah.')
        ->and($followUp['row']['details'])->toBeNull()
        ->and($followUp['row']['title'])->toBe('Ukázkový původní úkol');
});

it('does not write a row of a hub that turned sensitive after the tool resolved it', function (): void {
    [$admin] = incidentToolsToken();
    $this->actingAs($admin);
    $seed = incidentToolsSeed($admin);
    $hubId = (string) $seed['hub']->getKey();
    $causeId = (string) $seed['cause']->getKey();
    $hub = IncidentRows::visibleHub($hubId);

    incidentToolsSystem(static fn (): int => KnowledgeArticle::query()->whereKey($hubId)->update(['sensitive' => true]));

    $update = static fn (): Model => app(IncidentRows::class)->update($admin, $hub, 'causes', $causeId, ['text' => 'Ukázkový text po zneviditelnění.']);
    $stored = incidentToolsRows(IncidentCause::class, $hubId)[0];

    expect($hub)->toBeInstanceOf(KnowledgeArticle::class)
        ->and($update)->toThrow(ModelNotFoundException::class)
        ->and($stored->text)->toBe('Ukázková původní hypotéza.')
        ->and(incidentToolsActivity($hubId, 'incident_entry_changed'))->toHaveCount(0);
});

it('does not write a row of a hub that was archived after the tool resolved it', function (): void {
    [$admin] = incidentToolsToken();
    $this->actingAs($admin);
    $seed = incidentToolsSeed($admin);
    $hubId = (string) $seed['hub']->getKey();
    $rowId = (string) $seed['follow_up']->getKey();
    $hub = IncidentRows::visibleHub($hubId);

    app(ArchiveArticle::class)->handle($admin, $seed['hub']);

    $update = static fn (): Model => app(IncidentRows::class)->update($admin, $hub, 'follow_ups', $rowId, ['title' => 'Ukázkový název po archivaci']);
    $stored = incidentToolsRows(IncidentFollowUp::class, $hubId)[0];

    expect($hub)->toBeInstanceOf(KnowledgeArticle::class)
        ->and($update)->toThrow(ModelNotFoundException::class)
        ->and($stored->title)->toBe('Ukázkový původní úkol')
        ->and(incidentToolsActivity($hubId, 'incident_entry_changed'))->toHaveCount(0);
});

it('logs a change without any row text', function (): void {
    [$admin, $token] = incidentToolsToken();
    $this->actingAs($admin);
    $seed = incidentToolsSeed($admin);
    $hubId = (string) $seed['hub']->getKey();
    $text = 'Ukázkový nový text události '.bin2hex(random_bytes(4));

    $response = McpHttp::call($token, 'update_incident_row', ['hub_id' => $hubId, 'list' => 'timeline', 'row_id' => (string) $seed['timeline']->getKey(), 'text' => $text]);
    $rows = incidentToolsActivity($hubId, 'incident_entry_changed');
    $everything = DB::table('activity_log')->get()->map(static fn (object $row): string => json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))->implode("\n");

    expect(McpHttp::isError($response))->toBeFalse()
        ->and($rows)->toHaveCount(1)
        ->and($rows[0]->source)->toBe('mcp')
        ->and($everything)->not->toContain($text);
});

it('removes an action with the audited removal and lists the tool as destructive', function (): void {
    [$admin, $token] = incidentToolsToken();
    $this->actingAs($admin);
    $seed = incidentToolsSeed($admin);
    $hubId = (string) $seed['hub']->getKey();
    $rowId = (string) $seed['action']->getKey();

    $response = McpHttp::call($token, 'remove_incident_row', ['hub_id' => $hubId, 'list' => 'actions', 'row_id' => $rowId]);
    $read = McpHttp::structured(McpHttp::call($token, 'get_article', ['article_id' => $hubId]));
    $rows = incidentToolsActivity($hubId, 'incident_entry_removed');
    $tools = McpHttp::message(McpHttp::list($token))['result']['tools'];
    $tool = collect($tools)->firstWhere('name', 'remove_incident_row');

    expect(McpHttp::isError($response))->toBeFalse()
        ->and(McpHttp::structured($response))->toBe(['hub_id' => $hubId, 'list' => 'actions', 'row_id' => $rowId, 'removed' => true])
        ->and($read['incident_rows']['actions'])->toBe([])
        ->and(incidentToolsRows(IncidentAction::class, $hubId))->toBe([])
        ->and($rows)->toHaveCount(1)
        ->and($rows[0]->source)->toBe('mcp')
        ->and(json_encode($rows[0], JSON_UNESCAPED_UNICODE))->not->toContain('původní zásah')
        ->and($tool['annotations']['destructiveHint'])->toBeTrue()
        ->and(collect($tools)->firstWhere('name', 'add_incident_row')['annotations']['destructiveHint'] ?? false)->toBeFalse();
});

it('keeps the task of a removed follow-up', function (): void {
    [$admin, $token] = incidentToolsToken();
    $this->actingAs($admin);
    $seed = incidentToolsSeed($admin);
    $taskId = incidentToolsSystem(static fn (): string => (string) Task::factory()->create()->getKey());

    incidentToolsSystem(static fn (): bool => $seed['follow_up']->forceFill(['task_id' => $taskId, 'task_linked_at' => CarbonImmutable::parse('2026-12-01 09:00:00', 'UTC')])->save());

    $response = McpHttp::call($token, 'remove_incident_row', ['hub_id' => (string) $seed['hub']->getKey(), 'list' => 'follow_ups', 'row_id' => (string) $seed['follow_up']->getKey()]);

    expect(McpHttp::isError($response))->toBeFalse()
        ->and(incidentToolsSystem(static fn (): bool => Task::query()->whereKey($taskId)->exists()))->toBeTrue();
});

it('refuses a secret in a row text on add and on update, names the rule, and changes nothing', function (): void {
    [$admin, $token] = incidentToolsToken();
    $this->actingAs($admin);
    $seed = incidentToolsSeed($admin);
    $hubId = (string) $seed['hub']->getKey();
    $blocking = SecretFixtures::stripeLiveSecret();
    $ambiguous = SecretFixtures::passwordAssignment();

    $addBlocking = McpHttp::call($token, 'add_incident_row', ['hub_id' => $hubId, 'list' => 'actions', 'text' => 'Klíč je '.$blocking]);
    $addAmbiguous = McpHttp::call($token, 'add_incident_row', ['hub_id' => $hubId, 'list' => 'follow_ups', 'title' => 'Ukázka', 'details' => $ambiguous, 'due_date' => '2026-12-05']);
    $update = McpHttp::call($token, 'update_incident_row', ['hub_id' => $hubId, 'list' => 'causes', 'row_id' => (string) $seed['cause']->getKey(), 'text' => $ambiguous]);

    expect(McpHttp::errorText($addBlocking))->toContain(__('knowledge.guard.rules.stripe_secret'))
        ->and(McpHttp::errorText($addAmbiguous))->toContain(__('knowledge.guard.rules.password_assignment'))
        ->and(McpHttp::errorText($update))->toContain(__('knowledge.guard.rules.password_assignment'))
        ->and(incidentToolsRows(IncidentAction::class, $hubId))->toHaveCount(1)
        ->and(incidentToolsRows(IncidentFollowUp::class, $hubId))->toHaveCount(1)
        ->and(incidentToolsRows(IncidentCause::class, $hubId)[0]->text)->toBe('Ukázková původní hypotéza.')
        ->and(incidentToolsStored($hubId)->sensitive)->toBeFalse();

    foreach ([$addBlocking, $addAmbiguous, $update] as $response) {
        foreach ([...SecretFixtures::needles($blocking), ...SecretFixtures::needles($ambiguous)] as $needle) {
            expect($response->getContent())->not->toContain($needle);
        }
    }
});

it('answers not found for every row tool aimed at a hidden hub, a non-hub or a malformed id and changes nothing', function (): void {
    [$admin, $token] = incidentToolsToken();
    $this->actingAs($admin);
    $seed = incidentToolsSeed($admin);
    $rowId = (string) $seed['cause']->getKey();

    $targets = [
        'sensitive' => (string) KnowledgeFixtures::incident(['sensitive' => true])->getKey(),
        'archived' => (string) KnowledgeFixtures::archived(['kind' => ArticleKind::Incident, 'title' => 'Archivovaný ukázkový incident'])->getKey(),
        'general' => (string) KnowledgeFixtures::article(['title' => 'Ukázkový obecný článek'])->getKey(),
        'sub-page' => (string) KnowledgeFixtures::incidentPage($seed['hub'])->getKey(),
        'unknown' => (string) Str::uuid(),
        'malformed' => 'ne-uuid',
    ];

    foreach ($targets as $label => $hubId) {
        $calls = [
            McpHttp::call($token, 'add_incident_row', ['hub_id' => $hubId, 'list' => 'causes', 'state' => 'hypothesis', 'text' => 'Ukázková hypotéza.']),
            McpHttp::call($token, 'update_incident_row', ['hub_id' => $hubId, 'list' => 'causes', 'row_id' => $rowId, 'text' => 'Změněný text.']),
            McpHttp::call($token, 'remove_incident_row', ['hub_id' => $hubId, 'list' => 'causes', 'row_id' => $rowId]),
        ];

        foreach ($calls as $call) {
            expect([$label => McpHttp::isError($call)])->toBe([$label => true])
                ->and([$label => McpHttp::errorText($call)])->toBe([$label => __('api.errors.not_found')]);
        }
    }

    expect(incidentToolsRows(IncidentCause::class, (string) $seed['hub']->getKey()))->toHaveCount(1)
        ->and(incidentToolsRows(IncidentCause::class, (string) $seed['hub']->getKey())[0]->text)->toBe('Ukázková původní hypotéza.')
        ->and(incidentToolsSystem(static fn (): int => IncidentCause::query()->count()))->toBe(1);
});

it('does not touch a row of another hub, an unknown row or a malformed row id', function (): void {
    [$admin, $token] = incidentToolsToken();
    $this->actingAs($admin);
    $seed = incidentToolsSeed($admin);
    $other = incidentToolsSeed($admin);
    $hubId = (string) $seed['hub']->getKey();
    $foreign = (string) $other['cause']->getKey();

    foreach ([$foreign, (string) Str::uuid(), 'ne-uuid'] as $rowId) {
        $update = McpHttp::call($token, 'update_incident_row', ['hub_id' => $hubId, 'list' => 'causes', 'row_id' => $rowId, 'text' => 'Změněný text.']);
        $remove = McpHttp::call($token, 'remove_incident_row', ['hub_id' => $hubId, 'list' => 'causes', 'row_id' => $rowId]);

        expect(McpHttp::isError($update))->toBeTrue()
            ->and(McpHttp::errorText($update))->toBe(__('api.errors.not_found'))
            ->and(McpHttp::isError($remove))->toBeTrue()
            ->and(McpHttp::errorText($remove))->toBe(__('api.errors.not_found'));
    }

    expect(incidentToolsRows(IncidentCause::class, (string) $other['hub']->getKey())[0]->text)->toBe('Ukázková původní hypotéza.')
        ->and(incidentToolsRows(IncidentCause::class, $hubId))->toHaveCount(1);
});

it('adds one row for two add_incident_row calls with the same idempotency key', function (): void {
    [$admin, $token] = incidentToolsToken();
    $this->actingAs($admin);
    $hubId = (string) incidentToolsSeed($admin)['hub']->getKey();
    $arguments = ['hub_id' => $hubId, 'list' => 'causes', 'state' => 'hypothesis', 'text' => 'Ukázková opakovaná hypotéza.', 'idempotency_key' => 'row-'.bin2hex(random_bytes(4))];

    $first = McpHttp::structured(McpHttp::call($token, 'add_incident_row', $arguments));
    $second = McpHttp::structured(McpHttp::call($token, 'add_incident_row', $arguments));

    expect($second['row']['id'])->toBe($first['row']['id'])
        ->and(incidentToolsRows(IncidentCause::class, $hubId))->toHaveCount(2);
});

it('refuses a list that is nothing and a row without its required fields in Czech', function (): void {
    [$admin, $token] = incidentToolsToken();
    $this->actingAs($admin);
    $seed = incidentToolsSeed($admin);
    $hubId = (string) $seed['hub']->getKey();

    $nonsense = McpHttp::call($token, 'add_incident_row', ['hub_id' => $hubId, 'list' => 'nonsense', 'text' => 'Ukázka.']);
    $noState = McpHttp::call($token, 'add_incident_row', ['hub_id' => $hubId, 'list' => 'causes', 'text' => 'Ukázková příčina bez stavu.']);
    $badStatus = McpHttp::call($token, 'update_incident_row', ['hub_id' => $hubId, 'list' => 'follow_ups', 'row_id' => (string) $seed['follow_up']->getKey(), 'status' => 'paused']);

    expect(McpHttp::isError($nonsense))->toBeTrue()
        ->and(McpHttp::errorText($nonsense))->toContain('list')
        ->and(McpHttp::isError($noState))->toBeTrue()
        ->and(McpHttp::errorText($noState))->toContain('state')
        ->and(McpHttp::isError($badStatus))->toBeTrue()
        ->and(McpHttp::errorText($badStatus))->toContain('status')
        ->and(incidentToolsRows(IncidentCause::class, $hubId))->toHaveCount(1);
});

it('hides the three row tools from a knowledge:read-only token and refuses their calls', function (): void {
    [$admin, $token] = incidentToolsToken([ApiAbility::KnowledgeRead]);
    $this->actingAs($admin);
    $seed = incidentToolsSeed($admin);
    $hubId = (string) $seed['hub']->getKey();

    $names = McpHttp::toolNames(McpHttp::list($token));
    $add = McpHttp::call($token, 'add_incident_row', ['hub_id' => $hubId, 'list' => 'causes', 'state' => 'hypothesis', 'text' => 'Ukázka.']);
    $remove = McpHttp::call($token, 'remove_incident_row', ['hub_id' => $hubId, 'list' => 'causes', 'row_id' => (string) $seed['cause']->getKey()]);

    expect($names)->not->toContain('add_incident_row')
        ->and($names)->not->toContain('update_incident_row')
        ->and($names)->not->toContain('remove_incident_row')
        ->and(McpHttp::isError($add))->toBeTrue()
        ->and(McpHttp::isError($remove))->toBeTrue()
        ->and(incidentToolsRows(IncidentCause::class, $hubId))->toHaveCount(1);
});

it('lists the four incident tools for a knowledge:write token', function (): void {
    [, $token] = incidentToolsToken([ApiAbility::KnowledgeWrite]);

    expect(McpHttp::toolNames(McpHttp::list($token)))->toContain('create_incident', 'add_incident_row', 'update_incident_row', 'remove_incident_row');
});
