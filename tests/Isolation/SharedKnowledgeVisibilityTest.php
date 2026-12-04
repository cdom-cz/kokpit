<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Client;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleImage;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Knowledge\Models\KnowledgeFolder;
use App\Domain\Knowledge\Policies\KnowledgeArticleImagePolicy;
use App\Domain\Knowledge\Policies\KnowledgeArticlePolicy;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Policies\AdminOnlyPolicy;
use App\Http\Controllers\KnowledgeAttachmentController;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;

/*
 * A Partner reads exactly the shared articles of the own client (Phase 23, SHARE-02, SHARE-03, SEC-04): shared, of kind
 * general, not sensitive, not archived, linked to a project only while the project is visible to the Partner, and of a
 * client that is not archived. The images follow the articles. Every text is fictional and assembled with
 * Canary::canary(). Helpers carry the prefix `sharedKnowledgeVisibility`, because Pest loads every test file into one
 * namespace.
 */

/**
 * Runs the callback without the Partner scope, to change or read what the tests assert on.
 *
 * @template T
 *
 * @param  callable(): T  $callback
 * @return T
 */
function sharedKnowledgeVisibilitySystem(callable $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Storage::fake('local');

    [$this->clientA, $this->clientB] = Canary::twoClients();
    $this->admin = Canary::admin();
});

it('reads the shared general article of the own client and not an unshared article of the same client', function (): void {
    $shared = KnowledgeFixtures::shared($this->clientA, ['title' => Canary::canary('shared')]);
    $unshared = KnowledgeFixtures::article(['title' => Canary::canary('unshared'), 'client_id' => $this->clientA]);

    $this->actingAs(Canary::partnerFor($this->clientA));

    expect(KnowledgeArticle::query()->pluck('id')->all())->toBe([$shared->getKey()])
        ->and(KnowledgeArticle::query()->find($unshared->getKey()))->toBeNull()
        ->and(KnowledgeArticle::query()->find($shared->getKey()))->not->toBeNull();

    $this->actingAs($this->admin);

    expect(KnowledgeArticle::query()->count())->toBe(2);
});

it('grants a Partner viewAny and view of the shared article and denies view of the unshared one', function (): void {
    $shared = KnowledgeFixtures::shared($this->clientA);
    $unshared = KnowledgeFixtures::article(['client_id' => $this->clientA]);
    $partner = Canary::partnerFor($this->clientA);
    $this->actingAs($partner);

    expect(Gate::forUser($partner)->allows('viewAny', KnowledgeArticle::class))->toBeTrue()
        ->and(Gate::forUser($partner)->allows('view', $shared))->toBeTrue()
        ->and(Gate::forUser($partner)->allows('view', $unshared))->toBeFalse();
});

it('reads the image of the shared article and answers the image of an unshared article as if it did not exist', function (): void {
    $partner = Canary::partnerFor($this->clientA);
    $shared = KnowledgeFixtures::shared($this->clientA);
    $unshared = KnowledgeFixtures::article(['client_id' => $this->clientA]);
    $sharedImage = KnowledgeFixtures::shownImage($shared, $this->admin);
    $unsharedImage = KnowledgeFixtures::shownImage($unshared, $this->admin);
    $bytes = (string) Storage::disk('local')->get($sharedImage->storagePath());

    $this->actingAs($partner);

    expect(KnowledgeArticleImage::query()->pluck('id')->all())->toBe([$sharedImage->getKey()]);

    $response = $this->get(KnowledgeAttachmentController::path($sharedImage->getKey()))->assertOk();
    $cacheControl = (string) $response->headers->get('Cache-Control');

    expect($response->streamedContent())->toBe($bytes)
        ->and($response->headers->get('Content-Type'))->toBe('image/png')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($cacheControl)->toContain('private')
        ->and($cacheControl)->toContain('max-age=300');

    $this->get(KnowledgeAttachmentController::path($unsharedImage->getKey()))->assertNotFound();
});

it('serves the Admin both images, so the refusal comes from the scope', function (): void {
    $sharedImage = KnowledgeFixtures::image(KnowledgeFixtures::shared($this->clientA), $this->admin);
    $unsharedImage = KnowledgeFixtures::image(KnowledgeFixtures::article(['client_id' => $this->clientA]), $this->admin);

    $this->actingAs($this->admin);

    expect(KnowledgeArticle::query()->count())->toBe(2)
        ->and(KnowledgeArticleImage::query()->count())->toBe(2);

    $this->get(KnowledgeAttachmentController::path($sharedImage->getKey()))->assertOk();
    $this->get(KnowledgeAttachmentController::path($unsharedImage->getKey()))->assertOk();
});

it('registers the two knowledge policies for the article and its image', function (): void {
    expect(Gate::getPolicyFor(KnowledgeArticle::class))->toBeInstanceOf(KnowledgeArticlePolicy::class)
        ->and(Gate::getPolicyFor(KnowledgeArticleImage::class))->toBeInstanceOf(KnowledgeArticleImagePolicy::class);
});

/**
 * The ids a Partner reads through the three article queries: the live ones, the live and archived ones, the archived
 * ones only. An archived shared article must be in none of them (D-05, Pitfall 2).
 *
 * @return array{live: list<string>, withTrashed: list<string>, onlyTrashed: list<string>}
 */
function sharedKnowledgeVisibilityReads(): array
{
    return [
        'live' => KnowledgeArticle::query()->pluck('id')->all(),
        'withTrashed' => KnowledgeArticle::withTrashed()->pluck('id')->all(),
        'onlyTrashed' => KnowledgeArticle::onlyTrashed()->pluck('id')->all(),
    ];
}

/**
 * A visible project of a client, written in a system run.
 */
function sharedKnowledgeVisibilityProject(string $clientId, bool $visible = true): Project
{
    return sharedKnowledgeVisibilitySystem(static fn (): Project => Project::factory()->create([
        'client_id' => $clientId,
        'client_visible' => $visible,
    ]));
}

it('hides a sensitive article, an incident, a sub-page, a retrospective, an archived shared article and the article of another client, whatever the query', function (): void {
    $shared = KnowledgeFixtures::shared($this->clientA, ['title' => Canary::canary('shared')]);
    $project = sharedKnowledgeVisibilityProject($this->clientA);

    KnowledgeFixtures::article(['title' => Canary::canary('sensitive'), 'client_id' => $this->clientA, 'sensitive' => true]);
    $hub = KnowledgeFixtures::incident(['title' => Canary::canary('incident'), 'client_id' => $this->clientA]);
    KnowledgeFixtures::incidentPage($hub, attributes: ['title' => Canary::canary('page')]);
    KnowledgeFixtures::retrospective($project, ['title' => Canary::canary('retrospective')]);
    KnowledgeFixtures::archived(['title' => Canary::canary('archived'), 'client_id' => $this->clientA, 'client_visible' => true]);
    KnowledgeFixtures::shared($this->clientB, ['title' => Canary::canary('other_client')]);

    $this->actingAs(Canary::partnerFor($this->clientA));

    expect(sharedKnowledgeVisibilityReads())->toBe([
        'live' => [$shared->getKey()],
        'withTrashed' => [$shared->getKey()],
        'onlyTrashed' => [],
    ]);

    $this->actingAs($this->admin);

    expect(KnowledgeArticle::withTrashed()->count())->toBeGreaterThanOrEqual(7);
});

it('returns an article of a project only while the project is visible to the Partner', function (): void {
    $project = sharedKnowledgeVisibilityProject($this->clientA, visible: false);
    $linked = KnowledgeFixtures::shared($this->clientA, ['project_id' => $project->getKey()]);
    $partner = Canary::partnerFor($this->clientA);

    $this->actingAs($partner);

    // A hidden project hides its article.
    expect(KnowledgeArticle::query()->pluck('id')->all())->toBe([]);

    // Making the project visible shows the article again.
    sharedKnowledgeVisibilitySystem(static fn () => $project->forceFill(['client_visible' => true])->save());

    expect(KnowledgeArticle::query()->pluck('id')->all())->toBe([$linked->getKey()])
        ->and(Gate::forUser($partner)->allows('view', $linked))->toBeTrue();

    // An archived project hides it again.
    sharedKnowledgeVisibilitySystem(static fn () => $project->delete());

    expect(KnowledgeArticle::query()->pluck('id')->all())->toBe([])
        ->and(Gate::forUser($partner)->allows('view', $linked))->toBeFalse();
});

it('hides the shared article of an archived client, also one without a project', function (): void {
    $shared = KnowledgeFixtures::shared($this->clientA);

    $this->actingAs(Canary::partnerFor($this->clientA));

    expect(KnowledgeArticle::query()->pluck('id')->all())->toBe([$shared->getKey()]);

    $clientId = $this->clientA;
    sharedKnowledgeVisibilitySystem(static fn () => Client::query()->whereKey($clientId)->firstOrFail()->delete());

    expect(sharedKnowledgeVisibilityReads())->toBe(['live' => [], 'withTrashed' => [], 'onlyTrashed' => []]);

    $this->actingAs($this->admin);

    expect(KnowledgeArticle::query()->count())->toBe(1);
});

it('shows a Partner of client B only the shared article of B and every other account no row at all', function (): void {
    $sharedA = KnowledgeFixtures::shared($this->clientA);
    $sharedB = KnowledgeFixtures::shared($this->clientB);

    $none = ['live' => [], 'withTrashed' => [], 'onlyTrashed' => []];

    // A guest: no signed-in user, outside a system run.
    expect(sharedKnowledgeVisibilityReads())->toBe($none);

    $this->actingAs(Canary::partnerFor($this->clientB));

    expect(sharedKnowledgeVisibilityReads()['live'])->toBe([$sharedB->getKey()])
        ->and(KnowledgeArticle::query()->find($sharedA->getKey()))->toBeNull();

    $this->actingAs(Canary::partnerFor(null));
    expect(sharedKnowledgeVisibilityReads())->toBe($none);

    $this->actingAs(Canary::userWithoutRole($this->clientA));
    expect(sharedKnowledgeVisibilityReads())->toBe($none);
});

it('grants a Partner of the client only viewAny and view of a visible shared article and the Admin every ability', function (): void {
    $shared = KnowledgeFixtures::shared($this->clientA);
    $partner = Canary::partnerFor($this->clientA);
    $this->actingAs($partner);

    expect(Gate::forUser($partner)->allows('viewAny', KnowledgeArticle::class))->toBeTrue()
        ->and(Gate::forUser($partner)->allows('view', $shared))->toBeTrue()
        ->and(Gate::forUser($partner)->allows('create', KnowledgeArticle::class))->toBeFalse();

    foreach (['update', 'delete', 'restore', 'forceDelete', 'replicate', 'share', 'export'] as $ability) {
        expect(Gate::forUser($partner)->allows($ability, $shared))->toBeFalse("partner {$ability}");
    }

    foreach (['view', 'update', 'delete', 'restore', 'forceDelete', 'replicate', 'share', 'export'] as $ability) {
        expect(Gate::forUser($this->admin)->allows($ability, $shared))->toBeTrue("admin {$ability}");
    }

    expect(Gate::forUser($this->admin)->allows('viewAny', KnowledgeArticle::class))->toBeTrue()
        ->and(Gate::forUser($this->admin)->allows('create', KnowledgeArticle::class))->toBeTrue();
});

it('refuses view of the shared article to a Partner of another client, a Partner without a client and a user without a role', function (): void {
    $shared = KnowledgeFixtures::shared($this->clientA);

    foreach ([Canary::partnerFor($this->clientB), Canary::partnerFor(null), Canary::userWithoutRole($this->clientA)] as $actor) {
        expect(Gate::forUser($actor)->allows('view', $shared))->toBeFalse();
    }

    expect(Gate::forUser(Canary::partnerFor(null))->allows('viewAny', KnowledgeArticle::class))->toBeFalse()
        ->and(Gate::forUser(Canary::userWithoutRole($this->clientA))->allows('viewAny', KnowledgeArticle::class))->toBeFalse();
});

it('re-asks the scope on view, so an instance whose sharing was withdrawn after it was loaded is refused', function (): void {
    $shared = KnowledgeFixtures::shared($this->clientA);
    $partner = Canary::partnerFor($this->clientA);
    $this->actingAs($partner);

    expect(Gate::forUser($partner)->allows('view', $shared))->toBeTrue();

    // The instance in memory still says it is shared; the row no longer does.
    sharedKnowledgeVisibilitySystem(static fn () => KnowledgeArticle::query()->whereKey($shared->getKey())->firstOrFail()->forceFill(['client_visible' => false])->save());

    expect($shared->client_visible)->toBeTrue()
        ->and(Gate::forUser($partner)->allows('view', $shared))->toBeFalse();
});

it('keeps versions and folders admin-only and hides the versions of a shared article from a Partner', function (): void {
    $shared = KnowledgeFixtures::shared($this->clientA);
    $folder = KnowledgeFixtures::folder(Canary::canary('folder'));
    $version = sharedKnowledgeVisibilitySystem(static fn (): KnowledgeArticleVersion => KnowledgeArticleVersion::query()->where('article_id', $shared->getKey())->firstOrFail());
    $partner = Canary::partnerFor($this->clientA);

    foreach ([KnowledgeArticleVersion::class, KnowledgeFolder::class] as $class) {
        expect(Gate::getPolicyFor($class))->toBeInstanceOf(AdminOnlyPolicy::class);
    }

    expect(Gate::forUser($partner)->allows('view', $version))->toBeFalse()
        ->and(Gate::forUser($partner)->allows('view', $folder))->toBeFalse();

    $this->actingAs($partner);

    expect($shared->versions()->count())->toBe(0)
        ->and(KnowledgeArticleVersion::query()->count())->toBe(0)
        ->and(KnowledgeFolder::query()->count())->toBe(0);
});

it('hides the pending image and every image of a hidden article from a Partner and refuses view of them', function (): void {
    $shared = KnowledgeFixtures::shownImage(KnowledgeFixtures::shared($this->clientA), $this->admin);
    $pending = KnowledgeFixtures::image(null, $this->admin);
    $ofUnshared = KnowledgeFixtures::shownImage(KnowledgeFixtures::article(['client_id' => $this->clientA]), $this->admin);
    $ofOtherClient = KnowledgeFixtures::shownImage(KnowledgeFixtures::shared($this->clientB), $this->admin);
    $ofArchived = KnowledgeFixtures::shownImage(KnowledgeFixtures::archived(['client_id' => $this->clientA, 'client_visible' => true]), $this->admin);
    $partner = Canary::partnerFor($this->clientA);

    $this->actingAs($partner);

    expect(KnowledgeArticleImage::query()->pluck('id')->all())->toBe([$shared->getKey()])
        ->and(Gate::forUser($partner)->allows('viewAny', KnowledgeArticleImage::class))->toBeTrue()
        ->and(Gate::forUser($partner)->allows('view', $shared))->toBeTrue();

    foreach ([$pending, $ofUnshared, $ofOtherClient, $ofArchived] as $image) {
        expect(Gate::forUser($partner)->allows('view', $image))->toBeFalse();
    }

    foreach (['create', 'update', 'delete', 'restore', 'forceDelete'] as $ability) {
        expect(Gate::forUser($partner)->allows($ability, $shared))->toBeFalse("partner {$ability}");
    }

    expect(Gate::forUser($this->admin)->allows('view', $pending))->toBeTrue();
});

it('shows a Partner without a client, a user without a role and a guest no image row', function (): void {
    KnowledgeFixtures::shownImage(KnowledgeFixtures::shared($this->clientA), $this->admin);

    expect(KnowledgeArticleImage::query()->count())->toBe(0);

    $this->actingAs(Canary::partnerFor(null));
    expect(KnowledgeArticleImage::query()->count())->toBe(0);

    $this->actingAs(Canary::userWithoutRole($this->clientA));
    expect(KnowledgeArticleImage::query()->count())->toBe(0);
});

it('shows a Partner only the images that the current version of a shared article references', function (): void {
    $article = KnowledgeFixtures::articleWithVersions([
        ['title' => 'Example guide', 'body' => 'Example old body'],
        ['title' => 'Example guide', 'body' => 'Example current body'],
    ], ['client_id' => $this->clientA, 'client_visible' => true]);
    $versions = sharedKnowledgeVisibilitySystem(static fn () => KnowledgeArticleVersion::query()->where('article_id', $article->getKey())->orderBy('version_no')->get()->all());

    $current = KnowledgeFixtures::image($article, $this->admin);
    $removed = KnowledgeFixtures::image($article, $this->admin);
    $unreferenced = KnowledgeFixtures::image($article, $this->admin);
    KnowledgeFixtures::reference($versions[0], $current);
    KnowledgeFixtures::reference($versions[0], $removed);
    KnowledgeFixtures::reference($versions[1], $current);

    $partner = Canary::partnerFor($this->clientA);
    $this->actingAs($partner);

    expect(KnowledgeArticleImage::query()->pluck('id')->all())->toBe([$current->getKey()])
        ->and(Gate::forUser($partner)->allows('view', $current))->toBeTrue()
        ->and(Gate::forUser($partner)->allows('view', $removed))->toBeFalse()
        ->and(Gate::forUser($partner)->allows('view', $unreferenced))->toBeFalse();

    $this->actingAs($this->admin);

    expect(KnowledgeArticleImage::query()->count())->toBe(3);
});
