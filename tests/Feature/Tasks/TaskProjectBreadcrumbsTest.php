<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Client;
use App\Domain\Identity\Models\User;
use App\Domain\Projects\Actions\CreateProject;
use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Actions\CreateTask;
use App\Domain\Tasks\Models\Task;
use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\TaskResource;
use App\Filament\Resources\TaskResource\Pages\ViewTask;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\Support\Canary;

/*
 * The code-only breadcrumbs of the task and project pages and the link from a task to its project: the record crumb
 * shows the project key or the task reference, never the name or the title, and the project is reachable from the
 * task page. Every name and key is fictional.
 */

/**
 * A project with the key ABC, written through the domain Action.
 */
function taskCrumbsProject(): Project
{
    return app(CreateProject::class)->handle(Client::factory()->create(), [
        'name' => 'Example breadcrumb project',
        'key' => 'ABC',
        'billing_type' => 'hourly',
    ]);
}

/**
 * The first task of the project, written through the domain Action.
 */
function taskCrumbsTask(User $actor, Project $project): Task
{
    return app(CreateTask::class)->handle($actor, $project, ['title' => 'Example breadcrumb task']);
}

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->admin = Canary::admin();
    $this->actingAs($this->admin);
});

it('shows the project key and the task reference on the Admin task page and nothing of the name or title', function (): void {
    $project = taskCrumbsProject();
    $task = taskCrumbsTask($this->admin, $project);

    $crumbs = Livewire::test(ViewTask::class, ['record' => $task->reference])->instance()->getBreadcrumbs();

    expect($crumbs)->toBe([
        TaskResource::getUrl('index') => TaskResource::getBreadcrumb(),
        ProjectResource::getUrl('view', ['record' => $project]) => 'ABC',
        TaskResource::getUrl('view', ['record' => $task]) => 'ABC-1',
        __('filament-panels::resources/pages/view-record.breadcrumb'),
    ])->and(array_values($crumbs))->not->toContain('Example breadcrumb project')->not->toContain('Example breadcrumb task');
});

it('links the project entry of the Admin task page to the project page', function (): void {
    $project = taskCrumbsProject();
    $task = taskCrumbsTask($this->admin, $project);
    $url = ProjectResource::getUrl('view', ['record' => $project]);

    $body = (string) $this->get('/admin/tasks/'.$task->reference)->assertOk()->getContent();

    expect($body)->toContain($url);

    $this->get($url)->assertOk();
});

it('still names and links the project of a task whose project is archived', function (): void {
    $project = taskCrumbsProject();
    $task = taskCrumbsTask($this->admin, $project);
    $project->delete();
    $url = ProjectResource::getUrl('view', ['record' => $project]);

    $page = Livewire::test(ViewTask::class, ['record' => $task->reference]);

    $page->assertSee('ABC · Example breadcrumb project');
    expect($page->instance()->getBreadcrumbs())->toHaveKey($url, 'ABC');

    $body = (string) $this->get('/admin/tasks/'.$task->reference)->assertOk()->getContent();

    expect($body)->toContain($url);
});

it('keeps the heading of the Admin task page unchanged', function (): void {
    $task = taskCrumbsTask($this->admin, taskCrumbsProject());

    Livewire::test(ViewTask::class, ['record' => $task->reference])->assertSee('ABC-1 · Example breadcrumb task');
});
