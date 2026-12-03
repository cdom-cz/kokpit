<?php

declare(strict_types=1);

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\ChangeIncidentFollowUps;
use App\Domain\Knowledge\Actions\CreateTaskFromFollowUp;
use App\Domain\Knowledge\Models\IncidentFollowUp;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Tasks\Models\Task;
use App\Filament\Resources\IncidentResource\Pages\ViewIncident;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentFollowUpsRelationManager;
use App\Filament\Resources\TaskResource;
use Filament\Facades\Filament;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;

/*
 * The follow-up to task dialog on the incident hub (INC-05; D-12, D-13, D-14, D-19; planning decisions PD-3 and PD-4):
 * the prefill from the follow-up only, the warning for client-visible projects, the link that replaces the button, the
 * deleted and archived task states and the read-only archived hub. The idempotency itself is tested with the Action
 * (IncidentFollowUpTaskTest). Every text is fictional. Helpers carry the prefix `followUpTaskDialog`, because Pest loads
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
function followUpTaskDialogSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

/**
 * The signed-in user the tests act as.
 */
function followUpTaskDialogActor(): User
{
    $actor = auth()->user();
    assert($actor instanceof User);

    return $actor;
}

/**
 * A project of a fresh client, hidden from the client unless asked otherwise.
 *
 * @param  array<string, mixed>  $attributes
 */
function followUpTaskDialogProject(bool $clientVisible = false, array $attributes = []): Project
{
    return followUpTaskDialogSystem(static fn (): Project => Project::factory()->create(['client_visible' => $clientVisible, ...$attributes]));
}

/**
 * An incident of the given project, with a distinctive title and description that must never reach a task.
 */
function followUpTaskDialogIncident(?Project $project = null): KnowledgeArticle
{
    return KnowledgeFixtures::incident([
        'title' => 'Distinctive incident title zq7',
        'body_md' => 'Distinctive incident description k3w',
        ...($project instanceof Project ? ['client_id' => $project->client_id, 'project_id' => $project->getKey()] : []),
    ]);
}

/**
 * A follow-up of the incident through the Action.
 */
function followUpTaskDialogRow(KnowledgeArticle $hub, string $title = 'Example rotate keys', ?string $details = 'Example follow-up details', ?string $dueDate = '2026-12-10'): IncidentFollowUp
{
    $row = app(ChangeIncidentFollowUps::class)->add(followUpTaskDialogActor(), $hub, $title, $details, $dueDate);

    return followUpTaskDialogSystem(static fn (): IncidentFollowUp => IncidentFollowUp::query()->findOrFail($row->getKey()));
}

/**
 * The follow-ups manager as the hub embeds it.
 */
function followUpTaskDialogManager(KnowledgeArticle $hub): Testable
{
    return Livewire::test(IncidentFollowUpsRelationManager::class, ['ownerRecord' => $hub, 'pageClass' => ViewIncident::class]);
}

/**
 * The text of the mounted dialog's schema (the page html does not carry the modal of an action).
 */
function followUpTaskDialogModalText(Testable $manager): string
{
    return html_entity_decode(strip_tags((string) $manager->instance()->getSchema('mountedActionSchema0')->toHtml()), ENT_QUOTES | ENT_HTML5);
}

/**
 * The stored follow-up, read again.
 */
function followUpTaskDialogReload(IncidentFollowUp $row): IncidentFollowUp
{
    return followUpTaskDialogSystem(static fn (): IncidentFollowUp => IncidentFollowUp::query()->findOrFail($row->getKey()));
}

/**
 * The tasks of the project, archived ones included.
 *
 * @return list<Task>
 */
function followUpTaskDialogTasks(Project $project): array
{
    return followUpTaskDialogSystem(static fn (): array => Task::query()->withTrashed()->where('project_id', $project->getKey())->get()->all());
}

/**
 * Turns the follow-up into a task through the Action, as another tab would, and returns the task.
 */
function followUpTaskDialogCreate(KnowledgeArticle $hub, IncidentFollowUp $row, Project $project): Task
{
    return app(CreateTaskFromFollowUp::class)->handle(followUpTaskDialogActor(), $hub, $row->getKey(), $project->getKey(), $row->title, $row->details, null)->task;
}

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $this->admin = Canary::admin();
    $this->actingAs($this->admin);

    $this->project = followUpTaskDialogProject();
    $this->hub = followUpTaskDialogIncident($this->project);
    $this->followUp = followUpTaskDialogRow($this->hub);
});

it('opens the dialog with the follow-up texts and the open project of the incident', function (): void {
    followUpTaskDialogManager($this->hub)
        ->mountTableAction('createTask', $this->followUp)
        ->assertTableActionDataSet([
            'project_id' => $this->project->getKey(),
            'title' => 'Example rotate keys',
            'description' => 'Example follow-up details',
            'due_date' => '2026-12-10',
        ]);
});

it('creates one task in the project, notifies with its reference and then shows the link instead of the button', function (): void {
    $manager = followUpTaskDialogManager($this->hub)
        ->callTableAction('createTask', $this->followUp, [
            'project_id' => $this->project->getKey(),
            'title' => 'Example rotate keys',
            'description' => 'Example follow-up details',
            'due_date' => '2026-12-10',
        ]);

    $tasks = followUpTaskDialogTasks($this->project);
    expect($tasks)->toHaveCount(1);

    $task = $tasks[0];

    $manager
        ->assertNotified('Úkol '.$task->reference.' vytvořen')
        ->assertSee('Úkol '.$task->reference)
        ->assertTableActionHidden('createTask', $this->followUp)
        ->assertTableActionVisible('openTask', $this->followUp);

    expect($task->title)->toBe('Example rotate keys')
        ->and(followUpTaskDialogReload($this->followUp)->task_id)->toBe($task->getKey())
        ->and(TaskResource::getUrl('view', ['record' => $task]))->toContain($task->reference);
});

it('prefills nothing of the incident: no title, number or description', function (): void {
    $manager = followUpTaskDialogManager($this->hub)->mountTableAction('createTask', $this->followUp);

    $defaults = json_encode($manager->get('mountedActions.0.data'), JSON_THROW_ON_ERROR);

    expect($defaults)->not->toContain('Distinctive incident title zq7')
        ->and($defaults)->not->toContain('Distinctive incident description k3w')
        ->and($defaults)->not->toContain($this->hub->incidentReference());
});

it('does not create a second task and reports the existing one when the press comes from an outdated tab', function (): void {
    $manager = followUpTaskDialogManager($this->hub)->mountTableAction('createTask', $this->followUp);

    // Another tab turns the follow-up into a task while this dialog is open.
    $task = followUpTaskDialogCreate($this->hub, $this->followUp, $this->project);

    $manager
        ->setTableActionData([
            'project_id' => $this->project->getKey(),
            'title' => 'Example rotate keys',
            'description' => null,
            'due_date' => null,
        ])
        ->callMountedTableAction()
        ->assertNotified('Úkol už existuje: '.$task->reference);

    expect(followUpTaskDialogTasks($this->project))->toHaveCount(1);
});

it('warns when the chosen project is visible to the client and stays silent for a hidden one', function (): void {
    $visible = followUpTaskDialogProject(true);

    $manager = followUpTaskDialogManager($this->hub)->mountTableAction('createTask', $this->followUp);

    expect(followUpTaskDialogModalText($manager))->not->toContain('Tento projekt vidí klient');

    $manager->setTableActionData(['project_id' => $visible->getKey()]);

    expect(followUpTaskDialogModalText($manager))->toContain('Tento projekt vidí klient');

    $manager->setTableActionData(['project_id' => $this->project->getKey()]);

    expect(followUpTaskDialogModalText($manager))->not->toContain('Tento projekt vidí klient');
});

it('opens with an empty project and a note when the project of the incident is done, and refuses an empty project', function (): void {
    $done = followUpTaskDialogProject(false, ['status' => 'done']);
    $hub = followUpTaskDialogIncident($done);
    $row = followUpTaskDialogRow($hub);

    $manager = followUpTaskDialogManager($hub)->mountTableAction('createTask', $row);

    expect(followUpTaskDialogModalText($manager))->toContain('Projekt incidentu nejde vybrat');

    $manager
        ->assertTableActionDataSet(['project_id' => null])
        ->callMountedTableAction()
        ->assertHasTableActionErrors(['project_id']);

    expect(followUpTaskDialogTasks($done))->toBe([])
        ->and(followUpTaskDialogReload($row)->task_id)->toBeNull();
});

it('shows a deleted task as gone and offers the button again', function (): void {
    $task = followUpTaskDialogCreate($this->hub, $this->followUp, $this->project);

    followUpTaskDialogSystem(static fn () => Task::query()->withTrashed()->findOrFail($task->getKey())->forceDelete());

    followUpTaskDialogManager($this->hub)
        ->assertSee('Úkol už neexistuje')
        ->assertTableActionVisible('createTask', $this->followUp)
        ->assertTableActionHidden('openTask', $this->followUp);
});

it('shows an archived task as archived and keeps the link', function (): void {
    $task = followUpTaskDialogCreate($this->hub, $this->followUp, $this->project);

    followUpTaskDialogSystem(static fn () => Task::query()->findOrFail($task->getKey())->delete());

    followUpTaskDialogManager($this->hub)
        ->assertSee('Úkol '.$task->reference.' je archivovaný')
        ->assertTableActionHidden('createTask', $this->followUp)
        ->assertTableActionVisible('openTask', $this->followUp);
});

it('hides the dialog on an archived incident', function (): void {
    followUpTaskDialogSystem(function (): void {
        $this->hub->delete();
    });

    $archived = followUpTaskDialogSystem(fn (): KnowledgeArticle => KnowledgeArticle::query()->withTrashed()->findOrFail($this->hub->getKey()));

    followUpTaskDialogManager($archived)
        ->assertSee('Example rotate keys')
        ->assertTableActionHidden('createTask', $this->followUp);
});

it('refuses a Partner the manager and creates no task', function (): void {
    $this->actingAs(Canary::partnerFor(Canary::twoClients()[0]));

    followUpTaskDialogManager($this->hub)->assertForbidden();

    expect(followUpTaskDialogTasks($this->project))->toBe([]);
});
