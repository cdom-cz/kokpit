<?php

declare(strict_types=1);

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\CreateTaskFromFollowUp;
use App\Domain\Knowledge\Actions\FollowUpTaskResult;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Models\IncidentFollowUp;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Activity;
use App\Domain\Tasks\Actions\UpdateTask;
use App\Domain\Tasks\Models\Task;
use App\Filament\Partner\Resources\PartnerTaskResource\Pages\ViewPartnerTask;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;

/*
 * Turning a follow-up of an incident into a Kokpit task (INC-05; D-12, D-13, D-14, D-19; planning decisions PD-3 and
 * PD-4). The task gets only the texts the dialog passes, the follow-up keeps a plain link and nothing else, and a second
 * press never makes a second task. Every text is fictional. Helpers carry the prefix `followUpTask`, because Pest loads
 * every test file into one namespace.
 */

/**
 * Runs the callback without the Partner scope, to write and read what the tests assert on.
 *
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
function followUpTaskSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

/**
 * An open project of a fresh client, client-visible by default.
 *
 * @param  array<string, mixed>  $attributes
 */
function followUpTaskProject(array $attributes = []): Project
{
    return followUpTaskSystem(static fn (): Project => Project::factory()->visible()->create($attributes));
}

/**
 * A follow-up row of the incident, written as the system (the row Actions of the hub are a later plan).
 *
 * @param  array<string, mixed>  $attributes
 */
function followUpTaskRow(KnowledgeArticle $hub, array $attributes = []): IncidentFollowUp
{
    return followUpTaskSystem(static function () use ($hub, $attributes): IncidentFollowUp {
        $row = new IncidentFollowUp;
        $row->forceFill([
            'incident_id' => $hub->getKey(),
            'title' => 'Example follow-up title',
            'details' => 'Example follow-up details',
            ...$attributes,
        ])->save();

        return $row->refresh();
    });
}

/**
 * The stored follow-up, read again.
 */
function followUpTaskReload(IncidentFollowUp $row): IncidentFollowUp
{
    return followUpTaskSystem(static fn (): IncidentFollowUp => IncidentFollowUp::query()->findOrFail($row->getKey()));
}

/**
 * The stored task, archived ones included.
 */
function followUpTaskStored(string $id): Task
{
    return followUpTaskSystem(static fn (): Task => Task::query()->withTrashed()->findOrFail($id));
}

/**
 * The number of tasks of the project, archived ones included.
 */
function followUpTaskCount(Project $project): int
{
    return followUpTaskSystem(static fn (): int => Task::query()->withTrashed()->where('project_id', $project->getKey())->count());
}

/**
 * The `follow_up_task_created` rows of the hub.
 *
 * @return list<Activity>
 */
function followUpTaskActivity(KnowledgeArticle $hub): array
{
    return followUpTaskSystem(static fn (): array => Activity::query()
        ->where('subject_id', $hub->getKey())
        ->where('event', 'follow_up_task_created')
        ->get()
        ->all());
}

/**
 * Presses the button with the dialog's values.
 */
function followUpTaskPress(KnowledgeArticle $hub, IncidentFollowUp $row, Project $project, string $title = 'Example rotate keys', ?string $description = "First paragraph.\n\nSecond paragraph.", ?string $dueDate = '2026-12-10'): FollowUpTaskResult
{
    $actor = auth()->user();
    assert($actor instanceof User);

    return app(CreateTaskFromFollowUp::class)->handle($actor, $hub, $row->getKey(), $project->getKey(), $title, $description, $dueDate);
}

/**
 * The field keys of the validation error a press ends with, or null when it ends differently.
 *
 * @param  Closure(): mixed  $press
 * @return list<string>|null
 */
function followUpTaskFieldErrors(Closure $press): ?array
{
    try {
        $press();
    } catch (ValidationException $e) {
        return array_keys($e->errors());
    }

    return null;
}

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->admin = Canary::admin();
    $this->actingAs($this->admin);

    $this->hub = KnowledgeFixtures::incident(['title' => 'Distinctive incident title zq7']);
    $this->project = followUpTaskProject();
    $this->followUp = followUpTaskRow($this->hub);
});

it('creates one task with the copied texts, links it plainly and writes one content-free history row', function (): void {
    $result = app(CreateTaskFromFollowUp::class)->handle(
        $this->admin,
        $this->hub,
        $this->followUp->getKey(),
        $this->project->getKey(),
        'Example rotate keys',
        "First paragraph.\n\nSecond paragraph.",
        '2026-12-10',
    );

    $task = followUpTaskStored($result->task->getKey());
    $followUp = followUpTaskReload($this->followUp);
    $rows = followUpTaskActivity($this->hub);

    expect($result->created)->toBeTrue()
        ->and(followUpTaskCount($this->project))->toBe(1)
        ->and($task->project_id)->toBe($this->project->getKey())
        ->and($task->title)->toBe('Example rotate keys')
        ->and($task->description)->toBe('<p>First paragraph.</p><p>Second paragraph.</p>')
        ->and($task->due_date?->toDateString())->toBe('2026-12-10')
        ->and($followUp->task_id)->toBe($task->getKey())
        ->and($followUp->task_linked_at)->not->toBeNull()
        ->and($rows)->toHaveCount(1)
        ->and($rows[0]->causer_id)->toBe($this->admin->getKey())
        ->and($rows[0]->properties->toArray())->toEqual([
            'entry' => 'follow_up',
            'entry_id' => $followUp->getKey(),
            'task_id' => $task->getKey(),
        ]);
});

it('keeps single line breaks of the description as line breaks inside the paragraph', function (): void {
    $result = followUpTaskPress($this->hub, $this->followUp, $this->project, description: "Line one\nLine two");

    expect(followUpTaskStored($result->task->getKey())->description)->toStartWith('<p>Line one<br')->toContain('Line two');
});

it('stores markup in the description as escaped text, never as markup', function (): void {
    $result = followUpTaskPress($this->hub, $this->followUp, $this->project, description: '<script>alert(1)</script>Rotate the keys');

    $description = (string) followUpTaskStored($result->task->getKey())->description;

    expect($description)->not->toContain('<script')
        ->and($description)->toContain('&lt;script&gt;')
        ->and($description)->toContain('Rotate the keys');
});

it('leaves the follow-up untouched when the task is changed afterwards (D-13)', function (): void {
    $before = followUpTaskRow($this->hub, [
        'title' => 'Example copied title',
        'details' => 'Example copied details',
        'due_date' => '2026-12-10',
    ]);

    $result = followUpTaskPress($this->hub, $before, $this->project, title: 'Example copied title');

    app(UpdateTask::class)->handle($this->admin, followUpTaskStored($result->task->getKey()), [
        'title' => 'Example changed title',
        'due_date' => '2027-01-20',
    ]);

    $after = followUpTaskReload($before);

    expect(followUpTaskStored($result->task->getKey())->title)->toBe('Example changed title')
        ->and($after->title)->toBe('Example copied title')
        ->and($after->details)->toBe('Example copied details')
        ->and($after->due_date?->toDateString())->toBe('2026-12-10')
        ->and($after->status->value)->toBe('open')
        ->and($after->task_id)->toBe($result->task->getKey());
});

it('returns the task already linked on a second press and creates nothing', function (): void {
    $first = followUpTaskPress($this->hub, $this->followUp, $this->project);
    $second = followUpTaskPress($this->hub, $this->followUp, $this->project, title: 'Example other title');

    expect($first->created)->toBeTrue()
        ->and($second->created)->toBeFalse()
        ->and($second->task->getKey())->toBe($first->task->getKey())
        ->and(followUpTaskCount($this->project))->toBe(1)
        ->and(followUpTaskActivity($this->hub))->toHaveCount(1);
});

it('gives the task no incident context and shows a Partner of the client only the copied texts (PD-3)', function (): void {
    $result = followUpTaskPress($this->hub, $this->followUp, $this->project);
    $task = followUpTaskStored($result->task->getKey());
    $reference = (string) $this->hub->incidentReference();

    expect($reference)->not->toBe('')
        ->and($task->title)->not->toContain('Distinctive incident title')
        ->and($task->title)->not->toContain($reference)
        ->and((string) $task->description)->not->toContain('Distinctive incident title')
        ->and((string) $task->description)->not->toContain($reference);

    $partner = Canary::partnerFor($this->project->client_id);
    $this->actingAs($partner);

    $seen = Task::query()->whereKey($task->getKey())->first();

    expect($seen)->not->toBeNull()
        ->and($seen->title)->toBe('Example rotate keys')
        ->and($seen->description)->toBe('<p>First paragraph.</p><p>Second paragraph.</p>');

    Livewire::test(ViewPartnerTask::class, ['record' => $task->reference])
        ->assertSee('Example rotate keys')
        ->assertSee('First paragraph.')
        ->assertDontSee('Distinctive incident title')
        ->assertDontSee($reference);
});

it('creates a new task and links it when the linked task row was deleted for good, and keeps the memory (D-14)', function (): void {
    $first = followUpTaskPress($this->hub, $this->followUp, $this->project);
    $linkedAt = followUpTaskReload($this->followUp)->task_linked_at;

    followUpTaskSystem(static fn () => Task::query()->withTrashed()->findOrFail($first->task->getKey())->forceDelete());

    $cleared = followUpTaskReload($this->followUp);

    expect($cleared->task_id)->toBeNull()
        ->and($cleared->task_linked_at?->format('Y-m-d H:i:s.u'))->toBe($linkedAt?->format('Y-m-d H:i:s.u'));

    $second = followUpTaskPress($this->hub, $this->followUp, $this->project);

    expect($second->created)->toBeTrue()
        ->and($second->task->getKey())->not->toBe($first->task->getKey())
        ->and(followUpTaskReload($this->followUp)->task_id)->toBe($second->task->getKey())
        ->and(followUpTaskCount($this->project))->toBe(1)
        ->and(followUpTaskActivity($this->hub))->toHaveCount(2);
});

it('keeps an archived task linked and returns it on the next press', function (): void {
    $first = followUpTaskPress($this->hub, $this->followUp, $this->project);

    followUpTaskSystem(static fn () => Task::query()->findOrFail($first->task->getKey())->delete());

    $again = followUpTaskPress($this->hub, $this->followUp, $this->project);

    expect($again->created)->toBeFalse()
        ->and($again->task->getKey())->toBe($first->task->getKey())
        ->and(followUpTaskReload($this->followUp)->task_id)->toBe($first->task->getKey())
        ->and(followUpTaskCount($this->project))->toBe(1);
});

it('refuses a finished project, an archived project and an unknown project as a field error on project_id and creates no task', function (): void {
    $done = followUpTaskProject(['status' => 'done']);
    $archived = followUpTaskProject();
    followUpTaskSystem(static fn () => $archived->delete());

    expect(followUpTaskFieldErrors(fn () => followUpTaskPress($this->hub, $this->followUp, $done)))->toBe(['project_id'])
        ->and(followUpTaskFieldErrors(fn () => followUpTaskPress($this->hub, $this->followUp, $archived)))->toBe(['project_id'])
        ->and(followUpTaskFieldErrors(fn () => app(CreateTaskFromFollowUp::class)->handle($this->admin, $this->hub, $this->followUp->getKey(), 'not-a-uuid', 'Example title', null, null)))->toBe(['project_id'])
        ->and(followUpTaskCount($done))->toBe(0)
        ->and(followUpTaskCount($archived))->toBe(0)
        ->and(followUpTaskReload($this->followUp)->task_id)->toBeNull()
        ->and(followUpTaskActivity($this->hub))->toBe([]);
});

it('refuses a follow-up of another incident and a forged id as a field error on entry and creates no task', function (): void {
    $other = KnowledgeFixtures::incident(['title' => 'Example other incident']);
    $foreign = followUpTaskRow($other);

    expect(followUpTaskFieldErrors(fn () => followUpTaskPress($this->hub, $foreign, $this->project)))->toBe(['entry'])
        ->and(followUpTaskFieldErrors(fn () => app(CreateTaskFromFollowUp::class)->handle($this->admin, $this->hub, 'not-a-uuid', $this->project->getKey(), 'Example title', null, null)))->toBe(['entry'])
        ->and(followUpTaskCount($this->project))->toBe(0)
        ->and(followUpTaskReload($foreign)->task_id)->toBeNull();
});

it('refuses an archived incident, an article that is not an incident and creates no task (PD-4)', function (): void {
    $archivedHub = KnowledgeFixtures::archived(['kind' => ArticleKind::Incident, 'title' => 'Example archived incident']);
    $archivedRow = followUpTaskRow($archivedHub);
    $general = KnowledgeFixtures::article(['title' => 'Example general article']);

    expect(fn () => followUpTaskPress($archivedHub, $archivedRow, $this->project))->toThrow(ModelNotFoundException::class)
        ->and(fn () => followUpTaskPress($general, $this->followUp, $this->project))->toThrow(ModelNotFoundException::class)
        ->and(followUpTaskCount($this->project))->toBe(0)
        ->and(followUpTaskReload($archivedRow)->task_id)->toBeNull();
});

it('refuses a Partner before any task is created', function (): void {
    $partner = Canary::partnerFor($this->project->client_id);

    expect(fn () => app(CreateTaskFromFollowUp::class)->handle($partner, $this->hub, $this->followUp->getKey(), $this->project->getKey(), 'Example title', null, null))
        ->toThrow(AuthorizationException::class)
        ->and(followUpTaskCount($this->project))->toBe(0)
        ->and(followUpTaskReload($this->followUp)->task_id)->toBeNull();
});

it('reports a blank title and a bad due date as field errors of the task and creates no task', function (): void {
    expect(followUpTaskFieldErrors(fn () => followUpTaskPress($this->hub, $this->followUp, $this->project, title: '  ')))->toBe(['title'])
        ->and(followUpTaskFieldErrors(fn () => followUpTaskPress($this->hub, $this->followUp, $this->project, dueDate: '2026-02-30')))->toBe(['due_date'])
        ->and(followUpTaskCount($this->project))->toBe(0)
        ->and(followUpTaskReload($this->followUp)->task_id)->toBeNull();
});
