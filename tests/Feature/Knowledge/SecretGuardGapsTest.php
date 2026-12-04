<?php

declare(strict_types=1);

use App\Domain\Knowledge\Actions\ArticleClassification;
use App\Domain\Knowledge\Actions\ArticleInput;
use App\Domain\Knowledge\Actions\ArticleKindColumns;
use App\Domain\Knowledge\Actions\CreateFolder;
use App\Domain\Knowledge\Actions\IncidentDetails;
use App\Domain\Knowledge\Actions\RenameFolder;
use App\Domain\Knowledge\Actions\SaveArticle;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Knowledge\Models\KnowledgeFolder;
use App\Domain\Knowledge\Support\MarkdownNormaliser;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Activity;
use App\Domain\Shared\Models\Tag;
use App\Domain\Shared\Tags\TagType;
use App\Filament\Resources\IncidentResource\Pages\CreateIncident;
use App\Filament\Resources\KnowledgeArticleResource\Pages\CreateKnowledgeArticle;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ListKnowledgeArticles;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;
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

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(Canary::admin());
});

it('refuses a Blocking finding in the affected system on the create screen and consumes no number', function (): void {
    Livewire::test(CreateIncident::class)->fillForm(guardGapsPanelIncidentForm(['title' => 'Example first outage']))->call('create')->assertHasNoFormErrors();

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
