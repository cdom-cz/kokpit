<?php

declare(strict_types=1);

use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Tag;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ApiFixtures;
use Tests\Support\KnowledgeFixtures;
use Tests\Support\McpHttp;
use Tests\Support\SecretFixtures;

/*
 * create_article over POST /mcp (Phase 24, MCP-03, MCP-04, MCP-07; D-09, D-10, D-11, D-15, D-19, D-26, PD-24-8,
 * PD-24-9): an Admin's token with knowledge:write creates a general article through SaveArticle with links and tags,
 * the activity row says mcp and holds metadata only, and a body with a possible secret is refused without its value.
 * Every title, body and name is fictional; secret-shaped text comes from SecretFixtures, assembled at runtime.
 */

/**
 * A token of a fresh Admin with the given abilities (knowledge:write by default).
 *
 * @param  list<ApiAbility>  $abilities
 * @return array{0: User, 1: string}
 */
function createArticleToolToken(array $abilities = [ApiAbility::KnowledgeWrite]): array
{
    $admin = ApiFixtures::admin();

    return [$admin, ApiFixtures::token($admin, array_map(static fn (ApiAbility $ability): string => $ability->value, $abilities))];
}

/**
 * Runs the callback as the system, so the partner scope never hides a row the test wants to inspect.
 *
 * @template TReturn
 *
 * @param  Closure(): TReturn  $callback
 * @return TReturn
 */
function createArticleToolSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

function createArticleToolStored(string $id): KnowledgeArticle
{
    return createArticleToolSystem(static fn (): KnowledgeArticle => KnowledgeArticle::query()->withTrashed()->findOrFail($id));
}

function createArticleToolCount(): int
{
    return createArticleToolSystem(static fn (): int => KnowledgeArticle::query()->withTrashed()->count());
}

it('creates a general article with links and tags through SaveArticle and returns its version numbers', function (): void {
    [, $token] = createArticleToolToken([ApiAbility::KnowledgeWrite, ApiAbility::KnowledgeRead]);
    $folder = KnowledgeFixtures::folder('Example folder');
    $client = ApiFixtures::client();
    $project = ApiFixtures::project($client);

    $response = McpHttp::call($token, 'create_article', [
        'title' => 'Ukázkový postup obnovy',
        'body' => "# Obnova\n\nKrátký ukázkový postup.\n",
        'folder_id' => $folder->getKey(),
        'client_id' => $client->getKey(),
        'project_id' => $project->getKey(),
        'tags' => ['ukázka', 'postup'],
    ]);

    $response->assertOk();

    $structured = McpHttp::structured($response);
    $stored = createArticleToolStored((string) $structured['article_id']);
    $tags = createArticleToolSystem(static fn (): array => $stored->tagsWithType('knowledge')
        ->map(static fn (Tag $tag): string => (string) $tag->name)->sort()->values()->all());

    expect(McpHttp::isError($response))->toBeFalse()
        ->and(array_keys($structured))->toBe(['article_id', 'kind', 'version', 'redaction_no', 'sensitive'])
        ->and($structured['kind'])->toBe('general')
        ->and($structured['version'])->toBe(1)
        ->and($structured['redaction_no'])->toBe($stored->redaction_no)
        ->and($structured['sensitive'])->toBeFalse()
        ->and($stored->title)->toBe('Ukázkový postup obnovy')
        ->and($stored->version_no)->toBe(1)
        ->and($stored->folder_id)->toBe($folder->getKey())
        ->and($stored->client_id)->toBe($client->getKey())
        ->and($stored->project_id)->toBe($project->getKey())
        ->and($stored->client_visible)->toBeFalse()
        ->and($tags)->toBe(['postup', 'ukázka'])
        ->and(createArticleToolSystem(static fn (): int => KnowledgeArticleVersion::query()->where('article_id', $stored->getKey())->count()))->toBe(1);
});

it('lets a knowledge:read token read the created article afterwards', function (): void {
    [, $token] = createArticleToolToken([ApiAbility::KnowledgeWrite, ApiAbility::KnowledgeRead]);

    $created = McpHttp::call($token, 'create_article', ['title' => 'Ukázkový zápis', 'body' => 'Řádek jedna.']);
    $id = (string) McpHttp::structured($created)['article_id'];

    $read = McpHttp::call($token, 'get_article', ['article_id' => $id]);

    expect(McpHttp::isError($read))->toBeFalse()
        ->and(McpHttp::text($read))->toContain('Ukázkový zápis')
        ->and(McpHttp::structured($read)['article_id'])->toBe($id);
});

it('logs the create with the source mcp and the Admin as causer, holding neither the title nor the body', function (): void {
    [$admin, $token] = createArticleToolToken();
    $title = 'Ukázkový název '.bin2hex(random_bytes(4));
    $line = 'Ukázková věta '.bin2hex(random_bytes(4));

    $response = McpHttp::call($token, 'create_article', ['title' => $title, 'body' => "Úvod.\n\n".$line."\n"]);
    $id = (string) McpHttp::structured($response)['article_id'];

    $rows = DB::table('activity_log')->where('subject_id', $id)->where('event', 'created')->get();
    $everything = DB::table('activity_log')->get()->map(static fn (object $row): string => json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))->implode("\n");

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->source)->toBe('mcp')
        ->and($rows[0]->causer_id)->toBe($admin->getKey())
        ->and($everything)->not->toContain($title)
        ->and($everything)->not->toContain($line);
});

it('refuses a body with an unambiguous secret naming the rule and the line but never the value', function (): void {
    [, $token] = createArticleToolToken();
    $secret = SecretFixtures::stripeLiveSecret();

    $response = McpHttp::call($token, 'create_article', [
        'title' => 'Ukázkový článek s tajemstvím',
        'body' => SecretFixtures::bodyWith($secret, 3),
    ]);

    $text = McpHttp::errorText($response);

    expect(McpHttp::isError($response))->toBeTrue()
        ->and($text)->toContain(__('knowledge.guard.rules.stripe_secret'))
        ->and($text)->toContain('řádek 3')
        ->and(createArticleToolCount())->toBe(0);

    foreach (SecretFixtures::needles($secret) as $needle) {
        expect($response->getContent())->not->toContain($needle);
    }
});

it('refuses a body with an ambiguous finding too, stores nothing and marks nothing sensitive', function (): void {
    [, $token] = createArticleToolToken();
    $secret = SecretFixtures::passwordAssignment();

    $response = McpHttp::call($token, 'create_article', [
        'title' => 'Ukázkový článek s možným heslem',
        'body' => SecretFixtures::bodyWith($secret, 2),
    ]);

    $text = McpHttp::errorText($response);

    expect(McpHttp::isError($response))->toBeTrue()
        ->and($text)->toContain(__('knowledge.guard.rules.password_assignment'))
        ->and($text)->toContain('řádek 2')
        ->and(createArticleToolCount())->toBe(0)
        ->and(createArticleToolSystem(static fn (): int => KnowledgeArticle::query()->where('sensitive', true)->count()))->toBe(0);

    foreach (SecretFixtures::needles($secret) as $needle) {
        expect($response->getContent())->not->toContain($needle);
    }
});

it('offers no argument that acknowledges a finding: an extra acknowledge argument changes nothing', function (): void {
    [, $token] = createArticleToolToken();

    $response = McpHttp::call($token, 'create_article', [
        'title' => 'Ukázkový článek s možným heslem',
        'body' => SecretFixtures::bodyWith(SecretFixtures::passwordAssignment(), 2),
        'acknowledge' => true,
        'acknowledge_secrets' => true,
    ]);

    expect(McpHttp::isError($response))->toBeTrue()
        ->and(createArticleToolCount())->toBe(0);
});

it('stores a sensitive article when mark_sensitive is true and then hides it from every MCP read', function (): void {
    [, $token] = createArticleToolToken([ApiAbility::KnowledgeWrite, ApiAbility::KnowledgeRead]);

    $response = McpHttp::call($token, 'create_article', [
        'title' => 'Ukázkový citlivý článek',
        'body' => 'Obyčejný text.',
        'mark_sensitive' => true,
    ]);

    $structured = McpHttp::structured($response);
    $id = (string) $structured['article_id'];
    $read = McpHttp::call($token, 'get_article', ['article_id' => $id]);

    expect($structured['sensitive'])->toBeTrue()
        ->and(createArticleToolStored($id)->sensitive)->toBeTrue()
        ->and(McpHttp::isError($read))->toBeTrue()
        ->and(McpHttp::errorText($read))->toBe(__('api.errors.not_found'));
});

it('never sets the share flag and never returns it, whatever the arguments say', function (): void {
    [, $token] = createArticleToolToken();
    $client = ApiFixtures::client();

    $response = McpHttp::call($token, 'create_article', [
        'title' => 'Ukázkový článek ke klientovi',
        'client_id' => $client->getKey(),
        'client_visible' => true,
    ]);

    $structured = McpHttp::structured($response);

    expect($structured)->not->toHaveKey('client_visible')
        ->and(createArticleToolStored((string) $structured['article_id'])->client_visible)->toBeFalse();
});

it('refuses a project without a client, an unknown folder and a missing title in Czech and stores nothing', function (): void {
    [, $token] = createArticleToolToken();
    $project = ApiFixtures::project(ApiFixtures::client());

    $withoutClient = McpHttp::call($token, 'create_article', ['title' => 'Ukázka', 'project_id' => $project->getKey()]);
    $unknownFolder = McpHttp::call($token, 'create_article', ['title' => 'Ukázka', 'folder_id' => (string) Str::uuid()]);
    $withoutTitle = McpHttp::call($token, 'create_article', ['body' => 'Text bez názvu.']);

    expect(McpHttp::isError($withoutClient))->toBeTrue()
        ->and(McpHttp::errorText($withoutClient))->toContain(__('knowledge.links.project_needs_client'))
        ->and(McpHttp::isError($unknownFolder))->toBeTrue()
        ->and(McpHttp::errorText($unknownFolder))->toContain(__('knowledge.links.errors.folder_missing'))
        ->and(McpHttp::isError($withoutTitle))->toBeTrue()
        ->and(McpHttp::errorText($withoutTitle))->toContain('title')
        ->and(createArticleToolCount())->toBe(0);
});

it('hides create_article from a knowledge:read-only token and refuses its call', function (): void {
    [, $token] = createArticleToolToken([ApiAbility::KnowledgeRead]);

    $list = McpHttp::list($token);
    $call = McpHttp::call($token, 'create_article', ['title' => 'Ukázkový článek']);

    expect(McpHttp::toolNames($list))->not->toContain('create_article')
        ->and(McpHttp::isError($call))->toBeTrue()
        ->and(createArticleToolCount())->toBe(0);
});

it('lists create_article for a knowledge:write token', function (): void {
    [, $token] = createArticleToolToken();

    expect(McpHttp::toolNames(McpHttp::list($token)))->toContain('create_article');
});
