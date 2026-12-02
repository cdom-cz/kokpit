<?php

declare(strict_types=1);

use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Enums\IncidentPageType;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Shared\Auth\PartnerContext;
use Illuminate\Support\Facades\DB;
use Tests\Support\ApiFixtures;
use Tests\Support\KnowledgeFixtures;
use Tests\Support\McpHttp;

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

describe('add_incident_page', function (): void {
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
});
