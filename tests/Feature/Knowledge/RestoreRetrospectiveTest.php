<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Client;
use App\Domain\Knowledge\Actions\ArchiveArticle;
use App\Domain\Knowledge\Actions\CreateRetrospective;
use App\Domain\Knowledge\Actions\RestoreArticle;
use App\Domain\Knowledge\Exceptions\RetrospectiveAlreadyLive;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Projects\Actions\CreateProject;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Activity;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;

/*
 * Restoring a retrospective (D-15): refused while another retrospective of the same project is live, allowed once that
 * one is archived, and unchanged for every other kind. Every name is fictional. Helpers carry the prefix
 * `restoreRetrospective`, because Pest loads every test file into one namespace.
 */

/**
 * Runs the callback without the Partner scope, to read what the tests assert on.
 *
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
function restoreRetrospectiveSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

/**
 * A project of a new client, written through the domain Action.
 */
function restoreRetrospectiveProject(string $key = 'WEB'): Project
{
    return restoreRetrospectiveSystem(static fn (): Project => app(CreateProject::class)->handle(Client::factory()->create(), [
        'name' => 'Example web',
        'key' => $key,
        'billing_type' => 'hourly',
    ]));
}

/**
 * The stored article row, archived ones included.
 */
function restoreRetrospectiveRow(string $id): KnowledgeArticle
{
    return restoreRetrospectiveSystem(static fn (): KnowledgeArticle => KnowledgeArticle::query()->withTrashed()->findOrFail($id));
}

/**
 * The `article_restored` rows of the article.
 *
 * @return list<Activity>
 */
function restoreRetrospectiveRestoredRows(string $id): array
{
    return restoreRetrospectiveSystem(static fn (): array => Activity::query()
        ->where('subject_id', $id)
        ->where('event', 'article_restored')
        ->get()
        ->all());
}

/**
 * An archived retrospective A and a live retrospective B of the same project.
 *
 * @return array{project: Project, archived: KnowledgeArticle, live: KnowledgeArticle}
 */
function restoreRetrospectivePair(): array
{
    $project = restoreRetrospectiveProject();
    $archived = app(CreateRetrospective::class)->handle(test()->admin, $project)->article;
    app(ArchiveArticle::class)->handle(test()->admin, $archived);
    $live = app(CreateRetrospective::class)->handle(test()->admin, $project)->article;

    return ['project' => $project, 'archived' => $archived, 'live' => $live];
}

beforeEach(function (): void {
    $this->admin = Canary::admin();
    $this->actingAs($this->admin);
});

it('refuses to restore a retrospective while another one of the project is live, naming the live one', function (): void {
    $pair = restoreRetrospectivePair();

    try {
        app(RestoreArticle::class)->handle($this->admin, $pair['archived']);

        $this->fail('The retrospective was restored next to a live one.');
    } catch (RetrospectiveAlreadyLive $e) {
        expect($e->liveRetrospectiveId)->toBe($pair['live']->getKey());
    }

    expect(restoreRetrospectiveRow($pair['archived']->getKey())->deleted_at)->not->toBeNull()
        ->and(restoreRetrospectiveRow($pair['live']->getKey())->deleted_at)->toBeNull()
        ->and(restoreRetrospectiveRestoredRows($pair['archived']->getKey()))->toBe([]);
});

it('restores the retrospective once the live one is archived and writes the usual restore row', function (): void {
    $pair = restoreRetrospectivePair();
    app(ArchiveArticle::class)->handle($this->admin, $pair['live']);

    app(RestoreArticle::class)->handle($this->admin, $pair['archived']);

    $rows = restoreRetrospectiveRestoredRows($pair['archived']->getKey());

    expect(restoreRetrospectiveRow($pair['archived']->getKey())->deleted_at)->toBeNull()
        ->and($rows)->toHaveCount(1)
        ->and($rows[0]->causer_id)->toBe($this->admin->getKey())
        ->and(collect($rows[0]->properties)->isEmpty())->toBeTrue();
});

it('does not let the live retrospective of another project block a restore', function (): void {
    $pair = restoreRetrospectivePair();
    app(ArchiveArticle::class)->handle($this->admin, $pair['live']);
    app(CreateRetrospective::class)->handle($this->admin, restoreRetrospectiveProject('API'));

    app(RestoreArticle::class)->handle($this->admin, $pair['archived']);

    expect(restoreRetrospectiveRow($pair['archived']->getKey())->deleted_at)->toBeNull();
});

it('restores an archived general article and an archived incident exactly as before', function (): void {
    $general = KnowledgeFixtures::archived(['title' => 'Example archived article']);
    $incident = KnowledgeFixtures::incident(['title' => 'Example archived incident']);
    app(ArchiveArticle::class)->handle($this->admin, $incident);

    app(RestoreArticle::class)->handle($this->admin, $general);
    app(RestoreArticle::class)->handle($this->admin, $incident);

    expect(restoreRetrospectiveRow($general->getKey())->deleted_at)->toBeNull()
        ->and(restoreRetrospectiveRow($incident->getKey())->deleted_at)->toBeNull()
        ->and(restoreRetrospectiveRestoredRows($general->getKey()))->toHaveCount(1)
        ->and(restoreRetrospectiveRestoredRows($incident->getKey()))->toHaveCount(1);
});
