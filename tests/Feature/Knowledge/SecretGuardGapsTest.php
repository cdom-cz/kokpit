<?php

declare(strict_types=1);

use App\Domain\Knowledge\Actions\ArticleClassification;
use App\Domain\Knowledge\Actions\ArticleInput;
use App\Domain\Knowledge\Actions\ArticleKindColumns;
use App\Domain\Knowledge\Actions\ChangeIncidentFollowUps;
use App\Domain\Knowledge\Actions\CreateFolder;
use App\Domain\Knowledge\Actions\CreateTaskFromFollowUp;
use App\Domain\Knowledge\Actions\IncidentDetails;
use App\Domain\Knowledge\Actions\RenameFolder;
use App\Domain\Knowledge\Actions\SaveArticle;
use App\Domain\Knowledge\Exceptions\IncidentEntryGuardRefused;
use App\Domain\Knowledge\Models\IncidentFollowUp;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Knowledge\Models\KnowledgeFolder;
use App\Domain\Knowledge\Support\MarkdownNormaliser;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Activity;
use App\Domain\Shared\Models\Tag;
use App\Domain\Shared\Tags\TagType;
use App\Domain\Tasks\Models\Task;
use App\Filament\Resources\IncidentResource\Pages\CreateIncident;
use App\Filament\Resources\IncidentResource\Pages\ViewIncident;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentFollowUpsRelationManager;
use App\Filament\Resources\KnowledgeArticleResource\Pages\CreateKnowledgeArticle;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ListKnowledgeArticles;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;
use Tests\Support\SecretFixtures;

/*
 * The secret guard on incident metadata, follow-up tasks and folder and tag names (v1.1 milestone audit; 21-REVIEW
 * WR-02 and WR-03), through the domain Actions and the panel. Every value is fictional, and secret-shaped text comes
 * from SecretFixtures, assembled at runtime. Helpers carry the prefix `guardGapsPanel`, because Pest loads every test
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
function guardGapsPanelSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

/**
 * The numbers of stored articles, version rows and activity rows, archived articles included.
 *
 * @return array{articles: int, versions: int, activities: int}
 */
function guardGapsPanelCounts(): array
{
    return guardGapsPanelSystem(static fn (): array => [
        'articles' => KnowledgeArticle::query()->withTrashed()->count(),
        'versions' => KnowledgeArticleVersion::query()->count(),
        'activities' => Activity::query()->count(),
    ]);
}

/**
 * The incident number of the stored incident with the given title.
 */
function guardGapsPanelNumber(string $title): int
{
    return guardGapsPanelSystem(static fn (): int => (int) KnowledgeArticle::query()->where('title', $title)->firstOrFail()->incident_number);
}

/**
 * The state of a valid create form of an incident; the overrides win.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function guardGapsPanelIncidentForm(array $overrides = []): array
{
    return [
        'occurred_timezone' => 'Europe/Prague',
        'occurred_at' => '2026-11-27 14:05',
        'severity' => 'sev2',
        'incident_status' => 'open',
        'affected_system' => 'Example billing',
        'title' => 'Example outage',
        'body' => 'Example description of the outage.',
        'sensitive' => false,
        ...$overrides,
    ];
}

/**
 * The names of every folder, sorted.
 *
 * @return list<string>
 */
function guardGapsPanelFolderNames(): array
{
    return guardGapsPanelSystem(static function (): array {
        $names = KnowledgeFolder::query()->pluck('name')->map(static fn (mixed $name): string => (string) $name)->all();
        sort($names);

        return array_values($names);
    });
}

/**
 * The knowledge tag names of the given article, or of every knowledge tag, sorted.
 *
 * @return list<string>
 */
function guardGapsPanelTagNames(?KnowledgeArticle $article = null): array
{
    return guardGapsPanelSystem(static function () use ($article): array {
        $tags = $article === null
            ? Tag::query()->where('type', TagType::Knowledge->value)->get()
            : KnowledgeArticle::query()->findOrFail($article->getKey())->tagsWithType(TagType::Knowledge->value);

        $names = $tags->map(static fn (Tag $tag): string => (string) $tag->name)->all();
        sort($names);

        return array_values($names);
    });
}

/**
 * The field errors of the ValidationException the callback throws; empty when it throws none.
 *
 * @param  Closure(): mixed  $callback
 * @return array<string, list<string>>
 */
function guardGapsPanelErrors(Closure $callback): array
{
    try {
        $callback();
    } catch (ValidationException $refused) {
        return $refused->errors();
    }

    return [];
}

/**
 * An incident hub that occurred at the instant the details dialog state below shows.
 *
 * @param  array<string, mixed>  $attributes
 */
function guardGapsPanelHub(array $attributes = []): KnowledgeArticle
{
    return KnowledgeFixtures::incident(['occurred_at' => CarbonImmutable::parse('2026-11-27 13:05', 'UTC'), ...$attributes]);
}

/**
 * The state of a valid details dialog of such a hub; the overrides win.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function guardGapsPanelDetails(array $overrides = []): array
{
    return [
        'occurred_timezone' => 'Europe/Prague',
        'occurred_at' => '2026-11-27 14:05',
        'severity' => 'sev3',
        'incident_status' => 'open',
        'affected_system' => 'Example system',
        ...$overrides,
    ];
}

function guardGapsPanelStored(KnowledgeArticle $hub): KnowledgeArticle
{
    return guardGapsPanelSystem(static fn (): KnowledgeArticle => KnowledgeArticle::query()->findOrFail($hub->getKey()));
}

/**
 * The properties of every activity row of the subject with the given event.
 *
 * @return list<array<string, mixed>>
 */
function guardGapsPanelEvents(KnowledgeArticle $hub, string $event): array
{
    return guardGapsPanelSystem(static fn (): array => Activity::query()
        ->where('subject_id', $hub->getKey())
        ->where('event', $event)
        ->get()
        ->map(static fn (Activity $row): array => collect($row->properties)->all())
        ->all());
}

/**
 * Every activity row as one JSON text, to look for needles in.
 */
function guardGapsPanelActivityLog(): string
{
    return guardGapsPanelSystem(static fn (): string => (string) json_encode(Activity::query()->get()->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

/**
 * The text of the mounted dialog's schema (the page html does not carry the modal of an action).
 */
function guardGapsPanelModalText(Testable $component): string
{
    return html_entity_decode(strip_tags((string) $component->instance()->getSchema('mountedActionSchema0')->toHtml()), ENT_QUOTES | ENT_HTML5);
}

/**
 * A hub with a project and one clean follow-up, and the follow-ups manager as the hub embeds it.
 *
 * @return array{hub: KnowledgeArticle, project: Project, followUp: IncidentFollowUp, manager: Testable}
 */
function guardGapsPanelFollowUp(bool $clientVisible = true): array
{
    $project = guardGapsPanelSystem(static fn (): Project => Project::factory()->create(['client_visible' => $clientVisible]));
    $hub = KnowledgeFixtures::incident(['client_id' => $project->client_id, 'project_id' => $project->getKey()]);

    $actor = auth()->user();
    $row = app(ChangeIncidentFollowUps::class)->add($actor, $hub, 'Example rotate keys', 'Example details', null);
    $followUp = guardGapsPanelSystem(static fn (): IncidentFollowUp => IncidentFollowUp::query()->findOrFail($row->getKey()));

    return [
        'hub' => $hub,
        'project' => $project,
        'followUp' => $followUp,
        'manager' => Livewire::test(IncidentFollowUpsRelationManager::class, ['ownerRecord' => $hub, 'pageClass' => ViewIncident::class]),
    ];
}

/**
 * The tasks of the project, archived ones included.
 *
 * @return list<Task>
 */
function guardGapsPanelTasks(Project $project): array
{
    return guardGapsPanelSystem(static fn (): array => Task::query()->withTrashed()->where('project_id', $project->getKey())->get()->all());
}

function guardGapsPanelTaskId(IncidentFollowUp $followUp): ?string
{
    return guardGapsPanelSystem(static fn (): ?string => IncidentFollowUp::query()->findOrFail($followUp->getKey())->task_id);
}

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(Canary::admin());
});

it('refuses a Blocking finding in the affected system on the create screen and consumes no number', function (): void {
    Livewire::test(CreateIncident::class)->fillForm(guardGapsPanelIncidentForm(['title' => 'Example first outage']))->call('create')->assertHasNoFormErrors();

    // The notification of the first create must not satisfy or break the assertion on the refused one.
    session()->forget('filament.notifications');

    $before = guardGapsPanelCounts();
    $secret = SecretFixtures::stripeLiveSecret();

    $page = Livewire::test(CreateIncident::class)
        ->fillForm(guardGapsPanelIncidentForm(['title' => 'Example guarded outage', 'affected_system' => 'Example system '.$secret]))
        ->call('create')
        ->assertHasFormErrors(['affected_system'])
        ->assertNotNotified();

    expect(guardGapsPanelCounts())->toBe($before)
        ->and((string) $page->errors()->first('data.affected_system'))->toContain(__('knowledge.guard.rules.stripe_secret'));

    foreach (SecretFixtures::needles($secret) as $needle) {
        expect(json_encode($page->errors()->toArray()))->not->toContain($needle)
            ->and($page->html(true))->not->toContain($needle);
    }

    Livewire::test(CreateIncident::class)->fillForm(guardGapsPanelIncidentForm(['title' => 'Example next outage']))->call('create')->assertHasNoFormErrors();

    expect(guardGapsPanelNumber('Example next outage'))->toBe(guardGapsPanelNumber('Example first outage') + 1);
});

it('refuses an Ambiguous finding in the affected system on the create screen and offers no save anyway', function (): void {
    $secret = SecretFixtures::passwordAssignment();
    $before = guardGapsPanelCounts();

    $page = Livewire::test(CreateIncident::class)
        ->fillForm(guardGapsPanelIncidentForm(['affected_system' => 'Example system '.$secret]))
        ->call('create')
        ->assertHasFormErrors(['affected_system'])
        ->assertNotNotified();

    expect($page->instance()->canSaveAnyway())->toBeFalse()
        ->and(guardGapsPanelCounts())->toBe($before)
        ->and((string) $page->errors()->first('data.affected_system'))->toContain(__('knowledge.guard.rules.password_assignment'));

    foreach (SecretFixtures::needles($secret) as $needle) {
        expect(json_encode($page->errors()->toArray()))->not->toContain($needle)
            ->and($page->html(true))->not->toContain($needle);
    }
});

it('does not let the save-anyway acknowledgment of the body pass a finding in the affected system', function (): void {
    $before = guardGapsPanelCounts();

    $page = Livewire::test(CreateIncident::class)
        ->fillForm(guardGapsPanelIncidentForm(['body' => SecretFixtures::bodyWith(SecretFixtures::passwordAssignment(), 2)]))
        ->call('create')
        ->assertHasNoFormErrors();

    expect($page->instance()->canSaveAnyway())->toBeTrue();

    $page->fillForm(['affected_system' => 'Example system '.SecretFixtures::passwordAssignment()])
        ->call('saveAnyway')
        ->assertHasFormErrors(['affected_system']);

    expect(guardGapsPanelCounts())->toBe($before);
});

it('refuses a finding in the affected system in the domain even when the call acknowledges the body', function (): void {
    $details = IncidentDetails::from(now(), 'Europe/Prague', 'sev2', 'open', 'Example system '.SecretFixtures::passwordAssignment());
    $actor = Canary::admin();
    $before = guardGapsPanelCounts();
    $fields = [];

    try {
        app(SaveArticle::class)->createOfKind(
            $actor,
            ArticleKindColumns::incident($details),
            ArticleInput::from('Example outage', 'Example description of the outage.', false),
            acknowledge: true,
        );
    } catch (ValidationException $refused) {
        $fields = array_keys($refused->errors());
    }

    expect($fields)->toBe(['affected_system'])
        ->and(guardGapsPanelCounts())->toBe($before);
});

it('refuses a secret in the name of a new folder on the list screen', function (): void {
    $secret = SecretFixtures::awsAccessKey();

    $page = Livewire::test(ListKnowledgeArticles::class)
        ->callAction('createFolder', ['name' => 'Example '.$secret])
        ->assertHasActionErrors(['name']);

    expect(guardGapsPanelFolderNames())->toBe([]);

    foreach (SecretFixtures::needles($secret) as $needle) {
        expect(json_encode($page->errors()->toArray()))->not->toContain($needle);
    }
});

it('refuses a secret in a folder name on create under a parent and on rename', function (): void {
    $parent = KnowledgeFixtures::folder('Example ops');
    $folder = KnowledgeFixtures::folder('Example servers');
    $actor = Canary::admin();

    $entropy = SecretFixtures::highEntropyString();
    $created = guardGapsPanelErrors(static fn (): mixed => app(CreateFolder::class)->handle($actor, $entropy, (string) $parent->getKey()));

    $token = SecretFixtures::githubToken();
    $renamed = guardGapsPanelErrors(static fn (): mixed => app(RenameFolder::class)->handle($actor, (string) $folder->getKey(), $token));

    expect(array_keys($created))->toBe(['name'])
        ->and($created['name'][0])->toContain(__('knowledge.guard.rules.high_entropy_string'))
        ->and(array_keys($renamed))->toBe(['name'])
        ->and($renamed['name'][0])->toContain(__('knowledge.guard.rules.github_token'))
        ->and(guardGapsPanelFolderNames())->toBe(['Example ops', 'Example servers']);

    foreach ([...SecretFixtures::needles($entropy), ...SecretFixtures::needles($token)] as $needle) {
        expect(json_encode([$created, $renamed]))->not->toContain($needle);
    }
});

it('refuses a secret in a new tag name on the article create screen and stores nothing', function (): void {
    $secret = SecretFixtures::awsAccessKey();
    $before = guardGapsPanelCounts();

    $page = Livewire::test(CreateKnowledgeArticle::class)
        ->fillForm(['title' => 'Example tagged article', 'body' => 'Example text.', 'tags' => ['Example ops', $secret]])
        ->call('create')
        ->assertHasFormErrors(['tags']);

    expect(guardGapsPanelCounts())->toBe($before)
        ->and(guardGapsPanelTagNames())->toBe([])
        ->and((string) $page->errors()->first('data.tags'))->toContain(__('knowledge.guard.rules.aws_access_key'));

    foreach (SecretFixtures::needles($secret) as $needle) {
        expect(json_encode($page->errors()->toArray()))->not->toContain($needle);
    }
});

it('still attaches an existing knowledge tag, whatever its name looks like', function (): void {
    $name = SecretFixtures::passwordAssignment();
    guardGapsPanelSystem(static fn (): mixed => Tag::findOrCreate($name, TagType::Knowledge->value));

    $result = app(SaveArticle::class)->create(Canary::admin(), ArticleInput::from(
        'Example article',
        'Example text.',
        false,
        classification: ArticleClassification::from(null, null, null, [mb_strtoupper($name)]),
    ));

    expect(guardGapsPanelTagNames($result->article))->toBe([$name])
        ->and(guardGapsPanelTagNames())->toBe([$name]);
});

it('refuses a classification-only change that adds a secret-shaped tag', function (): void {
    $body = app(MarkdownNormaliser::class)->normalise('Example text.');
    $article = KnowledgeFixtures::taggedArticle(['Example ops'], ['body_md' => $body]);
    $stored = guardGapsPanelSystem(static fn (): KnowledgeArticle => KnowledgeArticle::query()->findOrFail($article->getKey()));
    $actor = Canary::admin();
    $secret = SecretFixtures::awsAccessKey();
    $before = guardGapsPanelCounts();

    $errors = guardGapsPanelErrors(static fn (): mixed => app(SaveArticle::class)->update(
        $actor,
        $stored,
        ArticleInput::from($stored->title, $body, false, classification: ArticleClassification::from(null, null, null, ['Example ops', $secret])),
        $stored->version_no,
        $stored->redaction_no,
    ));

    expect(array_keys($errors))->toBe(['tags'])
        ->and(guardGapsPanelCounts())->toBe($before)
        ->and(guardGapsPanelTagNames($article))->toBe(['Example ops'])
        ->and(guardGapsPanelTagNames())->toBe(['Example ops']);

    foreach (SecretFixtures::needles($secret) as $needle) {
        expect(json_encode($errors))->not->toContain($needle);
    }
});

it('keeps the details dialog open when a Blocking affected system is refused and stores nothing', function (): void {
    $hub = guardGapsPanelHub();
    $secret = SecretFixtures::stripeLiveSecret();

    $page = Livewire::test(ViewIncident::class, ['record' => $hub->getRouteKey()])
        ->callAction('editDetails', guardGapsPanelDetails(['affected_system' => 'Example '.$secret]))
        ->assertActionHalted('editDetails')
        ->assertNotNotified();

    $findings = $page->instance()->entryGuardFindings;
    $html = guardGapsPanelModalText($page);
    $stored = guardGapsPanelStored($hub);

    expect($stored->affected_system)->toBe('Example system')
        ->and($stored->sensitive)->toBeFalse()
        ->and($findings)->toHaveCount(1)
        ->and($findings[0]['field'])->toBe('affected_system')
        ->and($findings[0]['severity'])->toBe('blocking')
        ->and($page->instance()->refusedEntryHash)->toBeNull()
        ->and($html)->toContain('Dotčený systém')
        ->and($html)->toContain(__('knowledge.guard.rules.stripe_secret'))
        ->and($html)->not->toContain(__('knowledge.incident_entries.guard.acknowledge'));

    foreach (SecretFixtures::needles($secret) as $needle) {
        expect($html)->not->toContain($needle)
            ->and(json_encode($findings))->not->toContain($needle)
            ->and(guardGapsPanelActivityLog())->not->toContain($needle);
    }
});

it('saves an Ambiguous affected system only through the toggle, marks the incident sensitive and logs no text', function (): void {
    $hub = guardGapsPanelHub();
    $secret = SecretFixtures::passwordAssignment();

    $page = Livewire::test(ViewIncident::class, ['record' => $hub->getRouteKey()])
        ->callAction('editDetails', guardGapsPanelDetails(['affected_system' => 'Example '.$secret]))
        ->assertActionHalted('editDetails');

    expect($page->instance()->refusedEntryHash)->not->toBeNull()
        ->and(guardGapsPanelModalText($page))->toContain(__('knowledge.incident_entries.guard.acknowledge'))
        ->and(guardGapsPanelStored($hub)->affected_system)->toBe('Example system');

    $page->fillForm(['acknowledge_secret' => true])
        ->callMountedAction()
        ->assertNotified('Údaje incidentu uloženy');

    $stored = guardGapsPanelStored($hub);

    expect($stored->affected_system)->toBe('Example '.$secret)
        ->and($stored->sensitive)->toBeTrue()
        ->and(guardGapsPanelEvents($hub, 'secret_acknowledged'))->toEqual([['rules' => ['password_assignment'], 'fields' => ['affected_system']]]);

    foreach (SecretFixtures::needles($secret) as $needle) {
        expect(guardGapsPanelActivityLog())->not->toContain($needle);
    }
});

it('does not acknowledge an affected system that was changed after the refusal', function (): void {
    $hub = guardGapsPanelHub();

    $page = Livewire::test(ViewIncident::class, ['record' => $hub->getRouteKey()])
        ->callAction('editDetails', guardGapsPanelDetails(['affected_system' => 'Example '.SecretFixtures::passwordAssignment()]))
        ->assertActionHalted('editDetails');

    $firstHash = $page->instance()->refusedEntryHash;

    $page->fillForm(['affected_system' => 'Example other '.SecretFixtures::passwordAssignment(), 'acknowledge_secret' => true])
        ->callMountedAction()
        ->assertActionHalted('editDetails');

    expect($page->instance()->refusedEntryHash)->not->toBeNull()->not->toBe($firstHash)
        ->and(guardGapsPanelStored($hub)->affected_system)->toBe('Example system')
        ->and(guardGapsPanelStored($hub)->sensitive)->toBeFalse()
        ->and(guardGapsPanelEvents($hub, 'secret_acknowledged'))->toBe([]);
});

it('does not scan an affected system that did not change', function (): void {
    $system = 'Example '.SecretFixtures::githubToken();
    $hub = guardGapsPanelHub(['affected_system' => $system]);

    Livewire::test(ViewIncident::class, ['record' => $hub->getRouteKey()])
        ->callAction('editDetails', guardGapsPanelDetails(['affected_system' => $system, 'severity' => 'sev1']))
        ->assertNotified('Údaje incidentu uloženy');

    expect(guardGapsPanelStored($hub)->severity?->value)->toBe('sev1')
        ->and(guardGapsPanelStored($hub)->sensitive)->toBeFalse();
});

it('creates no task from a follow-up when the typed title holds a Blocking secret', function (): void {
    ['project' => $project, 'followUp' => $followUp, 'manager' => $manager] = guardGapsPanelFollowUp();
    $secret = SecretFixtures::githubToken();

    $manager->callTableAction('createTask', $followUp, [
        'project_id' => $project->getKey(),
        'title' => 'Example '.$secret,
        'description' => 'Example details',
        'due_date' => null,
    ])->assertActionMounted(TestAction::make('createTask')->table($followUp))->assertNotNotified();

    $findings = $manager->instance()->entryGuardFindings;
    $html = guardGapsPanelModalText($manager);

    expect(guardGapsPanelTasks($project))->toBe([])
        ->and(guardGapsPanelTaskId($followUp))->toBeNull()
        ->and($findings[0]['field'])->toBe('title')
        ->and($manager->instance()->refusedEntryHash)->toBeNull()
        ->and($html)->toContain(__('knowledge.guard.rules.github_token'));

    foreach (SecretFixtures::needles($secret) as $needle) {
        expect($html)->not->toContain($needle)
            ->and(json_encode($findings))->not->toContain($needle)
            ->and(guardGapsPanelActivityLog())->not->toContain($needle);
    }
});

it('refuses an Ambiguous finding for a client-visible project and offers no acknowledgment', function (): void {
    ['hub' => $hub, 'project' => $project, 'followUp' => $followUp, 'manager' => $manager] = guardGapsPanelFollowUp();
    $description = "Example note\n".SecretFixtures::passwordAssignment();

    $manager->callTableAction('createTask', $followUp, [
        'project_id' => $project->getKey(),
        'title' => 'Example rotate keys',
        'description' => $description,
        'due_date' => null,
    ])->assertActionMounted(TestAction::make('createTask')->table($followUp));

    expect($manager->instance()->refusedEntryHash)->toBeNull()
        ->and(guardGapsPanelModalText($manager))->toContain(__('knowledge.incident_entries.guard.ambiguous_refused_body'))
        ->and(guardGapsPanelModalText($manager))->not->toContain(__('knowledge.incident_entries.guard.acknowledge'));

    // The domain refuses it too, whatever the flag says.
    expect(fn (): mixed => app(CreateTaskFromFollowUp::class)->handle(auth()->user(), $hub, $followUp->getKey(), $project->getKey(), 'Example rotate keys', $description, null, acknowledge: true))
        ->toThrow(IncidentEntryGuardRefused::class);

    expect(guardGapsPanelTasks($project))->toBe([])
        ->and(guardGapsPanelTaskId($followUp))->toBeNull()
        ->and(guardGapsPanelStored($hub)->sensitive)->toBeFalse()
        ->and(guardGapsPanelEvents($hub, 'secret_acknowledged'))->toBe([]);
});

it('creates the task of an Ambiguous description only through the toggle and marks the incident sensitive', function (): void {
    ['hub' => $hub, 'project' => $project, 'followUp' => $followUp, 'manager' => $manager] = guardGapsPanelFollowUp(clientVisible: false);
    $secret = SecretFixtures::passwordAssignment();

    $manager->callTableAction('createTask', $followUp, [
        'project_id' => $project->getKey(),
        'title' => 'Example rotate keys',
        'description' => "Example note\n".$secret,
        'due_date' => null,
    ])->assertActionMounted(TestAction::make('createTask')->table($followUp));

    expect(guardGapsPanelTasks($project))->toBe([])
        ->and($manager->instance()->refusedEntryHash)->not->toBeNull()
        ->and(guardGapsPanelModalText($manager))->toContain('Popis úkolu')
        ->and(guardGapsPanelModalText($manager))->toContain(__('knowledge.incident_entries.guard.acknowledge'));

    $manager->fillForm(['acknowledge_secret' => true])
        ->callMountedTableAction()
        ->assertDispatched('incident-hub-changed');

    $tasks = guardGapsPanelTasks($project);

    expect($tasks)->toHaveCount(1)
        ->and(guardGapsPanelTaskId($followUp))->toBe($tasks[0]->getKey())
        ->and(guardGapsPanelStored($hub)->sensitive)->toBeTrue()
        ->and(guardGapsPanelEvents($hub, 'secret_acknowledged'))->toEqual([[
            'rules' => ['password_assignment'],
            'entry' => 'follow_up',
            'entry_id' => $followUp->getKey(),
            'task_id' => $tasks[0]->getKey(),
        ]]);

    foreach (SecretFixtures::needles($secret) as $needle) {
        expect(json_encode(guardGapsPanelEvents($hub, 'secret_acknowledged')))->not->toContain($needle)
            ->and(json_encode(guardGapsPanelEvents($hub, 'follow_up_task_created')))->not->toContain($needle);
    }
});

it('refuses a Blocking title in the domain, and answers a linked follow-up without scanning', function (): void {
    ['hub' => $hub, 'project' => $project, 'followUp' => $followUp] = guardGapsPanelFollowUp();
    $actor = auth()->user();
    $title = 'Example '.SecretFixtures::githubToken();
    $create = static fn (string $text): mixed => app(CreateTaskFromFollowUp::class)
        ->handle($actor, $hub, $followUp->getKey(), $project->getKey(), $text, null, null, acknowledge: true);

    expect(static fn (): mixed => $create($title))->toThrow(IncidentEntryGuardRefused::class)
        ->and(guardGapsPanelTasks($project))->toBe([])
        ->and(guardGapsPanelTaskId($followUp))->toBeNull();

    $first = $create('Example rotate keys');
    $second = $create($title);

    expect($first->created)->toBeTrue()
        ->and($second->created)->toBeFalse()
        ->and($second->task->getKey())->toBe($first->task->getKey())
        ->and(guardGapsPanelTasks($project))->toHaveCount(1);
});
