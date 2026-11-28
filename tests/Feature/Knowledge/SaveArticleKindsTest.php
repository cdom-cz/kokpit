<?php

declare(strict_types=1);

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\ArticleClassification;
use App\Domain\Knowledge\Actions\ArticleInput;
use App\Domain\Knowledge\Actions\ArticleKindColumns;
use App\Domain\Knowledge\Actions\IncidentDetails;
use App\Domain\Knowledge\Actions\SaveArticle;
use App\Domain\Knowledge\Actions\SaveOutcome;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Enums\IncidentPageType;
use App\Domain\Knowledge\Enums\IncidentSeverity;
use App\Domain\Knowledge\Enums\IncidentStatus;
use App\Domain\Knowledge\Exceptions\SecretGuardRefused;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Sequences\SequenceAllocator;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;
use Tests\Support\SecretFixtures;

/*
 * The one save path for the Phase 21 kinds (INC-01, INC-03, INC-04, RETRO-01; D-03, D-07, D-08, D-11, D-15; PD-4):
 * an incident hub stored with its metadata and its gap-free number, a refused save that consumes no number, and the
 * classification rule of every kind. Titles, bodies and systems are fictional; the secret sample comes from
 * SecretFixtures, assembled at runtime. Helpers carry the prefix `saveArticleKinds`, because Pest loads every test
 * file into one namespace.
 */

/**
 * Runs the callback without the Partner scope, to read what the tests assert on.
 *
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
function saveArticleKindsSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

/**
 * The stored article row, archived ones included.
 */
function saveArticleKindsRow(string $id): KnowledgeArticle
{
    return saveArticleKindsSystem(static fn (): KnowledgeArticle => KnowledgeArticle::query()->withTrashed()->findOrFail($id));
}

/**
 * The number of article rows and version rows, to prove that a refused save wrote nothing.
 *
 * @return array{articles: int, versions: int}
 */
function saveArticleKindsCounts(): array
{
    return saveArticleKindsSystem(static fn (): array => [
        'articles' => KnowledgeArticle::query()->withTrashed()->count(),
        'versions' => KnowledgeArticleVersion::query()->count(),
    ]);
}

/**
 * Incident metadata with the instant 2026-11-27 13:05 UTC, shown in Prague.
 */
function saveArticleKindsDetails(string $severity = 'sev1'): IncidentDetails
{
    return IncidentDetails::from(CarbonImmutable::parse('2026-11-27 13:05', 'UTC'), 'Europe/Prague', $severity, 'open', 'Example system');
}

beforeEach(function (): void {
    $this->admin = Canary::admin();
    $this->actingAs($this->admin);
    $this->save = app(SaveArticle::class);
});

it('stores an incident hub with its metadata, version 1 and the number INC-0001, then INC-0002', function (): void {
    $result = $this->save->createOfKind(
        $this->admin,
        ArticleKindColumns::incident(saveArticleKindsDetails()),
        ArticleInput::from('Example incident', 'Example description line', false),
    );

    $article = saveArticleKindsRow($result->article->id);
    $versions = saveArticleKindsSystem(static fn (): int => KnowledgeArticleVersion::query()->where('article_id', $article->id)->count());

    expect($result->outcome)->toBe(SaveOutcome::Created)
        ->and($article->kind)->toBe(ArticleKind::Incident)
        ->and($article->incident_number)->toBe(1)
        ->and($article->incidentReference())->toBe('INC-0001')
        ->and($article->occurred_at->utc()->format('Y-m-d H:i'))->toBe('2026-11-27 13:05')
        ->and($article->occurred_timezone)->toBe('Europe/Prague')
        ->and($article->severity)->toBe(IncidentSeverity::Sev1)
        ->and($article->incident_status)->toBe(IncidentStatus::Open)
        ->and($article->affected_system)->toBe('Example system')
        ->and($article->version_no)->toBe(1)
        ->and($versions)->toBe(1);

    $second = $this->save->createOfKind(
        $this->admin,
        ArticleKindColumns::incident(saveArticleKindsDetails('sev3')),
        ArticleInput::from('Another example incident', '', false),
    );

    expect(saveArticleKindsRow($second->article->id)->incidentReference())->toBe('INC-0002');
});

it('stores an incident with a client and a project but no folder, and tags', function (): void {
    $project = saveArticleKindsSystem(static fn (): Project => Project::factory()->create());
    $classification = ArticleClassification::from(null, $project->client_id, $project->getKey(), ['Example tag']);

    $result = $this->save->createOfKind(
        $this->admin,
        ArticleKindColumns::incident(saveArticleKindsDetails()),
        ArticleInput::from('Example incident', '', false, classification: $classification),
    );

    $article = saveArticleKindsRow($result->article->id);

    expect($article->client_id)->toBe($project->client_id)
        ->and($article->project_id)->toBe($project->getKey())
        ->and($article->folder_id)->toBeNull();
});

it('consumes no incident number when the secret guard refuses the save', function (): void {
    $before = saveArticleKindsCounts();

    expect(fn () => $this->save->createOfKind(
        $this->admin,
        ArticleKindColumns::incident(saveArticleKindsDetails()),
        ArticleInput::from('Example incident', "Example line\n".SecretFixtures::pemPrivateKey(), false),
    ))->toThrow(SecretGuardRefused::class);

    expect(saveArticleKindsCounts())->toBe($before)
        ->and(app(SequenceAllocator::class)->peek(ArticleKindColumns::INCIDENT_SEQUENCE))->toBe(1);

    $result = $this->save->createOfKind(
        $this->admin,
        ArticleKindColumns::incident(saveArticleKindsDetails()),
        ArticleInput::from('Example incident', 'Example description line', false),
    );

    expect(saveArticleKindsRow($result->article->id)->incidentReference())->toBe('INC-0001');
});

it('refuses a folder for an incident with a field error and writes nothing', function (): void {
    $folder = KnowledgeFixtures::folder();
    $before = saveArticleKindsCounts();

    $refused = null;

    try {
        $this->save->createOfKind(
            $this->admin,
            ArticleKindColumns::incident(saveArticleKindsDetails()),
            ArticleInput::from('Example incident', '', false, classification: ArticleClassification::from($folder->getKey(), null, null, [])),
        );
    } catch (ValidationException $e) {
        $refused = $e;
    }

    expect($refused)->toBeInstanceOf(ValidationException::class)
        ->and(array_keys($refused->errors()))->toBe(['folder_id'])
        ->and(saveArticleKindsCounts())->toBe($before)
        ->and(app(SequenceAllocator::class)->peek(ArticleKindColumns::INCIDENT_SEQUENCE))->toBe(1);
});

it('refuses a folder for an incident on update and leaves the stored incident alone', function (): void {
    $incident = $this->save->createOfKind(
        $this->admin,
        ArticleKindColumns::incident(saveArticleKindsDetails()),
        ArticleInput::from('Example incident', 'Example description line', false),
    )->article;
    $folder = KnowledgeFixtures::folder();

    expect(fn () => $this->save->update(
        $this->admin,
        $incident,
        ArticleInput::from('Example incident', 'Changed description line', false, classification: ArticleClassification::from($folder->getKey(), null, null, [])),
        1,
        0,
    ))->toThrow(ValidationException::class);

    $stored = saveArticleKindsRow($incident->id);

    expect($stored->version_no)->toBe(1)
        ->and($stored->folder_id)->toBeNull();
});

it('keeps creating a general article as before, with no incident columns', function (): void {
    $result = $this->save->create($this->admin, ArticleInput::from('Example article', 'Example body line', false));

    $article = saveArticleKindsRow($result->article->id);

    expect($article->kind)->toBe(ArticleKind::General)
        ->and($article->incident_number)->toBeNull()
        ->and($article->occurred_at)->toBeNull()
        ->and($article->severity)->toBeNull()
        ->and($article->incident_status)->toBeNull()
        ->and($article->affected_system)->toBeNull()
        ->and($article->incidentReference())->toBeNull();
});

/**
 * An incident hub made through the save path.
 */
function saveArticleKindsHub(SaveArticle $save, User $admin): KnowledgeArticle
{
    return $save->createOfKind(
        $admin,
        ArticleKindColumns::incident(saveArticleKindsDetails()),
        ArticleInput::from('Example incident', 'Example description line', false),
    )->article;
}

it('stores sub-pages of an incident through the same path, many of one type, with no client or project', function (): void {
    $hub = saveArticleKindsHub($this->save, $this->admin);

    $first = $this->save->createOfKind($this->admin, ArticleKindColumns::incidentPage($hub, IncidentPageType::Report), ArticleInput::from('Example report one', 'Example report line', false))->article;
    $second = $this->save->createOfKind($this->admin, ArticleKindColumns::incidentPage($hub, IncidentPageType::Report), ArticleInput::from('Example report two', 'Example report line', false))->article;

    $stored = saveArticleKindsRow($first->id);
    $pages = saveArticleKindsSystem(static fn (): array => KnowledgeArticle::query()->findOrFail($hub->id)->pages()->pluck('id')->all());

    expect($stored->kind)->toBe(ArticleKind::IncidentPage)
        ->and($stored->parent_id)->toBe($hub->id)
        ->and($stored->parent_kind)->toBe('incident')
        ->and($stored->page_type)->toBe(IncidentPageType::Report)
        ->and($stored->client_id)->toBeNull()
        ->and($stored->project_id)->toBeNull()
        ->and($stored->incident_number)->toBeNull()
        ->and($stored->version_no)->toBe(1)
        ->and($pages)->toEqualCanonicalizing([$first->id, $second->id]);
});

it('refuses a sub-page whose hub is not an incident', function (): void {
    $general = KnowledgeFixtures::article();

    expect(fn () => ArticleKindColumns::incidentPage($general, IncidentPageType::Overview))->toThrow(InvalidArgumentException::class);
});

it('stores a retrospective with the client and the project of its project', function (): void {
    $project = saveArticleKindsSystem(static fn (): Project => Project::factory()->create());

    $result = $this->save->createOfKind($this->admin, ArticleKindColumns::retrospective($project), ArticleInput::from('Example retrospective', 'Example line', false));
    $stored = saveArticleKindsRow($result->article->id);

    expect($stored->kind)->toBe(ArticleKind::Retrospective)
        ->and($stored->client_id)->toBe($project->client_id)
        ->and($stored->project_id)->toBe($project->getKey())
        ->and($stored->folder_id)->toBeNull();
});

it('refuses a classification for a sub-page and a retrospective on create and on update, and writes nothing', function (): void {
    $hub = saveArticleKindsHub($this->save, $this->admin);
    $project = saveArticleKindsSystem(static fn (): Project => Project::factory()->create());
    $classification = ArticleClassification::from(null, $project->client_id, null, []);
    $page = $this->save->createOfKind($this->admin, ArticleKindColumns::incidentPage($hub, IncidentPageType::Runbook), ArticleInput::from('Example runbook', 'Example line', false))->article;
    $before = saveArticleKindsCounts();

    expect(fn () => $this->save->createOfKind($this->admin, ArticleKindColumns::incidentPage($hub, IncidentPageType::Report), ArticleInput::from('Example report', '', false, classification: $classification)))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn () => $this->save->createOfKind($this->admin, ArticleKindColumns::retrospective($project), ArticleInput::from('Example retrospective', '', false, classification: $classification)))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn () => $this->save->update($this->admin, $page, ArticleInput::from('Example runbook', 'Changed line', false, classification: $classification), 1, 0))
        ->toThrow(InvalidArgumentException::class);

    $stored = saveArticleKindsRow($page->id);

    expect(saveArticleKindsCounts())->toBe($before)
        ->and($stored->version_no)->toBe(1)
        ->and($stored->body_md)->toBe('Example line')
        ->and($stored->client_id)->toBeNull();
});

it('lets a sub-page be edited without a classification as a new version', function (): void {
    $hub = saveArticleKindsHub($this->save, $this->admin);
    $page = $this->save->createOfKind($this->admin, ArticleKindColumns::incidentPage($hub, IncidentPageType::Changes), ArticleInput::from('Example changes', 'Example line', false))->article;

    $result = $this->save->update($this->admin, $page, ArticleInput::from('Example changes', 'Changed line', false), 1, 0);

    expect($result->outcome)->toBe(SaveOutcome::Updated)
        ->and(saveArticleKindsRow($page->id)->version_no)->toBe(2);
});
