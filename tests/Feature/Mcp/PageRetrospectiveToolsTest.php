<?php

declare(strict_types=1);

use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Enums\IncidentPageType;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Knowledge\Support\RetrospectiveSections;
use App\Domain\Shared\Auth\PartnerContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ApiFixtures;
use Tests\Support\KnowledgeFixtures;
use Tests\Support\McpHttp;
use Tests\Support\SecretFixtures;

/*
 * add_incident_page and open_retrospective over POST /mcp (Phase 24, MCP-03, MCP-07; D-09, D-10, D-12, D-14, D-15,
 * D-19, PD-24-13, PD-24-15): an Admin's token with knowledge:write adds a typed sub-page with a Markdown body to a
 * visible incident hub and opens the one retrospective of a project, both through the panel's Actions. Helpers carry the
 * prefix `pageRetrospectiveTools`, because Pest loads every test file into one namespace. Every title, body and name is
 * fictional; secret-shaped text comes from SecretFixtures, assembled at runtime.
 */

/**
 * A token of a fresh Admin with knowledge:read and knowledge:write by default.
 *
 * @param  list<ApiAbility>  $abilities
 * @return array{0: User, 1: string}
 */
function pageRetrospectiveToolsToken(array $abilities = [ApiAbility::KnowledgeRead, ApiAbility::KnowledgeWrite]): array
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
function pageRetrospectiveToolsSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

function pageRetrospectiveToolsStored(string $id): KnowledgeArticle
{
    return pageRetrospectiveToolsSystem(static fn (): KnowledgeArticle => KnowledgeArticle::query()->withTrashed()->findOrFail($id));
}

/**
 * The number of sub-pages of any hub, archived ones included.
 */
function pageRetrospectiveToolsPageCount(): int
{
    return pageRetrospectiveToolsSystem(static fn (): int => KnowledgeArticle::query()->withTrashed()->where('kind', ArticleKind::IncidentPage->value)->count());
}

/**
 * The number of retrospectives, archived ones included.
 */
function pageRetrospectiveToolsRetrospectiveCount(): int
{
    return pageRetrospectiveToolsSystem(static fn (): int => KnowledgeArticle::query()->withTrashed()->where('kind', ArticleKind::Retrospective->value)->count());
}

function pageRetrospectiveToolsVersions(string $id): int
{
    return pageRetrospectiveToolsSystem(static fn (): int => KnowledgeArticleVersion::query()->where('article_id', $id)->count());
}

it('adds a runbook sub-page with a Markdown body to a visible incident and reads it back with get_article', function (): void {
    [, $token] = pageRetrospectiveToolsToken();
    $hub = KnowledgeFixtures::incident(['title' => 'Ukázkový incident']);

    $response = McpHttp::call($token, 'add_incident_page', [
        'hub_id' => (string) $hub->getKey(),
        'page_type' => 'runbook',
        'body' => "## Postup\n\nRestartovat ukázkovou službu.",
    ]);

    $structured = McpHttp::structured($response);
    $id = (string) $structured['article_id'];
    $stored = pageRetrospectiveToolsStored($id);
    $reread = McpHttp::call($token, 'get_article', ['article_id' => $id]);

    expect(McpHttp::isError($response))->toBeFalse()
        ->and(array_keys($structured))->toBe(['article_id', 'kind', 'page_type', 'hub_id', 'version', 'redaction_no'])
        ->and($structured['kind'])->toBe('incident_page')
        ->and($structured['page_type'])->toBe('runbook')
        ->and($structured['hub_id'])->toBe($hub->getKey())
        ->and($structured['version'])->toBe(2)
        ->and($stored->kind)->toBe(ArticleKind::IncidentPage)
        ->and($stored->page_type)->toBe(IncidentPageType::Runbook)
        ->and($stored->parent_id)->toBe($hub->getKey())
        ->and($stored->title)->toBe(IncidentPageType::Runbook->getLabel())
        ->and($stored->body_md)->toContain('Restartovat ukázkovou službu.')
        ->and($stored->version_no)->toBe(2)
        ->and(pageRetrospectiveToolsVersions($id))->toBe(2)
        ->and(McpHttp::isError($reread))->toBeFalse()
        ->and(McpHttp::text($reread))->toContain('page_type: runbook')
        ->and(McpHttp::text($reread))->toContain('Restartovat ukázkovou službu.');
});

it('keeps the given title and creates an empty page as version 1 when no body is sent', function (): void {
    [, $token] = pageRetrospectiveToolsToken();
    $hub = KnowledgeFixtures::incident();

    $response = McpHttp::call($token, 'add_incident_page', [
        'hub_id' => (string) $hub->getKey(),
        'page_type' => 'monitoring',
        'title' => 'Ukázkový dohled',
    ]);

    $structured = McpHttp::structured($response);
    $stored = pageRetrospectiveToolsStored((string) $structured['article_id']);

    expect(McpHttp::isError($response))->toBeFalse()
        ->and($structured['version'])->toBe(1)
        ->and($stored->title)->toBe('Ukázkový dohled')
        ->and($stored->body_md)->toBe('')
        ->and($stored->page_type)->toBe(IncidentPageType::Monitoring);
});

it('logs the page with the source mcp and the token id and holds neither its title nor its body', function (): void {
    [$admin, $token] = pageRetrospectiveToolsToken();
    $hub = KnowledgeFixtures::incident();
    $title = 'Ukázkový název '.bin2hex(random_bytes(4));
    $line = 'Ukázková věta '.bin2hex(random_bytes(4));

    $response = McpHttp::call($token, 'add_incident_page', [
        'hub_id' => (string) $hub->getKey(),
        'page_type' => 'report',
        'title' => $title,
        'body' => $line,
    ]);

    $id = (string) McpHttp::structured($response)['article_id'];
    $rows = DB::table('activity_log')->where('subject_id', $id)->get();
    $everything = DB::table('activity_log')->get()->map(static fn (object $row): string => json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))->implode("\n");

    expect($rows)->not->toBeEmpty()
        ->and($rows->pluck('source')->unique()->all())->toBe(['mcp'])
        ->and($rows->pluck('causer_id')->unique()->all())->toBe([$admin->getKey()])
        ->and((array) json_decode((string) $rows->first()->properties, true))->toHaveKey('token_id')
        ->and($everything)->not->toContain($title)
        ->and($everything)->not->toContain($line);
});

it('hides add_incident_page from a knowledge:read-only token and creates nothing on its call', function (): void {
    [, $token] = pageRetrospectiveToolsToken([ApiAbility::KnowledgeRead]);
    $hub = KnowledgeFixtures::incident();

    $call = McpHttp::call($token, 'add_incident_page', ['hub_id' => (string) $hub->getKey(), 'page_type' => 'runbook']);

    expect(McpHttp::toolNames(McpHttp::list($token)))->not->toContain('add_incident_page')
        ->and(McpHttp::isError($call))->toBeTrue()
        ->and(pageRetrospectiveToolsPageCount())->toBe(0);
});

it('answers not found and creates nothing for a sensitive hub, an archived hub, a general article, a sub-page, an unknown id and a malformed id', function (): void {
    [, $token] = pageRetrospectiveToolsToken();
    $sensitive = KnowledgeFixtures::incident(['sensitive' => true]);
    $archived = KnowledgeFixtures::archived(['kind' => ArticleKind::Incident]);
    $general = KnowledgeFixtures::article();
    $subPage = KnowledgeFixtures::incidentPage(KnowledgeFixtures::incident());
    $pagesBefore = pageRetrospectiveToolsPageCount();

    $ids = [
        (string) $sensitive->getKey(),
        (string) $archived->getKey(),
        (string) $general->getKey(),
        (string) $subPage->getKey(),
        (string) Str::uuid(),
        'not-a-uuid',
    ];

    foreach ($ids as $id) {
        $response = McpHttp::call($token, 'add_incident_page', ['hub_id' => $id, 'page_type' => 'runbook', 'body' => 'Ukázkový text.']);
        $content = $response->getContent();

        expect(McpHttp::isError($response))->toBeTrue()
            ->and(McpHttp::errorText($response))->toBe(__('api.errors.not_found'))
            ->and($content)->not->toContain((string) $sensitive->getKey())
            ->and($content)->not->toContain((string) $sensitive->incidentReference())
            ->and($content)->not->toContain((string) $archived->getKey());
    }

    expect(pageRetrospectiveToolsPageCount())->toBe($pagesBefore);
});

it('refuses a page type that does not exist with a Czech field error and creates nothing', function (): void {
    [, $token] = pageRetrospectiveToolsToken();
    $hub = KnowledgeFixtures::incident();

    $response = McpHttp::call($token, 'add_incident_page', ['hub_id' => (string) $hub->getKey(), 'page_type' => 'nonsense']);

    expect(McpHttp::isError($response))->toBeTrue()
        ->and(McpHttp::errorText($response))->toContain('page_type')
        ->and(pageRetrospectiveToolsPageCount())->toBe(0);
});

it('refuses a body with an unambiguous secret naming the rule and the line but never the value, and leaves no page', function (): void {
    [, $token] = pageRetrospectiveToolsToken();
    $hub = KnowledgeFixtures::incident();
    $secret = SecretFixtures::stripeLiveSecret();

    $response = McpHttp::call($token, 'add_incident_page', [
        'hub_id' => (string) $hub->getKey(),
        'page_type' => 'runbook',
        'body' => SecretFixtures::bodyWith($secret, 3),
    ]);

    expect(McpHttp::isError($response))->toBeTrue()
        ->and(McpHttp::errorText($response))->toContain(__('knowledge.guard.rules.stripe_secret'))
        ->and(McpHttp::errorText($response))->toContain('řádek 3')
        ->and(pageRetrospectiveToolsPageCount())->toBe(0);

    foreach (SecretFixtures::needles($secret) as $needle) {
        expect($response->getContent())->not->toContain($needle);
    }
});

it('refuses a body with an ambiguous finding too and leaves no page behind', function (): void {
    [, $token] = pageRetrospectiveToolsToken();
    $hub = KnowledgeFixtures::incident();
    $secret = SecretFixtures::passwordAssignment();

    $response = McpHttp::call($token, 'add_incident_page', [
        'hub_id' => (string) $hub->getKey(),
        'page_type' => 'changes',
        'body' => SecretFixtures::bodyWith($secret, 2),
        'acknowledge' => true,
    ]);

    expect(McpHttp::isError($response))->toBeTrue()
        ->and(McpHttp::errorText($response))->toContain(__('knowledge.guard.rules.password_assignment'))
        ->and(McpHttp::errorText($response))->toContain('řádek 2')
        ->and(pageRetrospectiveToolsPageCount())->toBe(0);

    foreach (SecretFixtures::needles($secret) as $needle) {
        expect($response->getContent())->not->toContain($needle);
    }
});

it('creates one page for the same idempotency key and arguments and returns the same article id', function (): void {
    [, $token] = pageRetrospectiveToolsToken();
    $hub = KnowledgeFixtures::incident();
    $arguments = [
        'hub_id' => (string) $hub->getKey(),
        'page_type' => 'tasks',
        'body' => 'Ukázkový úkol k provedení.',
        'idempotency_key' => 'example-page-key-1',
    ];

    $first = McpHttp::call($token, 'add_incident_page', $arguments);
    $second = McpHttp::call($token, 'add_incident_page', $arguments);

    expect(McpHttp::isError($first))->toBeFalse()
        ->and(McpHttp::isError($second))->toBeFalse()
        ->and(McpHttp::structured($second)['article_id'])->toBe(McpHttp::structured($first)['article_id'])
        ->and(McpHttp::structured($second))->toBe(McpHttp::structured($first))
        ->and(pageRetrospectiveToolsPageCount())->toBe(1);
});

it('creates the page sensitive when asked, after which get_article answers not found', function (): void {
    [, $token] = pageRetrospectiveToolsToken();
    $hub = KnowledgeFixtures::incident();

    $response = McpHttp::call($token, 'add_incident_page', [
        'hub_id' => (string) $hub->getKey(),
        'page_type' => 'overview',
        'body' => 'Ukázkový důvěrný text.',
        'mark_sensitive' => true,
    ]);

    $id = (string) McpHttp::structured($response)['article_id'];
    $read = McpHttp::call($token, 'get_article', ['article_id' => $id]);

    expect(McpHttp::isError($response))->toBeFalse()
        ->and(pageRetrospectiveToolsStored($id)->sensitive)->toBeTrue()
        ->and(McpHttp::isError($read))->toBeTrue()
        ->and(McpHttp::errorText($read))->toBe(__('api.errors.not_found'));
});

it('opens the retrospective of a project by key, created on the first call and without any id on the second', function (): void {
    [, $token] = pageRetrospectiveToolsToken();
    $project = ApiFixtures::project(ApiFixtures::client());

    $first = McpHttp::call($token, 'open_retrospective', ['project' => $project->key]);
    $second = McpHttp::call($token, 'open_retrospective', ['project' => (string) $project->getKey()]);

    $structured = McpHttp::structured($first);
    $id = (string) $structured['article_id'];
    $read = McpHttp::call($token, 'get_article', ['article_id' => $id]);
    $listed = McpHttp::call($token, 'list_recent', ['kind' => ['retrospective'], 'project' => (string) $project->getKey()]);
    $items = McpHttp::structured($listed)['items'] ?? [];

    expect(McpHttp::isError($first))->toBeFalse()
        ->and(array_keys($structured))->toBe(['article_id', 'kind', 'project_id', 'created', 'version', 'redaction_no', 'sections'])
        ->and($structured['kind'])->toBe('retrospective')
        ->and($structured['project_id'])->toBe($project->getKey())
        ->and($structured['created'])->toBeTrue()
        ->and($structured['sections'])->toBe(RetrospectiveSections::KEYS)
        ->and(McpHttp::isError($second))->toBeFalse()
        ->and(array_keys(McpHttp::structured($second)))->toBe(['kind', 'project_id', 'created', 'sections'])
        ->and(McpHttp::structured($second)['created'])->toBeFalse()
        ->and(pageRetrospectiveToolsRetrospectiveCount())->toBe(1)
        ->and(is_array($items) ? array_map(static fn (array $item): string => (string) $item['article_id'], $items) : [])->toBe([$id])
        ->and(McpHttp::isError($read))->toBeFalse();

    foreach (RetrospectiveSections::HEADINGS as $heading) {
        expect(McpHttp::text($read))->toContain('## '.$heading);
    }
});

it('logs the retrospective with the source mcp and the token id and holds no title in the activity rows', function (): void {
    [$admin, $token] = pageRetrospectiveToolsToken();
    $project = ApiFixtures::project(ApiFixtures::client());

    $response = McpHttp::call($token, 'open_retrospective', ['project' => $project->key]);

    $stored = pageRetrospectiveToolsStored((string) McpHttp::structured($response)['article_id']);
    $rows = DB::table('activity_log')->where('subject_id', $stored->getKey())->get();
    $everything = DB::table('activity_log')->get()->map(static fn (object $row): string => json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))->implode("\n");

    expect($rows)->not->toBeEmpty()
        ->and($rows->pluck('source')->unique()->all())->toBe(['mcp'])
        ->and($rows->pluck('causer_id')->unique()->all())->toBe([$admin->getKey()])
        ->and((array) json_decode((string) $rows->first()->properties, true))->toHaveKey('token_id')
        ->and($everything)->not->toContain($stored->title);
});

it('answers a project whose live retrospective is sensitive exactly like one with a visible retrospective, without any article id', function (): void {
    [, $token] = pageRetrospectiveToolsToken();
    $visibleProject = ApiFixtures::project(ApiFixtures::client());
    $hiddenProject = ApiFixtures::project(ApiFixtures::client());
    KnowledgeFixtures::retrospective($visibleProject);
    $hidden = KnowledgeFixtures::retrospective($hiddenProject, ['sensitive' => true]);

    $visibleAnswer = McpHttp::call($token, 'open_retrospective', ['project' => $visibleProject->key]);
    $hiddenAnswer = McpHttp::call($token, 'open_retrospective', ['project' => $hiddenProject->key]);

    $visibleShape = McpHttp::structured($visibleAnswer);
    $hiddenShape = McpHttp::structured($hiddenAnswer);
    unset($visibleShape['project_id'], $hiddenShape['project_id']);

    expect(McpHttp::isError($visibleAnswer))->toBeFalse()
        ->and(McpHttp::isError($hiddenAnswer))->toBeFalse()
        ->and($hiddenShape)->toBe($visibleShape)
        ->and($hiddenShape)->toBe(['kind' => 'retrospective', 'created' => false, 'sections' => RetrospectiveSections::KEYS])
        ->and(McpHttp::structured($hiddenAnswer)['project_id'])->toBe($hiddenProject->getKey())
        ->and($hiddenAnswer->getContent())->not->toContain((string) $hidden->getKey())
        ->and($hiddenAnswer->getContent())->not->toContain($hidden->title)
        ->and(pageRetrospectiveToolsRetrospectiveCount())->toBe(2);
});

it('writes nothing when it opens a project that holds a sensitive live retrospective', function (): void {
    [, $token] = pageRetrospectiveToolsToken();
    $project = ApiFixtures::project(ApiFixtures::client());
    $hidden = KnowledgeFixtures::retrospective($project, ['sensitive' => true]);

    $snapshot = static fn (): array => [
        'articles' => DB::table('knowledge_articles')->orderBy('id')->get()->map(static fn (object $row): string => json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))->all(),
        'versions' => DB::table('knowledge_article_versions')->orderBy('id')->get()->map(static fn (object $row): string => json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))->all(),
        'activity' => DB::table('activity_log')->count(),
    ];

    $before = $snapshot();
    $response = McpHttp::call($token, 'open_retrospective', ['project' => $project->key]);
    $after = $snapshot();

    $stored = pageRetrospectiveToolsStored((string) $hidden->getKey());

    expect(McpHttp::isError($response))->toBeFalse()
        ->and($after)->toBe($before)
        ->and($stored->version_no)->toBe($hidden->version_no)
        ->and(pageRetrospectiveToolsRetrospectiveCount())->toBe(1);
});

it('answers not found for an archived project, the project of an archived client, an unknown key and a malformed reference', function (): void {
    [, $token] = pageRetrospectiveToolsToken();
    $archived = ApiFixtures::project(ApiFixtures::client());
    $orphanClient = ApiFixtures::client();
    $orphaned = ApiFixtures::project($orphanClient);

    pageRetrospectiveToolsSystem(static function () use ($archived, $orphanClient): void {
        $archived->delete();
        $orphanClient->delete();
    });

    foreach ([$archived->key, (string) $archived->getKey(), $orphaned->key, (string) Str::uuid(), 'NOPE', 'not a key'] as $reference) {
        $response = McpHttp::call($token, 'open_retrospective', ['project' => $reference]);

        expect(McpHttp::isError($response))->toBeTrue()
            ->and(McpHttp::errorText($response))->toBe(__('api.errors.not_found'));
    }

    expect(pageRetrospectiveToolsRetrospectiveCount())->toBe(0);
});

it('lists both tools for a knowledge:write token and neither for a knowledge:read token', function (): void {
    [, $writeToken] = pageRetrospectiveToolsToken([ApiAbility::KnowledgeWrite]);
    [, $readToken] = pageRetrospectiveToolsToken([ApiAbility::KnowledgeRead]);
    $project = ApiFixtures::project(ApiFixtures::client());

    $call = McpHttp::call($readToken, 'open_retrospective', ['project' => $project->key]);

    expect(McpHttp::toolNames(McpHttp::list($writeToken)))->toContain('add_incident_page', 'open_retrospective')
        ->and(McpHttp::toolNames(McpHttp::list($readToken)))->not->toContain('add_incident_page')
        ->and(McpHttp::toolNames(McpHttp::list($readToken)))->not->toContain('open_retrospective')
        ->and(McpHttp::isError($call))->toBeTrue()
        ->and(pageRetrospectiveToolsRetrospectiveCount())->toBe(0);
});
