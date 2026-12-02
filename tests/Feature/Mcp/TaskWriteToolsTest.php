<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Client;
use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Projects\Actions\CreateProject;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Tasks\Actions\AddTaskComment;
use App\Domain\Tasks\Actions\CreateTask;
use App\Domain\Tasks\Actions\UpdateTaskDescription;
use App\Domain\Tasks\Models\Task;
use App\Domain\Tasks\Models\TaskComment;
use App\Domain\Tasks\Notifications\TaskChangedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Support\ApiFixtures;
use Tests\Support\Canary;
use Tests\Support\McpHttp;

/*
 * create_task, update_task and add_task_comment over POST /mcp (Phase 24, MCP-06, MCP-07; D-28 to D-31, PD-24-12):
 * an Admin's token with crm:write works on tasks through the panel's Actions CreateTask, UpdateTask and AddTaskComment.
 * Every title, text and name is fictional; the project keys are fictional too.
 */

/**
 * A token of a fresh Admin with the given abilities (crm:write by default).
 *
 * @param  list<ApiAbility>  $abilities
 * @return array{0: User, 1: string}
 */
function taskWriteToolsToken(array $abilities = [ApiAbility::CrmWrite]): array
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
function taskWriteToolsSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

function taskWriteToolsStored(string $id): Task
{
    return taskWriteToolsSystem(static fn (): Task => Task::query()->withTrashed()->findOrFail($id));
}

function taskWriteToolsCount(): int
{
    return taskWriteToolsSystem(static fn (): int => Task::query()->withTrashed()->count());
}

/**
 * The number after the dash of a KEY-N reference.
 */
function taskWriteToolsNumber(mixed $reference): int
{
    return (int) substr((string) $reference, (int) strrpos((string) $reference, '-') + 1);
}

/**
 * A client-visible project of the client, written through the domain Action.
 */
function taskWriteToolsVisibleProject(Client $client): Project
{
    return taskWriteToolsSystem(static fn (): Project => app(CreateProject::class)->handle($client, [
        'name' => Canary::canary('project'),
        'key' => Canary::projectKey(),
        'billing_type' => 'hourly',
        'client_visible' => true,
    ]));
}

/**
 * The raw activity rows of an event of the subject, oldest first.
 *
 * @return list<object>
 */
function taskWriteToolsActivity(string $subjectId, string $event): array
{
    return DB::table('activity_log')
        ->where('subject_id', $subjectId)
        ->where('event', $event)
        ->orderBy('created_at')
        ->get()
        ->all();
}

it('creates a task in a project named by key and returns the next reference with the REST task fields', function (): void {
    [, $token] = taskWriteToolsToken();
    $project = ApiFixtures::project(ApiFixtures::client(), 'DEMO');

    $first = McpHttp::call($token, 'create_task', ['project' => 'DEMO', 'title' => 'Ukázkový úkol jedna']);
    $second = McpHttp::call($token, 'create_task', ['project' => $project->getKey(), 'title' => 'Ukázkový úkol dva']);

    $one = McpHttp::structured($first);
    $two = McpHttp::structured($second);

    expect(McpHttp::isError($first))->toBeFalse()
        ->and(array_keys($one))->toBe(['id', 'project_id', 'reference', 'title', 'status', 'priority'])
        ->and($one['reference'])->toStartWith('DEMO-')
        ->and($one['project_id'])->toBe($project->getKey())
        ->and($one['title'])->toBe('Ukázkový úkol jedna')
        ->and($two['reference'])->toBe('DEMO-'.(taskWriteToolsNumber($one['reference']) + 1))
        ->and(taskWriteToolsStored((string) $one['id'])->reference)->toBe($one['reference']);
});

it('stores the description as escaped paragraphs and never as markup', function (): void {
    [, $token] = taskWriteToolsToken();
    ApiFixtures::project(ApiFixtures::client(), 'DEMO');

    $response = McpHttp::call($token, 'create_task', [
        'project' => 'DEMO',
        'title' => 'Ukázkový úkol s popisem',
        'description' => "Řádek <b>jedna</b>\n\nDruhý odstavec",
    ]);

    $description = (string) taskWriteToolsStored((string) McpHttp::structured($response)['id'])->description;

    expect(McpHttp::isError($response))->toBeFalse()
        ->and(substr_count($description, '<p>'))->toBe(2)
        ->and($description)->toContain('&lt;b&gt;jedna&lt;/b&gt;')
        ->and($description)->not->toContain('<b>')
        ->and($description)->toContain('Druhý odstavec');
});

it('refuses an empty title in Czech and the next valid create still gets the next number', function (): void {
    [, $token] = taskWriteToolsToken();
    ApiFixtures::project(ApiFixtures::client(), 'DEMO');

    $first = McpHttp::structured(McpHttp::call($token, 'create_task', ['project' => 'DEMO', 'title' => 'Ukázkový úkol']));
    $empty = McpHttp::call($token, 'create_task', ['project' => 'DEMO', 'title' => '   ']);
    $next = McpHttp::structured(McpHttp::call($token, 'create_task', ['project' => 'DEMO', 'title' => 'Další ukázkový úkol']));

    expect(McpHttp::isError($empty))->toBeTrue()
        ->and(McpHttp::errorText($empty))->toContain('title')
        ->and(taskWriteToolsCount())->toBe(2)
        ->and(taskWriteToolsNumber($next['reference']))->toBe(taskWriteToolsNumber($first['reference']) + 1);
});

it('returns the first task for a retry with the same key and arguments and uses one number only', function (): void {
    [, $token] = taskWriteToolsToken();
    ApiFixtures::project(ApiFixtures::client(), 'DEMO');
    $arguments = ['project' => 'DEMO', 'title' => 'Ukázkový opakovaný úkol', 'idempotency_key' => 'example-key-'.bin2hex(random_bytes(4))];

    $first = McpHttp::structured(McpHttp::call($token, 'create_task', $arguments));
    $again = McpHttp::structured(McpHttp::call($token, 'create_task', $arguments));
    $after = McpHttp::structured(McpHttp::call($token, 'create_task', ['project' => 'DEMO', 'title' => 'Úkol po opakování']));

    expect($again)->toBe($first)
        ->and(taskWriteToolsCount())->toBe(2)
        ->and(taskWriteToolsNumber($after['reference']))->toBe(taskWriteToolsNumber($first['reference']) + 1);
});

it('answers not found for an archived project, an unknown key and a malformed key', function (): void {
    [, $token] = taskWriteToolsToken();
    $archived = ApiFixtures::project(ApiFixtures::client(), 'OLDX');
    $archived->delete();

    foreach (['OLDX', 'NOPE', 'not a key!', (string) Str::uuid()] as $reference) {
        $response = McpHttp::call($token, 'create_task', ['project' => $reference, 'title' => 'Ukázkový úkol']);

        expect(McpHttp::isError($response))->toBeTrue()
            ->and(McpHttp::errorText($response))->toBe(__('api.errors.not_found'));
    }

    expect(taskWriteToolsCount())->toBe(0);
});

it('creates a subtask for a parent of the same project and refuses a parent of another project', function (): void {
    [, $token] = taskWriteToolsToken();
    $client = ApiFixtures::client();
    $project = ApiFixtures::project($client, 'DEMO');
    $parent = ApiFixtures::task($project);
    $foreign = ApiFixtures::task(ApiFixtures::project($client, 'OTHR'));

    $sub = McpHttp::call($token, 'create_task', ['project' => 'DEMO', 'title' => 'Ukázkový podúkol', 'parent_task' => $parent->reference]);
    $refused = McpHttp::call($token, 'create_task', ['project' => 'DEMO', 'title' => 'Podúkol jinam', 'parent_task' => $foreign->reference]);

    $stored = taskWriteToolsStored((string) McpHttp::structured($sub)['id']);

    expect(McpHttp::isError($sub))->toBeFalse()
        ->and($stored->depth)->toBe(1)
        ->and($stored->parent_id)->toBe($parent->getKey())
        ->and(McpHttp::isError($refused))->toBeTrue()
        ->and(McpHttp::errorText($refused))->toContain(__('kokpit.tasks.errors.parent_other_project'));
});

it('logs the create with the source mcp and the token id, holding no description text, and notifies nobody', function (): void {
    Notification::fake();
    [$admin, $token] = taskWriteToolsToken();
    ApiFixtures::project(ApiFixtures::client(), 'DEMO');
    $line = 'Ukázková věta '.bin2hex(random_bytes(4));

    $response = McpHttp::call($token, 'create_task', ['project' => 'DEMO', 'title' => 'Ukázkový úkol', 'description' => $line]);
    $id = (string) McpHttp::structured($response)['id'];

    $rows = taskWriteToolsActivity($id, 'created');
    $everything = DB::table('activity_log')->get()->map(static fn (object $row): string => json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))->implode("\n");

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->source)->toBe('mcp')
        ->and($rows[0]->causer_id)->toBe($admin->getKey())
        ->and((array) json_decode((string) $rows[0]->properties, true))->toHaveKey('token_id', explode('|', $token)[0])
        ->and($everything)->not->toContain($line);

    Notification::assertNothingSent();
});

it('hides create_task from a crm:read-only token and creates nothing for its call', function (): void {
    [, $token] = taskWriteToolsToken([ApiAbility::CrmRead]);
    ApiFixtures::project(ApiFixtures::client(), 'DEMO');

    $list = McpHttp::list($token);
    $call = McpHttp::call($token, 'create_task', ['project' => 'DEMO', 'title' => 'Ukázkový úkol']);

    expect(McpHttp::toolNames($list))->not->toContain('create_task')
        ->and(McpHttp::isError($call))->toBeTrue()
        ->and(taskWriteToolsCount())->toBe(0);
});

/**
 * A task of the project written through the domain Action as a fresh Admin, in a system run.
 *
 * @param  array<string, mixed>  $data
 */
function taskWriteToolsTask(Project $project, array $data = []): Task
{
    $admin = ApiFixtures::admin();

    return taskWriteToolsSystem(static fn (): Task => app(CreateTask::class)->handle($admin, $project, ['title' => 'Ukázkový úkol', ...$data])->refresh());
}

/**
 * The task as stored now, read without the partner scope.
 */
function taskWriteToolsFresh(Task $task): Task
{
    return taskWriteToolsStored((string) $task->getKey());
}

/**
 * The description_fingerprint of the task as the AI client reads it with get_task (needs crm:read on the token).
 */
function taskWriteToolsFingerprint(string $token, Task $task): string
{
    $response = McpHttp::call($token, 'get_task', ['task' => $task->reference]);

    return (string) McpHttp::structured($response)['description_fingerprint'];
}

/**
 * Changes the description as another writer would, through the panel's guarded Action, based on the stored text.
 */
function taskWriteToolsOtherWriterChanges(Task $task, string $html): void
{
    $admin = ApiFixtures::admin();

    taskWriteToolsSystem(static fn (): Task => app(UpdateTaskDescription::class)->handle(
        $admin,
        taskWriteToolsFresh($task),
        $html,
        UpdateTaskDescription::fingerprint(taskWriteToolsFresh($task)->description),
    ));
}

it('changes only the status when only the status is sent and returns the REST task fields', function (): void {
    [, $token] = taskWriteToolsToken();
    $project = ApiFixtures::project(ApiFixtures::client(), 'DEMO');
    $task = taskWriteToolsTask($project, [
        'title' => 'Ukázkový úkol ke změně',
        'description' => '<p>Původní popis</p>',
        'start_date' => '2026-03-01',
        'due_date' => '2026-03-10',
        'tags' => ['ukázka'],
    ]);

    $response = McpHttp::call($token, 'update_task', ['task' => $task->reference, 'status' => 'in_progress']);
    $structured = McpHttp::structured($response);
    $stored = taskWriteToolsFresh($task);

    expect(McpHttp::isError($response))->toBeFalse()
        ->and(array_keys($structured))->toBe(['id', 'project_id', 'reference', 'title', 'status', 'priority'])
        ->and($structured['status'])->toBe('in_progress')
        ->and($stored->status->value)->toBe('in_progress')
        ->and($stored->title)->toBe('Ukázkový úkol ke změně')
        ->and($stored->description)->toBe($task->description)
        ->and($stored->start_date?->toDateString())->toBe('2026-03-01')
        ->and($stored->due_date?->toDateString())->toBe('2026-03-10')
        ->and(taskWriteToolsSystem(static fn (): array => $stored->tagsWithType('task')->pluck('name')->all()))->toBe(['ukázka']);
});

it('tells a Partner requester of a status change exactly as the panel Action does', function (): void {
    [, $token] = taskWriteToolsToken();
    $client = ApiFixtures::client();
    $project = taskWriteToolsVisibleProject($client);
    $partner = Canary::partnerFor((string) $client->getKey());
    $task = taskWriteToolsTask($project, ['requester_id' => $partner->getKey()]);

    Notification::fake();

    $response = McpHttp::call($token, 'update_task', ['task' => $task->reference, 'status' => 'in_progress']);

    expect(McpHttp::isError($response))->toBeFalse();

    Notification::assertSentToTimes($partner, TaskChangedNotification::class, 1);
    Notification::assertSentTo($partner, TaskChangedNotification::class, static fn (TaskChangedNotification $notification, array $channels): bool => $channels === ['mail', 'database']);
});

it('ignores prices, the internal note, the estimate and the board flag sent next to a title', function (): void {
    [, $token] = taskWriteToolsToken();
    $task = taskWriteToolsTask(ApiFixtures::project(ApiFixtures::client(), 'DEMO'));

    $response = McpHttp::call($token, 'update_task', [
        'task' => $task->reference,
        'title' => 'Nový ukázkový název',
        'hourly_rate' => '1500',
        'billing_type' => 'fixed_price',
        'fixed_price' => '9000',
        'estimate_hours' => '12',
        'internal_note' => 'Ukázková poznámka',
        'hidden_on_board' => true,
    ]);

    $stored = taskWriteToolsFresh($task);

    expect(McpHttp::isError($response))->toBeFalse()
        ->and($stored->title)->toBe('Nový ukázkový název')
        ->and(DB::table('task_billing')->where('task_id', $task->getKey())->count())->toBe(0)
        ->and($stored->hidden_on_board)->toBeFalse();
});

it('clears a due date with null and refuses a due date before the start date without writing anything', function (): void {
    [, $token] = taskWriteToolsToken();
    $project = ApiFixtures::project(ApiFixtures::client(), 'DEMO');
    $cleared = taskWriteToolsTask($project, ['start_date' => '2026-03-01', 'due_date' => '2026-03-10']);
    $ordered = taskWriteToolsTask($project, ['start_date' => '2026-03-01', 'due_date' => '2026-03-10', 'title' => 'Úkol s pořadím dat']);

    $clear = McpHttp::call($token, 'update_task', ['task' => $cleared->reference, 'due_date' => null]);
    $refused = McpHttp::call($token, 'update_task', ['task' => $ordered->reference, 'title' => 'Jiný název', 'start_date' => '2026-05-01', 'due_date' => '2026-04-01']);

    expect(McpHttp::isError($clear))->toBeFalse()
        ->and(taskWriteToolsFresh($cleared)->due_date)->toBeNull()
        ->and(taskWriteToolsFresh($cleared)->start_date?->toDateString())->toBe('2026-03-01')
        ->and(McpHttp::isError($refused))->toBeTrue()
        ->and(McpHttp::errorText($refused))->toContain(__('kokpit.tasks.errors.dates_order'))
        ->and(taskWriteToolsFresh($ordered)->title)->toBe('Úkol s pořadím dat')
        ->and(taskWriteToolsFresh($ordered)->due_date?->toDateString())->toBe('2026-03-10');
});

it('replaces the description with escaped paragraphs from plain text based on the fingerprint of get_task', function (): void {
    [, $token] = taskWriteToolsToken([ApiAbility::CrmRead, ApiAbility::CrmWrite]);
    $task = taskWriteToolsTask(ApiFixtures::project(ApiFixtures::client(), 'DEMO'), ['description' => '<p>Původní popis</p>']);
    $fingerprint = taskWriteToolsFingerprint($token, $task);

    $response = McpHttp::call($token, 'update_task', [
        'task' => $task->reference,
        'description' => "První <i>řádek</i>\nDruhý řádek\n\nNový odstavec",
        'description_based_on' => $fingerprint,
    ]);

    $description = (string) taskWriteToolsFresh($task)->description;

    expect($fingerprint)->toBe(UpdateTaskDescription::fingerprint($task->description))
        ->and(McpHttp::isError($response))->toBeFalse()
        ->and(array_keys(McpHttp::structured($response)))->toBe(['id', 'project_id', 'reference', 'title', 'status', 'priority'])
        ->and(substr_count($description, '<p>'))->toBe(2)
        ->and($description)->toContain('&lt;i&gt;řádek&lt;/i&gt;')
        ->and($description)->not->toContain('<i>')
        ->and($description)->not->toContain('Původní popis');
});

it('refuses a description based on a description that changed since the read and rolls back the whole call', function (): void {
    [, $token] = taskWriteToolsToken([ApiAbility::CrmRead, ApiAbility::CrmWrite]);
    $task = taskWriteToolsTask(ApiFixtures::project(ApiFixtures::client(), 'DEMO'), ['title' => 'Původní ukázkový název', 'description' => '<p>Původní popis</p>']);
    $fingerprint = taskWriteToolsFingerprint($token, $task);

    taskWriteToolsOtherWriterChanges($task, '<p>Text napsaný mezitím</p>');
    $written = (string) taskWriteToolsFresh($task)->description;

    $response = McpHttp::call($token, 'update_task', [
        'task' => $task->reference,
        'title' => 'Nový ukázkový název',
        'status' => 'in_progress',
        'description' => 'Slepě přepsaný text',
        'description_based_on' => $fingerprint,
    ]);

    $stored = taskWriteToolsFresh($task);

    expect($written)->toContain('Text napsaný mezitím')
        ->and(McpHttp::isError($response))->toBeTrue()
        ->and(McpHttp::errorText($response))->toContain('description_based_on')
        ->and(McpHttp::errorText($response))->toContain(__('mcp.errors.task_description_stale'))
        ->and($stored->description)->toBe($written)
        ->and($stored->title)->toBe('Původní ukázkový název')
        ->and($stored->status->value)->toBe($task->status->value);
});

it('refuses a description without a fingerprint or with a malformed one and writes nothing', function (): void {
    [, $token] = taskWriteToolsToken([ApiAbility::CrmRead, ApiAbility::CrmWrite]);
    $task = taskWriteToolsTask(ApiFixtures::project(ApiFixtures::client(), 'DEMO'), ['title' => 'Původní ukázkový název', 'description' => '<p>Původní popis</p>']);

    $missing = McpHttp::call($token, 'update_task', ['task' => $task->reference, 'title' => 'Jiný název', 'description' => 'Nový text']);
    $nullMissing = McpHttp::call($token, 'update_task', ['task' => $task->reference, 'description' => null]);
    $malformed = McpHttp::call($token, 'update_task', ['task' => $task->reference, 'description' => 'Nový text', 'description_based_on' => 'not-a-fingerprint']);
    $upper = McpHttp::call($token, 'update_task', ['task' => $task->reference, 'description' => 'Nový text', 'description_based_on' => strtoupper(taskWriteToolsFingerprint($token, $task))]);

    $stored = taskWriteToolsFresh($task);

    expect(McpHttp::isError($missing))->toBeTrue()
        ->and(McpHttp::errorText($missing))->toContain(__('mcp.errors.task_description_based_on_required'))
        ->and(McpHttp::isError($nullMissing))->toBeTrue()
        ->and(McpHttp::errorText($nullMissing))->toContain(__('mcp.errors.task_description_based_on_required'))
        ->and(McpHttp::isError($malformed))->toBeTrue()
        ->and(McpHttp::errorText($malformed))->toContain('description_based_on')
        ->and(McpHttp::isError($upper))->toBeTrue()
        ->and($stored->description)->toBe($task->description)
        ->and($stored->title)->toBe('Původní ukázkový název');
});

it('clears the description with null and a valid fingerprint and needs no fingerprint without a description', function (): void {
    [, $token] = taskWriteToolsToken([ApiAbility::CrmRead, ApiAbility::CrmWrite]);
    $task = taskWriteToolsTask(ApiFixtures::project(ApiFixtures::client(), 'DEMO'), ['description' => '<p>Původní popis</p>']);
    $fingerprint = taskWriteToolsFingerprint($token, $task);

    $renamed = McpHttp::call($token, 'update_task', ['task' => $task->reference, 'title' => 'Přejmenovaný ukázkový úkol']);
    $cleared = McpHttp::call($token, 'update_task', ['task' => $task->reference, 'description' => null, 'description_based_on' => $fingerprint]);
    $stored = taskWriteToolsFresh($task);

    expect(McpHttp::isError($renamed))->toBeFalse()
        ->and(McpHttp::isError($cleared))->toBeFalse()
        ->and($stored->description)->toBeNull()
        ->and($stored->title)->toBe('Přejmenovaný ukázkový úkol')
        ->and(taskWriteToolsFingerprint($token, $task))->toBe(UpdateTaskDescription::fingerprint(null));
});

it('logs one description_changed row with the source mcp and the token id, holds no description text and notifies nobody', function (): void {
    [$admin, $token] = taskWriteToolsToken([ApiAbility::CrmRead, ApiAbility::CrmWrite]);
    $client = ApiFixtures::client();
    $partner = Canary::partnerFor((string) $client->getKey());
    $task = taskWriteToolsTask(taskWriteToolsVisibleProject($client), ['requester_id' => $partner->getKey(), 'description' => '<p>Původní popis</p>']);
    $fingerprint = taskWriteToolsFingerprint($token, $task);
    $line = 'Ukázková věta '.bin2hex(random_bytes(4));

    Notification::fake();

    $response = McpHttp::call($token, 'update_task', ['task' => $task->reference, 'description' => $line, 'description_based_on' => $fingerprint]);

    $rows = taskWriteToolsActivity((string) $task->getKey(), 'description_changed');
    $everything = DB::table('activity_log')->get()->map(static fn (object $row): string => json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))->implode("\n");

    expect(McpHttp::isError($response))->toBeFalse()
        ->and(taskWriteToolsFresh($task)->description)->toContain($line)
        ->and($rows)->toHaveCount(1)
        ->and($rows[0]->source)->toBe('mcp')
        ->and($rows[0]->causer_id)->toBe($admin->getKey())
        ->and((array) json_decode((string) $rows[0]->properties, true))->toHaveKey('token_id', explode('|', $token)[0])
        ->and($everything)->not->toContain($line);

    Notification::assertNothingSent();
});

it('answers not found for an archived task, an unknown reference and a malformed value', function (): void {
    [, $token] = taskWriteToolsToken();
    $project = ApiFixtures::project(ApiFixtures::client(), 'DEMO');
    $archived = taskWriteToolsTask($project, ['title' => 'Archivovaný ukázkový úkol']);
    $archived->delete();

    foreach ([$archived->reference, 'DEMO-9999', 'not a reference!', (string) Str::uuid()] as $reference) {
        $response = McpHttp::call($token, 'update_task', ['task' => $reference, 'title' => 'Nový název']);

        expect(McpHttp::isError($response))->toBeTrue()
            ->and(McpHttp::errorText($response))->toBe(__('api.errors.not_found'));
    }

    expect(taskWriteToolsFresh($archived)->title)->toBe('Archivovaný ukázkový úkol');
});

it('logs the update with the source mcp and the token id, holding no description text', function (): void {
    [$admin, $token] = taskWriteToolsToken([ApiAbility::CrmRead, ApiAbility::CrmWrite]);
    $task = taskWriteToolsTask(ApiFixtures::project(ApiFixtures::client(), 'DEMO'));
    $line = 'Ukázková věta '.bin2hex(random_bytes(4));
    $fingerprint = taskWriteToolsFingerprint($token, $task);

    McpHttp::call($token, 'update_task', ['task' => $task->reference, 'title' => 'Přejmenovaný ukázkový úkol', 'description' => $line, 'description_based_on' => $fingerprint])->assertOk();

    $rows = taskWriteToolsActivity((string) $task->getKey(), 'updated');
    $everything = DB::table('activity_log')->get()->map(static fn (object $row): string => json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))->implode("\n");

    expect($rows)->not->toBeEmpty()
        ->and($rows[0]->source)->toBe('mcp')
        ->and($rows[0]->causer_id)->toBe($admin->getKey())
        ->and((array) json_decode((string) $rows[0]->properties, true))->toHaveKey('token_id', explode('|', $token)[0])
        ->and($everything)->not->toContain($line);
});

/**
 * Every comment row of the task, read without the partner scope.
 *
 * @return list<TaskComment>
 */
function taskWriteToolsComments(Task $task): array
{
    return taskWriteToolsSystem(static fn (): array => TaskComment::query()->where('task_id', $task->getKey())->orderBy('created_at')->get()->all());
}

it('stores one internal non-escalation comment of the Admin and returns its id, task and time', function (): void {
    [$admin, $token] = taskWriteToolsToken();
    $task = taskWriteToolsTask(ApiFixtures::project(ApiFixtures::client(), 'DEMO'));

    $response = McpHttp::call($token, 'add_task_comment', ['task' => $task->reference, 'body' => "První řádek\nDruhý řádek\n\nNový odstavec"]);
    $structured = McpHttp::structured($response);
    $comments = taskWriteToolsComments($task);

    expect(McpHttp::isError($response))->toBeFalse()
        ->and(array_keys($structured))->toBe(['comment_id', 'task_id', 'internal', 'created_at'])
        ->and($structured['task_id'])->toBe($task->getKey())
        ->and($structured['internal'])->toBeTrue()
        ->and($structured['created_at'])->toEndWith('Z')
        ->and($comments)->toHaveCount(1)
        ->and($comments[0]->getKey())->toBe($structured['comment_id'])
        ->and($comments[0]->is_internal)->toBeTrue()
        ->and($comments[0]->is_escalation)->toBeFalse()
        ->and($comments[0]->author_id)->toBe($admin->getKey())
        ->and(substr_count($comments[0]->body, '<p>'))->toBe(2);
});

it('never shows the comment to the Partner and never notifies the Partner', function (): void {
    [$admin, $token] = taskWriteToolsToken();
    $client = ApiFixtures::client();
    $project = taskWriteToolsVisibleProject($client);
    $partner = Canary::partnerFor((string) $client->getKey());
    $task = taskWriteToolsTask($project, ['requester_id' => $partner->getKey()]);
    $visible = app(AddTaskComment::class)->handle($admin, $task, '<p>Viditelný ukázkový komentář</p>');

    Notification::fake();

    $response = McpHttp::call($token, 'add_task_comment', ['task' => $task->reference, 'body' => 'Interní ukázková poznámka']);

    test()->actingAs($partner);

    $seen = TaskComment::query()->where('task_id', $task->getKey())->pluck('id')->all();

    expect(McpHttp::isError($response))->toBeFalse()
        ->and($seen)->toBe([$visible->getKey()])
        ->and(taskWriteToolsComments($task))->toHaveCount(2);

    Notification::assertNothingSent();
});

it('writes no activity row for a comment', function (): void {
    [, $token] = taskWriteToolsToken();
    $task = taskWriteToolsTask(ApiFixtures::project(ApiFixtures::client(), 'DEMO'));
    $before = DB::table('activity_log')->count();

    $response = McpHttp::call($token, 'add_task_comment', ['task' => $task->reference, 'body' => 'Ukázkový komentář bez záznamu']);
    $id = (string) McpHttp::structured($response)['comment_id'];

    expect(McpHttp::isError($response))->toBeFalse()
        ->and(DB::table('activity_log')->count())->toBe($before)
        ->and(DB::table('activity_log')->where('subject_id', $id)->count())->toBe(0);
});

it('stores markup as escaped text and refuses an empty body in Czech', function (): void {
    [, $token] = taskWriteToolsToken();
    $task = taskWriteToolsTask(ApiFixtures::project(ApiFixtures::client(), 'DEMO'));

    $markup = McpHttp::call($token, 'add_task_comment', ['task' => $task->reference, 'body' => '<script>x</script>']);
    $empty = McpHttp::call($token, 'add_task_comment', ['task' => $task->reference, 'body' => "  \n "]);

    $comments = taskWriteToolsComments($task);

    expect(McpHttp::isError($markup))->toBeFalse()
        ->and($comments)->toHaveCount(1)
        ->and($comments[0]->body)->toContain('&lt;script&gt;')
        ->and($comments[0]->body)->not->toContain('<script>')
        ->and(McpHttp::isError($empty))->toBeTrue()
        ->and(McpHttp::errorText($empty))->toContain('body');
});

it('writes one comment for two calls with the same idempotency key', function (): void {
    [, $token] = taskWriteToolsToken();
    $task = taskWriteToolsTask(ApiFixtures::project(ApiFixtures::client(), 'DEMO'));
    $arguments = ['task' => $task->reference, 'body' => 'Ukázkový opakovaný komentář', 'idempotency_key' => 'example-key-'.bin2hex(random_bytes(4))];

    $first = McpHttp::structured(McpHttp::call($token, 'add_task_comment', $arguments));
    $again = McpHttp::structured(McpHttp::call($token, 'add_task_comment', $arguments));

    expect($again)->toBe($first)
        ->and(taskWriteToolsComments($task))->toHaveCount(1);
});

it('answers not found for an archived task and an unknown reference and writes nothing', function (): void {
    [, $token] = taskWriteToolsToken();
    $project = ApiFixtures::project(ApiFixtures::client(), 'DEMO');
    $archived = taskWriteToolsTask($project);
    $archived->delete();

    foreach ([$archived->reference, 'DEMO-9999'] as $reference) {
        $response = McpHttp::call($token, 'add_task_comment', ['task' => $reference, 'body' => 'Ukázkový komentář']);

        expect(McpHttp::isError($response))->toBeTrue()
            ->and(McpHttp::errorText($response))->toBe(__('api.errors.not_found'));
    }

    expect(taskWriteToolsComments($archived))->toHaveCount(0);
});

it('lists exactly the three task tools to a crm:write token and none of them to a crm:read token', function (): void {
    [, $writeToken] = taskWriteToolsToken();
    [, $readToken] = taskWriteToolsToken([ApiAbility::CrmRead]);
    $task = taskWriteToolsTask(ApiFixtures::project(ApiFixtures::client(), 'DEMO'));

    $written = McpHttp::toolNames(McpHttp::list($writeToken));
    $read = McpHttp::toolNames(McpHttp::list($readToken));
    $call = McpHttp::call($readToken, 'add_task_comment', ['task' => $task->reference, 'body' => 'Ukázkový komentář']);

    expect($written)->toEqualCanonicalizing(['create_task', 'update_task', 'add_task_comment'])
        ->and($read)->not->toContain('create_task')
        ->and($read)->not->toContain('update_task')
        ->and($read)->not->toContain('add_task_comment')
        ->and(McpHttp::isError($call))->toBeTrue()
        ->and(taskWriteToolsComments($task))->toHaveCount(0);
});

it('advertises null for description, start_date and due_date of update_task in tools/list', function (): void {
    [, $token] = taskWriteToolsToken();

    $tools = McpHttp::message(McpHttp::list($token))['result']['tools'] ?? [];
    $update = array_values(array_filter(is_array($tools) ? $tools : [], static fn (mixed $tool): bool => is_array($tool) && ($tool['name'] ?? null) === 'update_task'));

    expect($update)->toHaveCount(1);

    $properties = $update[0]['inputSchema']['properties'] ?? [];

    expect($properties['description']['type'] ?? null)->toBe(['string', 'null'])
        ->and($properties['start_date']['type'] ?? null)->toBe(['string', 'null'])
        ->and($properties['due_date']['type'] ?? null)->toBe(['string', 'null'])
        ->and($properties['title']['type'] ?? null)->toBe('string');
});

it('states the link and list read contract in the description parameter of update_task in tools/list', function (): void {
    [, $token] = taskWriteToolsToken();

    $tools = McpHttp::message(McpHttp::list($token))['result']['tools'] ?? [];
    $update = array_values(array_filter(is_array($tools) ? $tools : [], static fn (mixed $tool): bool => is_array($tool) && ($tool['name'] ?? null) === 'update_task'));

    expect($update)->toHaveCount(1)
        ->and($update[0]['inputSchema']['properties']['description']['description'] ?? '')->toContain('label (url)');
});
