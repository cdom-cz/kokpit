<?php

declare(strict_types=1);

use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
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
    $token = ApiFixtures::token($admin, [ApiAbility::KnowledgeRead->value]);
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
    $token = ApiFixtures::token(ApiFixtures::admin(), [ApiAbility::KnowledgeRead->value]);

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

it('answers a Partner token holding all four MCP abilities 401', function (): void {
    $partner = Canary::partnerFor(ApiFixtures::client()->id);
    $token = ApiFixtures::token($partner, [
        ApiAbility::KnowledgeRead->value,
        ApiAbility::KnowledgeWrite->value,
        ApiAbility::CrmRead->value,
        ApiAbility::CrmWrite->value,
    ]);

    McpHttp::call($token, 'get_article', ['article_id' => getArticleToolArticle()->getKey()])->assertUnauthorized();
});

it('answers an Admin token with no MCP ability 403', function (): void {
    $token = ApiFixtures::token(ApiFixtures::admin(), [ApiAbility::TimeRead->value]);

    McpHttp::list($token)->assertForbidden();
});

it('hides get_article from a token without knowledge:read and refuses the call without a trace of the article', function (): void {
    $article = getArticleToolArticle();
    $token = ApiFixtures::token(ApiFixtures::admin(), [ApiAbility::CrmRead->value]);

    $list = McpHttp::list($token);
    $call = McpHttp::call($token, 'get_article', ['article_id' => $article->getKey()]);

    expect(McpHttp::toolNames($list))->not->toContain('get_article')
        ->and(McpHttp::isError($call))->toBeTrue()
        ->and($call->getContent())->not->toContain('Ukázkový postup nasazení');
});

it('answers a sensitive, an archived, an unknown and a malformed id with the same Czech text and no content', function (): void {
    $canary = Canary::canary('sensitive');
    $sensitive = KnowledgeFixtures::article(['title' => 'Citlivý '.$canary, 'body_md' => $canary, 'sensitive' => true]);
    $archived = KnowledgeFixtures::archived(['title' => 'Archivovaný '.$canary, 'body_md' => $canary]);
    $token = ApiFixtures::token(ApiFixtures::admin(), [ApiAbility::KnowledgeRead->value]);

    $answers = [];

    foreach ([$sensitive->getKey(), $archived->getKey(), (string) Str::uuid(), 'not-a-uuid'] as $id) {
        $response = McpHttp::call($token, 'get_article', ['article_id' => $id]);

        expect(McpHttp::isError($response))->toBeTrue()
            ->and($response->getContent())->not->toContain($canary);

        $answers[] = McpHttp::errorText($response);
    }

    expect(array_unique($answers))->toBe(['Záznam neexistuje.']);
});

it('answers not found for a sub-page of a sensitive hub even when the sub-page itself is not sensitive', function (): void {
    $canary = Canary::canary('hub');
    $hub = KnowledgeFixtures::incident(['title' => 'Incident '.$canary, 'sensitive' => true]);
    $page = KnowledgeFixtures::incidentPage($hub, attributes: ['body_md' => $canary]);
    $token = ApiFixtures::token(ApiFixtures::admin(), [ApiAbility::KnowledgeRead->value]);

    $response = McpHttp::call($token, 'get_article', ['article_id' => $page->getKey()]);

    expect(McpHttp::isError($response))->toBeTrue()
        ->and(McpHttp::errorText($response))->toBe('Záznam neexistuje.')
        ->and($response->getContent())->not->toContain($canary);
});

it('reads a sub-page of a live hub', function (): void {
    $hub = KnowledgeFixtures::incident();
    $page = KnowledgeFixtures::incidentPage($hub, attributes: ['body_md' => 'Shrnutí ukázkového incidentu.']);
    $token = ApiFixtures::token(ApiFixtures::admin(), [ApiAbility::KnowledgeRead->value]);

    $response = McpHttp::call($token, 'get_article', ['article_id' => $page->getKey()]);

    expect(McpHttp::isError($response))->toBeFalse()
        ->and(McpHttp::structured($response)['kind'])->toBe('incident_page')
        ->and(McpHttp::text($response))->toContain('Shrnutí ukázkového incidentu.');
});

it('advertises tools only, with English descriptions', function (): void {
    $token = ApiFixtures::token(ApiFixtures::admin(), [ApiAbility::KnowledgeRead->value]);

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
