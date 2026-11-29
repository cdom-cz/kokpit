<?php

declare(strict_types=1);

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\AddIncidentPage;
use App\Domain\Knowledge\Actions\ArticleInput;
use App\Domain\Knowledge\Actions\ArticleKindColumns;
use App\Domain\Knowledge\Actions\ChangeIncidentActions;
use App\Domain\Knowledge\Actions\ChangeIncidentCauses;
use App\Domain\Knowledge\Actions\ChangeIncidentFollowUps;
use App\Domain\Knowledge\Actions\ChangeIncidentTimeline;
use App\Domain\Knowledge\Actions\CreateRetrospective;
use App\Domain\Knowledge\Actions\CreateTaskFromFollowUp;
use App\Domain\Knowledge\Actions\IncidentDetails;
use App\Domain\Knowledge\Actions\RefreshRetrospectiveOverview;
use App\Domain\Knowledge\Actions\SaveArticle;
use App\Domain\Knowledge\Actions\UpdateIncidentDetails;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Enums\IncidentPageType;
use App\Domain\Knowledge\Models\IncidentAction;
use App\Domain\Knowledge\Models\IncidentCause;
use App\Domain\Knowledge\Models\IncidentFollowUp;
use App\Domain\Knowledge\Models\IncidentTimelineEntry;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Knowledge\Models\RetrospectiveTimeOverview;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Activity;
use App\Domain\Tasks\Models\Task;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;

/*
 * Incidents, their sub-pages, their rows (causes, timeline entries, actions taken, follow-ups), retrospectives and the
 * time overview are the Admin's internal notes (D-19, INC-06, RETRO-04): a Partner, even of the client the incident
 * or the project belongs to, a Partner without a client, a user without a role and a guest read zero rows of any of
 * them, and every Action of Phase 21 refuses a Partner with an AuthorizationException and leaves the database as it
 * was. Phase 23 lets a Partner of a client list knowledge articles (viewAny), but the share scope admits general
 * articles only, so no incident, sub-page, retrospective or incident row is ever readable or changeable for them. Every text is fictional. Helpers carry the prefix `incidentVisibility`, because
 * Pest loads every test file into one namespace.
 */

/**
 * Runs the callback without the Partner scope, to read what the tests assert on.
 *
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
function incidentVisibilitySystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

/**
 * One incident with a sub-page, one row of every row type and one follow-up, plus the retrospective of a project of the
 * same client with its stored time overview. All of it belongs to client A, which the Partner of client A is told to
 * be the owner of. The Admin is the signed-in user while it is built, because the Actions read the authenticated user.
 *
 * @return array{
 *     clientId: string,
 *     project: Project,
 *     hub: KnowledgeArticle,
 *     page: KnowledgeArticle,
 *     retrospective: KnowledgeArticle,
 *     cause: IncidentCause,
 *     timeline: IncidentTimelineEntry,
 *     action: IncidentAction,
 *     followUp: IncidentFollowUp,
 *     overview: RetrospectiveTimeOverview
 * }
 */
function incidentVisibilitySeed(User $admin): array
{
    [$clientId] = Canary::twoClients();

    $project = incidentVisibilitySystem(static fn (): Project => Project::factory()->visible()->create(['client_id' => $clientId]));

    $hub = KnowledgeFixtures::incident(['title' => Canary::canary('incident_hub'), 'client_id' => $clientId, 'project_id' => $project->getKey()]);
    $page = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Runbook, ['title' => Canary::canary('incident_page')]);

    $cause = app(ChangeIncidentCauses::class)->add($admin, $hub, 'hypothesis', Canary::canary('incident_cause'), true);
    $timeline = app(ChangeIncidentTimeline::class)->add($admin, $hub, '2026-11-27 13:05', Canary::canary('incident_timeline'), true);
    $action = app(ChangeIncidentActions::class)->add($admin, $hub, Canary::canary('incident_action'), null, true);
    $followUp = app(ChangeIncidentFollowUps::class)->add($admin, $hub, Canary::canary('incident_follow_up'), null, null, null, true);

    $retrospective = app(CreateRetrospective::class)->handle($admin, $project)->article;
    $overview = incidentVisibilitySystem(static fn (): RetrospectiveTimeOverview => RetrospectiveTimeOverview::query()->where('retrospective_id', $retrospective->getKey())->firstOrFail());

    return [
        'clientId' => $clientId,
        'project' => $project,
        'hub' => $hub,
        'page' => $page,
        'retrospective' => $retrospective,
        'cause' => $cause,
        'timeline' => $timeline,
        'action' => $action,
        'followUp' => $followUp,
        'overview' => $overview,
    ];
}

/**
 * Row counts of the new kinds and models as seen by the current user, archived articles included.
 *
 * @return array<string, int>
 */
function incidentVisibilityCounts(): array
{
    return [
        'incident articles' => KnowledgeArticle::withTrashed()->where('kind', ArticleKind::Incident->value)->count(),
        'incident page articles' => KnowledgeArticle::withTrashed()->where('kind', ArticleKind::IncidentPage->value)->count(),
        'retrospective articles' => KnowledgeArticle::withTrashed()->where('kind', ArticleKind::Retrospective->value)->count(),
        'causes' => IncidentCause::query()->count(),
        'timeline entries' => IncidentTimelineEntry::query()->count(),
        'actions' => IncidentAction::query()->count(),
        'follow-ups' => IncidentFollowUp::query()->count(),
        'time overviews' => RetrospectiveTimeOverview::query()->count(),
    ];
}

/**
 * What a refused Action must leave untouched: the row counts of every table it could write, the activity rows and
 * the stored attributes of the hub, the follow-up and the overview.
 *
 * @param  array<string, mixed>  $rows  the seed
 * @return array<string, mixed>
 */
function incidentVisibilityState(array $rows): array
{
    return incidentVisibilitySystem(static fn (): array => [
        'articles' => KnowledgeArticle::withTrashed()->count(),
        'versions' => KnowledgeArticleVersion::query()->count(),
        'causes' => IncidentCause::query()->count(),
        'timeline entries' => IncidentTimelineEntry::query()->count(),
        'actions' => IncidentAction::query()->count(),
        'follow-ups' => IncidentFollowUp::query()->count(),
        'overviews' => RetrospectiveTimeOverview::query()->count(),
        'tasks' => Task::query()->withTrashed()->count(),
        'activity' => Activity::query()->count(),
        'hub' => KnowledgeArticle::withTrashed()->findOrFail($rows['hub']->getKey())->getAttributes(),
        'cause' => IncidentCause::query()->findOrFail($rows['cause']->getKey())->getAttributes(),
        'timeline' => IncidentTimelineEntry::query()->findOrFail($rows['timeline']->getKey())->getAttributes(),
        'action' => IncidentAction::query()->findOrFail($rows['action']->getKey())->getAttributes(),
        'follow-up' => IncidentFollowUp::query()->findOrFail($rows['followUp']->getKey())->getAttributes(),
        'overview' => RetrospectiveTimeOverview::query()->findOrFail($rows['overview']->getKey())->getAttributes(),
    ]);
}

beforeEach(function (): void {
    $this->admin = Canary::admin();
    $this->actingAs($this->admin);
    $this->rows = incidentVisibilitySeed($this->admin);
});

it('shows an Admin one row of every new kind and model', function (): void {
    expect(incidentVisibilityCounts())->toBe([
        'incident articles' => 1,
        'incident page articles' => 1,
        'retrospective articles' => 1,
        'causes' => 1,
        'timeline entries' => 1,
        'actions' => 1,
        'follow-ups' => 1,
        'time overviews' => 1,
    ]);
});

it('shows a Partner of the client of the incident and of the project none of the new rows', function (): void {
    $this->actingAs(Canary::partnerFor($this->rows['clientId']));

    expect(array_sum(incidentVisibilityCounts()))->toBe(0)
        ->and(KnowledgeArticle::query()->find($this->rows['hub']->getKey()))->toBeNull()
        ->and(KnowledgeArticle::withTrashed()->find($this->rows['retrospective']->getKey()))->toBeNull()
        ->and(IncidentFollowUp::query()->find($this->rows['followUp']->getKey()))->toBeNull()
        ->and(RetrospectiveTimeOverview::query()->find($this->rows['overview']->getKey()))->toBeNull();
});

it('shows a Partner without a client, a user without a role and a guest none of the new rows', function (): void {
    $this->actingAs(Canary::partnerFor(null));
    expect(array_sum(incidentVisibilityCounts()))->toBe(0);

    $this->actingAs(Canary::userWithoutRole($this->rows['clientId']));
    expect(array_sum(incidentVisibilityCounts()))->toBe(0);

    // A guest: no signed-in user, outside a system run.
    auth()->forgetGuards();
    expect(array_sum(incidentVisibilityCounts()))->toBe(0);
});

it('keeps the rows of an incident hidden from a Partner through the relations', function (): void {
    $hub = $this->rows['hub'];
    $this->actingAs(Canary::partnerFor($this->rows['clientId']));

    expect($hub->causes()->count())->toBe(0)
        ->and($hub->timelineEntries()->count())->toBe(0)
        ->and($hub->actionsTaken()->count())->toBe(0)
        ->and($hub->followUps()->count())->toBe(0);
});

it('grants a Partner of the client only viewAny on knowledge articles, refuses every other ability on every new row and model to every non-Admin, and admits the Admin', function (): void {
    $actors = [
        'partner of the client' => Canary::partnerFor($this->rows['clientId']),
        'partner without a client' => Canary::partnerFor(null),
        'user without a role' => Canary::userWithoutRole($this->rows['clientId']),
    ];

    /** @var array<class-string<Model>, list<Model>> $records */
    $records = [
        KnowledgeArticle::class => [$this->rows['hub'], $this->rows['page'], $this->rows['retrospective']],
        IncidentCause::class => [$this->rows['cause']],
        IncidentTimelineEntry::class => [$this->rows['timeline']],
        IncidentAction::class => [$this->rows['action']],
        IncidentFollowUp::class => [$this->rows['followUp']],
        RetrospectiveTimeOverview::class => [$this->rows['overview']],
    ];

    foreach ($records as $class => $instances) {
        foreach ($actors as $label => $actor) {
            // The policy re-asks the scoped query, which reads the authenticated user.
            $this->actingAs($actor);

            // The one Phase 23 grant: a Partner of a client may list articles. The scope admits kind general only, so
            // view on a hub, a sub-page or a retrospective is refused below.
            $mayList = $class === KnowledgeArticle::class && $label === 'partner of the client';

            expect(Gate::forUser($actor)->allows('viewAny', $class))->toBe($mayList, "{$label} viewAny {$class}")
                ->and(Gate::forUser($actor)->allows('create', $class))->toBeFalse("{$label} create {$class}");

            foreach ($instances as $record) {
                foreach (['view', 'update', 'delete', 'restore'] as $ability) {
                    expect(Gate::forUser($actor)->allows($ability, $record))->toBeFalse("{$label} {$ability} {$class}");
                }
            }
        }

        expect(Gate::forUser($this->admin)->allows('viewAny', $class))->toBeTrue("admin viewAny {$class}");
    }
});

it('refuses a Partner every creation of an incident, a sub-page and a retrospective through SaveArticle and changes nothing', function (): void {
    $partner = Canary::partnerFor($this->rows['clientId']);
    $state = incidentVisibilityState($this->rows);

    $this->actingAs($partner);

    $details = IncidentDetails::from('2026-11-27 13:05', 'Europe/Prague', 'sev3', 'open', 'Example system');
    $input = ArticleInput::from('Example refused title', 'Example refused body', false);

    expect(fn () => app(SaveArticle::class)->createOfKind($partner, ArticleKindColumns::incident($details), $input))->toThrow(AuthorizationException::class)
        ->and(fn () => app(SaveArticle::class)->createOfKind($partner, ArticleKindColumns::incidentPage($this->rows['hub'], IncidentPageType::Report), $input))->toThrow(AuthorizationException::class)
        ->and(fn () => app(SaveArticle::class)->createOfKind($partner, ArticleKindColumns::retrospective($this->rows['project']), $input))->toThrow(AuthorizationException::class)
        ->and(incidentVisibilityState($this->rows))->toBe($state);
});

it('refuses a Partner UpdateIncidentDetails and AddIncidentPage and changes nothing', function (): void {
    $partner = Canary::partnerFor($this->rows['clientId']);
    $state = incidentVisibilityState($this->rows);

    $this->actingAs($partner);

    $details = IncidentDetails::from('2026-12-01 09:00', 'Europe/Prague', 'sev1', 'closed', 'Example other system');

    expect(fn () => app(UpdateIncidentDetails::class)->handle($partner, $this->rows['hub'], $details))->toThrow(AuthorizationException::class)
        ->and(fn () => app(AddIncidentPage::class)->handle($partner, $this->rows['hub'], IncidentPageType::Overview))->toThrow(AuthorizationException::class)
        ->and(incidentVisibilityState($this->rows))->toBe($state);
});

it('refuses a Partner every change of the causes, timeline, actions taken and follow-ups and changes nothing', function (): void {
    $partner = Canary::partnerFor($this->rows['clientId']);
    $hub = $this->rows['hub'];
    $state = incidentVisibilityState($this->rows);

    $this->actingAs($partner);

    expect(fn () => app(ChangeIncidentCauses::class)->add($partner, $hub, 'confirmed', 'Example refused cause'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ChangeIncidentCauses::class)->update($partner, $hub, $this->rows['cause']->getKey(), 'confirmed', 'Example changed cause'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ChangeIncidentCauses::class)->remove($partner, $hub, $this->rows['cause']->getKey()))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ChangeIncidentTimeline::class)->add($partner, $hub, '2026-11-27 14:00', 'Example refused entry'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ChangeIncidentTimeline::class)->update($partner, $hub, $this->rows['timeline']->getKey(), '2026-11-27 14:00', 'Example changed entry'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ChangeIncidentTimeline::class)->remove($partner, $hub, $this->rows['timeline']->getKey()))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ChangeIncidentActions::class)->add($partner, $hub, 'Example refused step'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ChangeIncidentActions::class)->update($partner, $hub, $this->rows['action']->getKey(), 'Example changed step'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ChangeIncidentActions::class)->remove($partner, $hub, $this->rows['action']->getKey()))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ChangeIncidentFollowUps::class)->add($partner, $hub, 'Example refused follow-up', null, null))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ChangeIncidentFollowUps::class)->update($partner, $hub, $this->rows['followUp']->getKey(), 'Example changed follow-up', null, null, 'done'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ChangeIncidentFollowUps::class)->remove($partner, $hub, $this->rows['followUp']->getKey()))->toThrow(AuthorizationException::class)
        ->and(incidentVisibilityState($this->rows))->toBe($state);
});

it('refuses a Partner CreateTaskFromFollowUp and makes no task and no link', function (): void {
    $partner = Canary::partnerFor($this->rows['clientId']);
    $state = incidentVisibilityState($this->rows);

    $this->actingAs($partner);

    expect(fn () => app(CreateTaskFromFollowUp::class)->handle(
        $partner,
        $this->rows['hub'],
        $this->rows['followUp']->getKey(),
        $this->rows['project']->getKey(),
        'Example refused task',
        'Example refused description',
        null,
    ))->toThrow(AuthorizationException::class)
        ->and(incidentVisibilityState($this->rows))->toBe($state)
        ->and(incidentVisibilitySystem(fn (): ?string => IncidentFollowUp::query()->findOrFail($this->rows['followUp']->getKey())->task_id))->toBeNull();
});

it('refuses a Partner CreateRetrospective and RefreshRetrospectiveOverview and changes nothing', function (): void {
    $partner = Canary::partnerFor($this->rows['clientId']);
    $state = incidentVisibilityState($this->rows);

    $this->actingAs($partner);

    expect(fn () => app(CreateRetrospective::class)->handle($partner, $this->rows['project']))->toThrow(AuthorizationException::class)
        ->and(fn () => app(RefreshRetrospectiveOverview::class)->handle($partner, $this->rows['retrospective']))->toThrow(AuthorizationException::class)
        ->and(incidentVisibilityState($this->rows))->toBe($state);
});

it('refuses a user without a role and a Partner without a client the same Actions', function (): void {
    $state = incidentVisibilityState($this->rows);

    foreach ([Canary::userWithoutRole($this->rows['clientId']), Canary::partnerFor(null)] as $actor) {
        $this->actingAs($actor);

        expect(fn () => app(ChangeIncidentCauses::class)->add($actor, $this->rows['hub'], 'confirmed', 'Example refused cause'))->toThrow(AuthorizationException::class)
            ->and(fn () => app(RefreshRetrospectiveOverview::class)->handle($actor, $this->rows['retrospective']))->toThrow(AuthorizationException::class)
            ->and(fn () => app(CreateRetrospective::class)->handle($actor, $this->rows['project']))->toThrow(AuthorizationException::class)
            ->and(incidentVisibilityState($this->rows))->toBe($state);
    }
});
