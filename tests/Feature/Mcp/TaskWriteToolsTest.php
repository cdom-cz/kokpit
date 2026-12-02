<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Client;
use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Projects\Actions\CreateProject;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Tasks\Models\Task;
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
