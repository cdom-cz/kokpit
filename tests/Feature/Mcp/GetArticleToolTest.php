<?php

declare(strict_types=1);

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Export\ArticleMarkdownExport;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Shared\Auth\PartnerContext;
use Illuminate\Support\Str;
use Tests\Support\ApiFixtures;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;
use Tests\Support\McpHttp;

/*
 * get_article over POST /mcp (Phase 24, MCP-01, MCP-02; D-02, D-03, D-07, PD-24-1, PD-24-5): the tracer of the MCP
 * surface. A real Sanctum token of an Admin reads one article as the canonical export of Phase 23 byte for byte plus
 * its version metadata; a guest, a Partner and a token without the ability reach nothing. Every title and body is
 * fictional Czech text.
 */

/**
 * The article of the happy path: a general article of the third version with an attachment reference, a fenced code
 * block and trailing spaces in its body, all of which the export must carry unchanged.
 */
function getArticleToolArticle(): KnowledgeArticle
{
    $body = "# Postup nasazení\n\nKrátká poznámka s mezerami na konci řádku.  \n\n```php\necho 'ukázka';\n```\n\n"
        .'![schéma](kokpit-attachment:'.Str::uuid()->toString().")\n";

    return KnowledgeFixtures::article([
        'title' => 'Ukázkový postup nasazení',
        'body_md' => $body,
        'version_no' => 3,
    ]);
}

/**
 * The canonical export of the article, composed outside the HTTP path.
 */
function getArticleToolExport(User $admin, KnowledgeArticle $article): string
{
    return app(PartnerContext::class)->runAsSystem(
        static fn (): string => app(ArticleMarkdownExport::class)->handle($admin, $article->getKey()),
    );
}

it('returns the canonical export byte for byte with the version metadata to a knowledge:read token', function (): void {
    $admin = ApiFixtures::admin();
    $article = getArticleToolArticle();
    $token = ApiFixtures::mcpToken($admin);
    $stored = app(PartnerContext::class)->runAsSystem(static fn (): KnowledgeArticle => $article->refresh());

    $response = McpHttp::call($token, 'get_article', ['article_id' => $article->getKey()]);

    $response->assertOk();

    expect(McpHttp::isError($response))->toBeFalse()
        ->and(McpHttp::text($response))->toBe(getArticleToolExport($admin, $article))
        ->and(McpHttp::structured($response))->toBe([
            'article_id' => $article->getKey(),
            'kind' => 'general',
            'version' => 3,
            'redaction_no' => $stored->redaction_no,
        ]);
});

it('lists get_article for a knowledge:read token', function (): void {
    $token = ApiFixtures::mcpToken(ApiFixtures::admin());

    $response = McpHttp::list($token);

    $response->assertOk();

    expect(McpHttp::toolNames($response))->toContain('get_article');
});

it('answers a guest 401 as JSON, with and without an Accept header', function (): void {
    $withAccept = McpHttp::call(null, 'get_article', ['article_id' => (string) Str::uuid()]);
    $withoutAccept = McpHttp::raw('POST', null, '{}', ['Mcp-Method' => 'tools/call']);

    $withAccept->assertUnauthorized();
    $withoutAccept->assertUnauthorized();

    expect((string) $withAccept->headers->get('Content-Type'))->toContain('json')
        ->and((string) $withoutAccept->headers->get('Content-Type'))->toContain('json');
});

it('answers a Partner access token 401', function (): void {
    $token = ApiFixtures::mcpToken(Canary::partnerFor(ApiFixtures::client()->id));

    McpHttp::call($token, 'get_article', ['article_id' => getArticleToolArticle()->getKey()])->assertUnauthorized();
});

it('answers an Admin access token without the scope mcp:use 403', function (): void {
    McpHttp::list(ApiFixtures::mcpToken(ApiFixtures::admin(), []))->assertForbidden();
});

/**
 * The one text of a read of sensitive content named by id (owner decision of 2026-12-03).
 */
function getArticleToolSensitive(): string
{
    return __('mcp.errors.sensitive', ['action' => __('knowledge.export.action')]);
}

it('answers a sensitive article with the sensitive text and an archived, an unknown or a malformed id with not found', function (): void {
    $canary = Canary::canary('sensitive');
    $sensitive = KnowledgeFixtures::article(['title' => 'Citlivý '.$canary, 'body_md' => $canary, 'sensitive' => true]);
    $archived = KnowledgeFixtures::archived(['title' => 'Archivovaný '.$canary, 'body_md' => $canary]);
    $token = ApiFixtures::mcpToken(ApiFixtures::admin());

    $response = McpHttp::call($token, 'get_article', ['article_id' => $sensitive->getKey()]);

    expect(McpHttp::isError($response))->toBeTrue()
        ->and(McpHttp::errorText($response))->toBe(getArticleToolSensitive())
        ->and($response->getContent())->not->toContain($canary)
        ->and($response->getContent())->not->toContain((string) $sensitive->getKey());

    $answers = [];

    foreach ([$archived->getKey(), (string) Str::uuid(), 'not-a-uuid'] as $id) {
        $response = McpHttp::call($token, 'get_article', ['article_id' => $id]);

        expect(McpHttp::isError($response))->toBeTrue()
            ->and($response->getContent())->not->toContain($canary);

        $answers[] = McpHttp::errorText($response);
    }

    expect(array_unique($answers))->toBe(['Záznam neexistuje.']);
});

it('answers the sensitive text for a sub-page of a sensitive hub even when the sub-page itself is not sensitive', function (): void {
    $canary = Canary::canary('hub');
    $hub = KnowledgeFixtures::incident(['title' => 'Incident '.$canary, 'sensitive' => true]);
    $page = KnowledgeFixtures::incidentPage($hub, attributes: ['body_md' => $canary]);
    $token = ApiFixtures::mcpToken(ApiFixtures::admin());

    $response = McpHttp::call($token, 'get_article', ['article_id' => $page->getKey()]);

    expect(McpHttp::isError($response))->toBeTrue()
        ->and(McpHttp::errorText($response))->toBe(getArticleToolSensitive())
        ->and($response->getContent())->not->toContain($canary)
        ->and($response->getContent())->not->toContain((string) $page->getKey())
        ->and($response->getContent())->not->toContain((string) $hub->getKey())
        ->and($response->getContent())->not->toContain((string) $hub->incidentReference());
});

it('reads a sub-page of a live hub', function (): void {
    $hub = KnowledgeFixtures::incident();
    $page = KnowledgeFixtures::incidentPage($hub, attributes: ['body_md' => 'Shrnutí ukázkového incidentu.']);
    $token = ApiFixtures::mcpToken(ApiFixtures::admin());

    $response = McpHttp::call($token, 'get_article', ['article_id' => $page->getKey()]);

    expect(McpHttp::isError($response))->toBeFalse()
        ->and(McpHttp::structured($response)['kind'])->toBe('incident_page')
        ->and(McpHttp::text($response))->toContain('Shrnutí ukázkového incidentu.');
});

it('advertises tools only, with English descriptions', function (): void {
    $token = ApiFixtures::mcpToken(ApiFixtures::admin());

    $discover = McpHttp::raw('POST', $token, (string) json_encode([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'server/discover',
        'params' => ['_meta' => [
            'io.modelcontextprotocol/protocolVersion' => McpHttp::PROTOCOL,
            'io.modelcontextprotocol/clientCapabilities' => (object) [],
        ]],
    ]), [
        'Accept' => 'application/json, text/event-stream',
        'MCP-Protocol-Version' => McpHttp::PROTOCOL,
        'Mcp-Method' => 'server/discover',
    ]);
    $list = McpHttp::list($token);

    $capabilities = array_keys((array) (McpHttp::message($discover)['result']['capabilities'] ?? []));
    $tool = McpHttp::message($list)['result']['tools'][0] ?? [];

    expect($capabilities)->toBe(['tools'])
        ->and($tool['description'] ?? '')->toStartWith('Read one knowledge article')
        ->and($tool['inputSchema']['properties']['article_id']['description'] ?? '')->toStartWith('The UUID');
});

it('answers GET and DELETE on /mcp with a credential check first', function (): void {
    McpHttp::raw('GET', null, '')->assertUnauthorized();
    McpHttp::raw('DELETE', null, '')->assertUnauthorized();
});

it('locks laravel/mcp under the MIT license', function (): void {
    $composer = json_decode((string) file_get_contents(base_path('composer.json')), true, flags: JSON_THROW_ON_ERROR);
    $lock = json_decode((string) file_get_contents(base_path('composer.lock')), true, flags: JSON_THROW_ON_ERROR);
    $locked = array_values(array_filter($lock['packages'], static fn (array $package): bool => $package['name'] === 'laravel/mcp'));

    expect($composer['require']['laravel/mcp'])->toBe('^1.3')
        ->and($locked)->toHaveCount(1)
        ->and($locked[0]['license'])->toBe(['MIT']);
});

/**
 * One hidden article per refusal case of the matrix, each with the text it is answered with and the strings that must
 * never appear in the answer: the title, a body line, the id, and for a sub-page also the id and the incident reference
 * of its hub (PD-24-15, T-24-08). Live sensitive content is answered with the sensitive text; everything archived,
 * unknown or malformed with not found.
 *
 * @return array<string, array{id: string, answer: string, secrets: list<string>}>
 */
function getArticleToolHiddenCases(): array
{
    $canary = Canary::canary('hidden');
    $text = ['title' => 'Citlivý '.$canary, 'body_md' => 'Řádek '.$canary];
    $sensitive = getArticleToolSensitive();
    $missing = __('api.errors.not_found');

    $article = KnowledgeFixtures::article([...$text, 'sensitive' => true]);
    $retrospective = KnowledgeFixtures::retrospective(ApiFixtures::project(ApiFixtures::client()), [...$text, 'sensitive' => true]);
    $archived = KnowledgeFixtures::archived(['title' => 'Archivovaný '.$canary, 'body_md' => 'Řádek '.$canary]);
    $archivedSensitive = KnowledgeFixtures::archived([...$text, 'sensitive' => true]);

    $liveHub = KnowledgeFixtures::incident(['title' => 'Běžný incident '.$canary]);
    $sensitivePage = KnowledgeFixtures::incidentPage($liveHub, attributes: [...$text, 'sensitive' => true]);

    $archivedHub = KnowledgeFixtures::archived(['kind' => ArticleKind::Incident, 'title' => 'Archivovaný incident '.$canary]);
    $pageOfArchivedHub = KnowledgeFixtures::incidentPage($archivedHub, attributes: ['title' => 'Stránka '.$canary, 'body_md' => 'Řádek '.$canary]);

    $archivedSensitiveHub = KnowledgeFixtures::archived(['kind' => ArticleKind::Incident, 'title' => 'Archivovaný incident '.$canary, 'sensitive' => true]);
    $pageOfArchivedSensitiveHub = KnowledgeFixtures::incidentPage($archivedSensitiveHub, attributes: ['title' => 'Stránka '.$canary, 'body_md' => 'Řádek '.$canary]);
    $sensitivePageOfArchivedHub = KnowledgeFixtures::incidentPage($archivedSensitiveHub, attributes: [...$text, 'sensitive' => true]);

    $sensitiveHub = KnowledgeFixtures::incident(['title' => 'Citlivý incident '.$canary, 'body_md' => 'Řádek '.$canary, 'sensitive' => true]);
    $pageOfSensitiveHub = KnowledgeFixtures::incidentPage($sensitiveHub, attributes: ['title' => 'Stránka '.$canary, 'body_md' => 'Řádek '.$canary]);

    $case = static fn (KnowledgeArticle $target, string $answer, ?KnowledgeArticle $hub = null): array => [
        'id' => (string) $target->getKey(),
        'answer' => $answer,
        'secrets' => [
            $canary,
            (string) $target->getKey(),
            ...($hub === null ? [] : [(string) $hub->getKey(), (string) $hub->incidentReference()]),
        ],
    ];

    return [
        'sensitive article' => $case($article, $sensitive),
        'sensitive retrospective' => $case($retrospective, $sensitive),
        'sensitive incident hub' => [...$case($sensitiveHub, $sensitive), 'secrets' => [$canary, (string) $sensitiveHub->getKey(), (string) $sensitiveHub->incidentReference()]],
        'sensitive sub-page of a live hub' => $case($sensitivePage, $sensitive, $liveHub),
        'non-sensitive sub-page of a sensitive hub' => $case($pageOfSensitiveHub, $sensitive, $sensitiveHub),
        'archived article' => $case($archived, $missing),
        'archived sensitive article' => $case($archivedSensitive, $missing),
        'sub-page of an archived hub' => $case($pageOfArchivedHub, $missing, $archivedHub),
        'sub-page of an archived sensitive hub' => $case($pageOfArchivedSensitiveHub, $missing, $archivedSensitiveHub),
        'sensitive sub-page of an archived hub' => $case($sensitivePageOfArchivedHub, $missing, $archivedSensitiveHub),
        'unknown id' => ['id' => (string) Str::uuid(), 'answer' => $missing, 'secrets' => [$canary]],
        'malformed id' => ['id' => 'not-a-uuid', 'answer' => $missing, 'secrets' => [$canary]],
    ];
}

it('answers every hidden case with its one fixed text and no trace of the article or its hub', function (): void {
    $token = ApiFixtures::mcpToken(ApiFixtures::admin());

    foreach (getArticleToolHiddenCases() as $case => $hidden) {
        $response = McpHttp::call($token, 'get_article', ['article_id' => $hidden['id']]);

        // The case name is the key of the failing assertion's data when a case breaks.
        expect([$case => McpHttp::isError($response)])->toBe([$case => true])
            ->and([$case => McpHttp::errorText($response)])->toBe([$case => $hidden['answer']]);

        foreach ($hidden['secrets'] as $secret) {
            expect($secret)->not->toBe('')
                ->and(str_contains((string) $response->getContent(), $secret))->toBeFalse();
        }
    }
});

it('serves an incident hub with the kind incident', function (): void {
    $admin = ApiFixtures::admin();
    $hub = KnowledgeFixtures::incident(['title' => 'Ukázkový incident']);
    $token = ApiFixtures::mcpToken($admin);

    $response = McpHttp::call($token, 'get_article', ['article_id' => $hub->getKey()]);

    expect(McpHttp::isError($response))->toBeFalse()
        ->and(McpHttp::structured($response)['kind'])->toBe('incident')
        ->and(McpHttp::text($response))->toBe(getArticleToolExport($admin, $hub));
});

it('serves an incident sub-page under a live hub with the kind incident_page', function (): void {
    $admin = ApiFixtures::admin();
    $page = KnowledgeFixtures::incidentPage(KnowledgeFixtures::incident(), attributes: ['body_md' => 'Průběh ukázkového incidentu.']);
    $token = ApiFixtures::mcpToken($admin);

    $response = McpHttp::call($token, 'get_article', ['article_id' => $page->getKey()]);

    expect(McpHttp::isError($response))->toBeFalse()
        ->and(McpHttp::structured($response)['kind'])->toBe('incident_page')
        ->and(McpHttp::text($response))->toBe(getArticleToolExport($admin, $page));
});

it('serves a retrospective with the kind retrospective', function (): void {
    $admin = ApiFixtures::admin();
    $retrospective = KnowledgeFixtures::retrospective(ApiFixtures::project(ApiFixtures::client()), ['body_md' => 'Co se povedlo v ukázkovém projektu.']);
    $token = ApiFixtures::mcpToken($admin);

    $response = McpHttp::call($token, 'get_article', ['article_id' => $retrospective->getKey()]);

    expect(McpHttp::isError($response))->toBeFalse()
        ->and(McpHttp::structured($response)['kind'])->toBe('retrospective')
        ->and(McpHttp::text($response))->toBe(getArticleToolExport($admin, $retrospective));
});

it('accepts an upper-case article id of a visible article', function (): void {
    $article = getArticleToolArticle();
    $token = ApiFixtures::mcpToken(ApiFixtures::admin());

    $response = McpHttp::call($token, 'get_article', ['article_id' => strtoupper((string) $article->getKey())]);

    expect(McpHttp::isError($response))->toBeFalse()
        ->and(McpHttp::structured($response)['article_id'])->toBe($article->getKey());
});

it('answers an export above the byte ceiling with the Czech error and no line of the text', function (): void {
    $canary = Canary::canary('ceiling');
    $article = KnowledgeFixtures::article(['title' => 'Dlouhý článek', 'body_md' => "První řádek {$canary}\n".str_repeat("Další řádek dlouhého textu.\n", 20)]);
    $token = ApiFixtures::mcpToken(ApiFixtures::admin());

    config(['kokpit.mcp.max_article_bytes' => 64]);

    $response = McpHttp::call($token, 'get_article', ['article_id' => $article->getKey()]);

    expect(McpHttp::isError($response))->toBeTrue()
        ->and(McpHttp::errorText($response))->toBe(__('mcp.errors.article_too_large'))
        ->and(McpHttp::errorText($response))->toBe('Článek je pro přenos přes MCP příliš velký. Otevřete ho v panelu.')
        ->and($response->getContent())->not->toContain($canary)
        ->and($response->getContent())->not->toContain('Další řádek');
});

it('returns the same article whole with the default ceiling', function (): void {
    $admin = ApiFixtures::admin();
    $article = KnowledgeFixtures::article(['title' => 'Dlouhý článek', 'body_md' => str_repeat("Další řádek dlouhého textu.\n", 20)]);
    $token = ApiFixtures::mcpToken($admin);

    $response = McpHttp::call($token, 'get_article', ['article_id' => $article->getKey()]);

    expect(config('kokpit.mcp.max_article_bytes'))->toBe(512000)
        ->and(McpHttp::isError($response))->toBeFalse()
        ->and(McpHttp::text($response))->toBe(getArticleToolExport($admin, $article));
});

it('refuses an export one byte over the ceiling and serves one exactly at it', function (): void {
    $admin = ApiFixtures::admin();
    $article = KnowledgeFixtures::article(['title' => 'Hraniční článek', 'body_md' => "Text na hraně limitu.\n"]);
    $token = ApiFixtures::mcpToken($admin);
    $size = strlen(getArticleToolExport($admin, $article));

    config(['kokpit.mcp.max_article_bytes' => $size]);
    $atLimit = McpHttp::call($token, 'get_article', ['article_id' => $article->getKey()]);

    config(['kokpit.mcp.max_article_bytes' => $size - 1]);
    $overLimit = McpHttp::call($token, 'get_article', ['article_id' => $article->getKey()]);

    expect(McpHttp::isError($atLimit))->toBeFalse()
        ->and(McpHttp::isError($overLimit))->toBeTrue()
        ->and(McpHttp::errorText($overLimit))->toBe(__('mcp.errors.article_too_large'));
});
