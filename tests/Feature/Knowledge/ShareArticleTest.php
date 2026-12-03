<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Client;
use App\Domain\Knowledge\Actions\ArticleInput;
use App\Domain\Knowledge\Actions\SaveArticle;
use App\Domain\Knowledge\Actions\ShareArticle;
use App\Domain\Knowledge\Actions\StopSharingArticle;
use App\Domain\Knowledge\Enums\IncidentPageType;
use App\Domain\Knowledge\Exceptions\SharingNotAllowed;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Projects\Actions\CreateProject;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Activity;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;

/*
 * The two locked-row Actions of the share switch (SHARE-01, SEC-04, D-01, D-02): eligibility per kind and state, the
 * recheck on the locked row, no version and one metadata-only activity row, idempotence and the refusal of every
 * account but the Admin. Every name is fictional. Helpers carry the prefix `shareArticle`, because Pest loads every
 * test file into one namespace.
 */

/**
 * Runs the callback without the Partner scope, to read or change what the tests assert on.
 *
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
function shareArticleSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

/**
 * A client with a fictional name.
 */
function shareArticleClient(): Client
{
    return shareArticleSystem(static fn (): Client => Client::factory()->create(['name' => 'Example Client s.r.o.']));
}

/**
 * The stored article row, archived ones included.
 */
function shareArticleRow(string $id): KnowledgeArticle
{
    return shareArticleSystem(static fn (): KnowledgeArticle => KnowledgeArticle::query()->withTrashed()->findOrFail($id));
}

/**
 * The number of version rows of an article.
 */
function shareArticleVersionCount(string $id): int
{
    return shareArticleSystem(static fn (): int => KnowledgeArticleVersion::query()->where('article_id', $id)->count());
}

/**
 * Every activity row of the article, oldest first.
 *
 * @return list<Activity>
 */
function shareArticleActivity(string $id): array
{
    return shareArticleSystem(static fn (): array => Activity::query()
        ->where('subject_id', $id)
        ->orderBy('created_at')
        ->orderBy('id')
        ->get()
        ->all());
}

/**
 * The number of activity rows of the article.
 */
function shareArticleActivityCount(string $id): int
{
    return count(shareArticleActivity($id));
}

/**
 * The stored activity rows as one JSON text, to search for content that must never be logged.
 *
 * @param  list<Activity>  $rows
 */
function shareArticleJson(array $rows): string
{
    return (string) json_encode(array_map(static fn (Activity $row): array => $row->getAttributes(), $rows));
}

/**
 * A project of a new client, written through the domain Action.
 */
function shareArticleProject(): Project
{
    return shareArticleSystem(static fn (): Project => app(CreateProject::class)->handle(Client::factory()->create(), [
        'name' => 'Example web',
        'key' => 'WEB',
        'billing_type' => 'hourly',
    ]));
}

beforeEach(function (): void {
    $this->admin = Canary::admin();
    $this->actingAs($this->admin);
    $this->share = app(ShareArticle::class);
    $this->stop = app(StopSharingArticle::class);
    $this->client = shareArticleClient();
});

it('shares a qualifying article without a version, without touching its content and with one metadata activity row', function (): void {
    $article = KnowledgeFixtures::article([
        'title' => 'Share probe title zq7',
        'body_md' => 'Share probe body zq7',
        'version_no' => 2,
        'edited_at' => now()->subDays(3)->startOfSecond(),
        'client_id' => $this->client->getKey(),
    ]);
    $before = shareArticleRow($article->getKey());
    $knownRows = shareArticleActivityCount($article->getKey());

    $result = $this->share->handle($this->admin, $article);
    $after = shareArticleRow($article->getKey());
    $rows = array_slice(shareArticleActivity($article->getKey()), $knownRows);

    expect($result->client_visible)->toBeTrue()
        ->and($after->client_visible)->toBeTrue()
        ->and($after->version_no)->toBe(2)
        ->and($after->edited_at->format('Y-m-d H:i:s.u'))->toBe($before->edited_at->format('Y-m-d H:i:s.u'))
        ->and($after->title)->toBe('Share probe title zq7')
        ->and($after->body_md)->toBe('Share probe body zq7')
        ->and(shareArticleVersionCount($article->getKey()))->toBe(2)
        ->and($rows)->toHaveCount(1)
        ->and($rows[0]->causer_id)->toBe($this->admin->getKey())
        ->and(shareArticleJson($rows))->toContain('client_visible')
        ->and(shareArticleJson($rows))->not->toContain('Share probe title zq7')
        ->and(shareArticleJson($rows))->not->toContain('Share probe body zq7');
});

it('writes nothing when an article is shared that is already shared', function (): void {
    $article = KnowledgeFixtures::shared($this->client->getKey());
    $known = shareArticleActivityCount($article->getKey());

    $this->share->handle($this->admin, $article);

    expect(shareArticleRow($article->getKey())->client_visible)->toBeTrue()
        ->and(shareArticleActivityCount($article->getKey()))->toBe($known);
});

it('stops sharing with one activity row and leaves the content and the versions alone', function (): void {
    $article = KnowledgeFixtures::shared($this->client->getKey(), [
        'title' => 'Stop probe title zq7',
        'body_md' => 'Stop probe body zq7',
        'version_no' => 2,
    ]);
    $before = shareArticleRow($article->getKey());
    $knownRows = shareArticleActivityCount($article->getKey());

    $result = $this->stop->handle($this->admin, $article);
    $after = shareArticleRow($article->getKey());
    $rows = array_slice(shareArticleActivity($article->getKey()), $knownRows);

    expect($result->client_visible)->toBeFalse()
        ->and($after->client_visible)->toBeFalse()
        ->and($after->version_no)->toBe(2)
        ->and($after->edited_at->format('Y-m-d H:i:s.u'))->toBe($before->edited_at->format('Y-m-d H:i:s.u'))
        ->and($after->title)->toBe('Stop probe title zq7')
        ->and(shareArticleVersionCount($article->getKey()))->toBe(2)
        ->and($rows)->toHaveCount(1)
        ->and(shareArticleJson($rows))->not->toContain('Stop probe title zq7')
        ->and(shareArticleJson($rows))->not->toContain('Stop probe body zq7');
});

it('writes nothing when sharing is stopped for an article that is not shared', function (): void {
    $article = KnowledgeFixtures::article(['client_id' => $this->client->getKey()]);
    $known = shareArticleActivityCount($article->getKey());

    $this->stop->handle($this->admin, $article);

    expect(shareArticleRow($article->getKey())->client_visible)->toBeFalse()
        ->and(shareArticleActivityCount($article->getKey()))->toBe($known);
});

it('refuses an article without a client, a sensitive one, an incident hub, a sub-page and a retrospective', function (): void {
    $hub = KnowledgeFixtures::incident(['client_id' => $this->client->getKey()]);
    $retrospective = KnowledgeFixtures::retrospective(shareArticleProject());

    $cases = [
        'no client' => KnowledgeFixtures::article(),
        'sensitive' => KnowledgeFixtures::article(['client_id' => $this->client->getKey(), 'sensitive' => true]),
        'incident hub' => $hub,
        'incident page' => KnowledgeFixtures::incidentPage($hub, IncidentPageType::Overview),
        'retrospective' => $retrospective,
    ];

    foreach ($cases as $article) {
        $known = shareArticleActivityCount($article->getKey());

        expect(fn () => $this->share->handle($this->admin, $article))->toThrow(SharingNotAllowed::class);
        expect(shareArticleRow($article->getKey())->client_visible)->toBeFalse()
            ->and(shareArticleActivityCount($article->getKey()))->toBe($known);
    }
});

it('does not find an archived article, for sharing and for stopping', function (): void {
    $archived = KnowledgeFixtures::archived(['client_id' => $this->client->getKey()]);
    $sharedThenArchived = KnowledgeFixtures::archived(['client_id' => $this->client->getKey(), 'client_visible' => true]);

    expect(fn () => $this->share->handle($this->admin, $archived))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $this->stop->handle($this->admin, $sharedThenArchived))->toThrow(ModelNotFoundException::class)
        ->and(shareArticleRow($archived->getKey())->client_visible)->toBeFalse()
        ->and(shareArticleRow($sharedThenArchived->getKey())->client_visible)->toBeTrue();
});

it('refuses to share an article that was marked sensitive after it was loaded (SEC-04 race)', function (): void {
    $article = KnowledgeFixtures::article([
        'title' => 'Example race article',
        'body_md' => 'Example race body',
        'client_id' => $this->client->getKey(),
    ]);

    // The screen holds this instance: unshared and not sensitive.
    $stale = shareArticleRow($article->getKey());
    expect(ShareArticle::canBeShared($stale))->toBeTrue();

    // Meanwhile a save marks the stored article sensitive.
    app(SaveArticle::class)->update(
        $this->admin,
        $article,
        ArticleInput::from('Example race article', 'Example race body', true),
        1,
        (int) $stale->redaction_no,
    );

    expect(fn () => $this->share->handle($this->admin, $stale))->toThrow(SharingNotAllowed::class);

    $stored = shareArticleRow($article->getKey());

    expect($stored->client_visible)->toBeFalse()
        ->and($stored->sensitive)->toBeTrue();
});

it('refuses a Partner of the client, a Partner without a client and a user without a role in both Actions', function (): void {
    $article = KnowledgeFixtures::shared($this->client->getKey());
    $unshared = KnowledgeFixtures::article(['client_id' => $this->client->getKey()]);
    $knownShared = shareArticleActivityCount($article->getKey());
    $knownUnshared = shareArticleActivityCount($unshared->getKey());

    $actors = [
        Canary::partnerFor($this->client->getKey()),
        Canary::partnerFor(null),
        Canary::userWithoutRole(null),
    ];

    foreach ($actors as $actor) {
        expect(fn () => $this->share->handle($actor, $unshared))->toThrow(AuthorizationException::class)
            ->and(fn () => $this->stop->handle($actor, $article))->toThrow(AuthorizationException::class);
    }

    expect(shareArticleRow($article->getKey())->client_visible)->toBeTrue()
        ->and(shareArticleRow($unshared->getKey())->client_visible)->toBeFalse()
        ->and(shareArticleActivityCount($article->getKey()))->toBe($knownShared)
        ->and(shareArticleActivityCount($unshared->getKey()))->toBe($knownUnshared);
});

it('applies the one eligibility rule to the stored shape of an article', function (): void {
    $eligible = KnowledgeFixtures::article(['client_id' => $this->client->getKey()]);
    $noClient = KnowledgeFixtures::article();
    $sensitive = KnowledgeFixtures::article(['client_id' => $this->client->getKey(), 'sensitive' => true]);
    $archived = KnowledgeFixtures::archived(['client_id' => $this->client->getKey()]);
    $hub = KnowledgeFixtures::incident(['client_id' => $this->client->getKey()]);

    expect(ShareArticle::canBeShared(shareArticleRow($eligible->getKey())))->toBeTrue()
        ->and(ShareArticle::canBeShared(shareArticleRow($noClient->getKey())))->toBeFalse()
        ->and(ShareArticle::canBeShared(shareArticleRow($sensitive->getKey())))->toBeFalse()
        ->and(ShareArticle::canBeShared(shareArticleRow($archived->getKey())))->toBeFalse()
        ->and(ShareArticle::canBeShared(shareArticleRow($hub->getKey())))->toBeFalse();
});
