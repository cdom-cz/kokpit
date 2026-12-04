<?php

declare(strict_types=1);

use App\Domain\Knowledge\Actions\ArticleInput;
use App\Domain\Knowledge\Actions\ArticleKindColumns;
use App\Domain\Knowledge\Actions\IncidentDetails;
use App\Domain\Knowledge\Actions\SaveArticle;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Activity;
use App\Filament\Resources\IncidentResource\Pages\CreateIncident;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\Canary;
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
