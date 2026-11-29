<?php

declare(strict_types=1);

use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleImage;
use App\Domain\Knowledge\Policies\KnowledgeArticleImagePolicy;
use App\Domain\Knowledge\Policies\KnowledgeArticlePolicy;
use App\Domain\Shared\Auth\PartnerContext;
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

    expect(Gate::forUser($partner)->allows('viewAny', KnowledgeArticle::class))->toBeTrue()
        ->and(Gate::forUser($partner)->allows('view', $shared))->toBeTrue()
        ->and(Gate::forUser($partner)->allows('view', $unshared))->toBeFalse();
});

it('reads the image of the shared article and answers the image of an unshared article as if it did not exist', function (): void {
    $partner = Canary::partnerFor($this->clientA);
    $shared = KnowledgeFixtures::shared($this->clientA);
    $unshared = KnowledgeFixtures::article(['client_id' => $this->clientA]);
    $sharedImage = KnowledgeFixtures::image($shared, $this->admin);
    $unsharedImage = KnowledgeFixtures::image($unshared, $this->admin);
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
