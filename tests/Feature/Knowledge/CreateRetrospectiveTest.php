<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Client;
use App\Domain\Knowledge\Actions\ArchiveArticle;
use App\Domain\Knowledge\Actions\CreateRetrospective;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Knowledge\Models\RetrospectiveTimeOverview;
use App\Domain\Knowledge\Support\RetrospectiveSections;
use App\Domain\Projects\Actions\CreateProject;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Tests\Support\Canary;

/*
 * Creating the retrospective of a project (RETRO-01, RETRO-02; D-15, D-17, D-18): one live retrospective per project,
 * opened when it exists, with the four fixed sections as its body, one version and the first time snapshot. Every
 * name is fictional. Helpers carry the prefix `createRetrospective`, because Pest loads every test file into one
 * namespace.
 */

/**
 * Runs the callback without the Partner scope, to read what the tests assert on.
 *
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
function createRetrospectiveSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

/**
 * A project of a new client, written through the domain Action.
 *
 * @param  array<string, mixed>  $overrides
 */
function createRetrospectiveProject(array $overrides = []): Project
{
    return createRetrospectiveSystem(static fn (): Project => app(CreateProject::class)->handle(Client::factory()->create(), [
        'name' => 'Example web',
        'key' => 'WEB',
        'billing_type' => 'hourly',
        ...$overrides,
    ]));
}

/**
 * The row counts the tests compare before and after a call: articles (archived included), versions and overviews.
 *
 * @return array{articles: int, versions: int, overviews: int}
 */
function createRetrospectiveCounts(): array
{
    return createRetrospectiveSystem(static fn (): array => [
        'articles' => KnowledgeArticle::query()->withTrashed()->where('kind', ArticleKind::Retrospective->value)->count(),
        'versions' => KnowledgeArticleVersion::query()->count(),
        'overviews' => RetrospectiveTimeOverview::query()->count(),
    ]);
}

beforeEach(function (): void {
    $this->admin = Canary::admin();
    $this->actingAs($this->admin);
});

it('creates a retrospective with the four empty sections, one version and one time snapshot', function (): void {
    $project = createRetrospectiveProject();

    $result = app(CreateRetrospective::class)->handle($this->admin, $project);

    $article = createRetrospectiveSystem(static fn (): KnowledgeArticle => KnowledgeArticle::query()->findOrFail($result->article->getKey()));
    $overviews = createRetrospectiveSystem(static fn () => RetrospectiveTimeOverview::query()->where('retrospective_id', $article->getKey())->get());

    expect($result->created)->toBeTrue()
        ->and($article->kind)->toBe(ArticleKind::Retrospective)
        ->and($article->title)->toBe('Retrospektiva WEB · Example web')
        ->and($article->version_no)->toBe(1)
        ->and($article->project_id)->toBe($project->getKey())
        ->and($article->client_id)->toBe($project->client_id)
        ->and(RetrospectiveSections::parse($article->body_md))->toBe(['description' => '', 'went_well' => '', 'learned' => '', 'do_better' => ''])
        ->and(createRetrospectiveCounts())->toBe(['articles' => 1, 'versions' => 1, 'overviews' => 1])
        ->and($overviews)->toHaveCount(1)
        ->and($overviews->first()->computed_at)->not->toBeNull()
        ->and($overviews->first()->worked_seconds)->toBe(0)
        ->and($overviews->first()->estimate_seconds)->toBeNull();
});

it('opens the live retrospective on a second call and writes no second article, version or overview', function (): void {
    $project = createRetrospectiveProject();

    $first = app(CreateRetrospective::class)->handle($this->admin, $project);
    $before = createRetrospectiveCounts();
    $second = app(CreateRetrospective::class)->handle($this->admin, $project);

    expect($first->created)->toBeTrue()
        ->and($second->created)->toBeFalse()
        ->and($second->article->getKey())->toBe($first->article->getKey())
        ->and(createRetrospectiveCounts())->toBe($before);
});

it('creates a new live retrospective after the live one was archived', function (): void {
    $project = createRetrospectiveProject();

    $first = app(CreateRetrospective::class)->handle($this->admin, $project);
    app(ArchiveArticle::class)->handle($this->admin, $first->article);
    $second = app(CreateRetrospective::class)->handle($this->admin, $project);

    expect($second->created)->toBeTrue()
        ->and($second->article->getKey())->not->toBe($first->article->getKey())
        ->and(createRetrospectiveCounts())->toBe(['articles' => 2, 'versions' => 2, 'overviews' => 2]);
});

it('accepts a finished project', function (): void {
    $project = createRetrospectiveProject(['status' => 'done']);

    $result = app(CreateRetrospective::class)->handle($this->admin, $project);

    expect($result->created)->toBeTrue()
        ->and($result->article->project_id)->toBe($project->getKey());
});

it('refuses an archived project with a field error on project and writes nothing', function (): void {
    $project = createRetrospectiveProject();
    createRetrospectiveSystem(static fn () => $project->delete());
    $before = createRetrospectiveCounts();

    try {
        app(CreateRetrospective::class)->handle($this->admin, $project);

        $this->fail('The archived project was accepted.');
    } catch (ValidationException $e) {
        expect(array_keys($e->errors()))->toBe(['project'])
            ->and($e->errors()['project'][0])->toBe(__('knowledge.retrospectives.errors.project_not_selectable'));
    }

    expect(createRetrospectiveCounts())->toBe($before);
});

it('refuses a project of an archived client with a field error on project and writes nothing', function (): void {
    $project = createRetrospectiveProject();
    createRetrospectiveSystem(static fn () => Client::query()->findOrFail($project->client_id)->delete());
    $before = createRetrospectiveCounts();

    expect(fn () => app(CreateRetrospective::class)->handle($this->admin, $project))
        ->toThrow(ValidationException::class)
        ->and(createRetrospectiveCounts())->toBe($before);
});

it('refuses a Partner and writes nothing', function (): void {
    $project = createRetrospectiveProject();
    $partner = Canary::partnerFor($project->client_id);
    $before = createRetrospectiveCounts();

    expect(fn () => app(CreateRetrospective::class)->handle($partner, $project))
        ->toThrow(AuthorizationException::class)
        ->and(createRetrospectiveCounts())->toBe($before);
});

it('cuts a long project name so that the title is at most 200 characters', function (): void {
    $project = createRetrospectiveProject(['name' => str_repeat('Ž', 250)]);

    $result = app(CreateRetrospective::class)->handle($this->admin, $project);

    expect(mb_strlen($result->article->title))->toBe(KnowledgeArticle::MAX_TITLE_LENGTH)
        ->and($result->article->title)->toStartWith('Retrospektiva WEB · ŽŽŽ');
});

it('builds the advisory lock key from the project id', function (): void {
    expect(CreateRetrospective::lockKey('example-id'))->toBe('retrospective:example-id');
});
