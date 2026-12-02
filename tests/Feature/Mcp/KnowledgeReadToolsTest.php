<?php

declare(strict_types=1);

use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Enums\IncidentPageType;
use Illuminate\Testing\TestResponse;
use Tests\Support\ApiFixtures;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;
use Tests\Support\McpHttp;

/*
 * search_knowledge, list_recent and list_folders_and_tags over POST /mcp (Phase 24, MCP-02; D-06, D-13, D-14, D-16,
 * D-18, D-27, PD-24-15). The tools only add predicates to the visibility base of the MCP server, so a sensitive
 * article, an archived one and a sub-page of a sensitive or archived hub never show up in an item, a total, a page
 * count, a snippet or a folder or tag count. Every title and body is fictional Czech text; the hidden articles hold
 * the same search word as the visible one and a canary of their own, which must not appear anywhere in a response.
 * Helpers carry the prefix `knowledgeReadTools`, because Pest loads every test file into one namespace.
 */

/**
 * The search word of the tests, with diacritics, and the same word typed without them.
 */
const KNOWLEDGE_READ_TOOLS_WORD = 'Žluťoučký';

const KNOWLEDGE_READ_TOOLS_WORD_PLAIN = 'zlutoucky';

/**
 * A token of an Admin with the given abilities (knowledge:read by default).
 *
 * @param  list<string>|null  $abilities
 */
function knowledgeReadToolsToken(?array $abilities = null, ?User $admin = null): string
{
    return ApiFixtures::token($admin ?? ApiFixtures::admin(), $abilities ?? [ApiAbility::KnowledgeRead->value]);
}

/**
 * The structured items of a tool answer, as a list of article ids in the order of the answer.
 *
 * @return list<string>
 */
function knowledgeReadToolsIds(TestResponse $response): array
{
    $items = McpHttp::structured($response)['items'] ?? [];

    return array_values(array_map(static fn (array $item): string => (string) $item['article_id'], is_array($items) ? $items : []));
}

/**
 * Seeds the hidden knowledge: a sensitive article, an archived article, a non-sensitive sub-page of a sensitive hub
 * and a non-sensitive sub-page of an archived hub, every one holding the search word and a canary of its own.
 *
 * @return array{canary: string, hub_id: string, hub_reference: string}
 */
function knowledgeReadToolsSeedHidden(): array
{
    $canary = Canary::canary('hidden');
    $text = KNOWLEDGE_READ_TOOLS_WORD.' '.$canary;

    KnowledgeFixtures::article(['title' => 'Citlivý '.$text, 'body_md' => $text, 'sensitive' => true]);
    KnowledgeFixtures::archived(['title' => 'Archivovaný '.$text, 'body_md' => $text]);

    $sensitiveHub = KnowledgeFixtures::incident(['title' => 'Citlivý incident '.$text, 'body_md' => $text, 'sensitive' => true]);
    KnowledgeFixtures::incidentPage($sensitiveHub, IncidentPageType::Overview, ['title' => 'Stránka citlivého incidentu '.$text, 'body_md' => $text]);

    $archivedHub = KnowledgeFixtures::archived(['kind' => ArticleKind::Incident, 'title' => 'Archivovaný incident '.$text, 'body_md' => $text]);
    KnowledgeFixtures::incidentPage($archivedHub, IncidentPageType::Overview, ['title' => 'Stránka archivovaného incidentu '.$text, 'body_md' => $text]);

    return [
        'canary' => $canary,
        'hub_id' => (string) $sensitiveHub->getKey(),
        'hub_reference' => (string) $sensitiveHub->incidentReference(),
    ];
}

it('finds the visible article by a Czech word typed without diacritics and never the hidden ones', function (): void {
    $visible = KnowledgeFixtures::article([
        'title' => 'Postup '.KNOWLEDGE_READ_TOOLS_WORD,
        'body_md' => 'Když je server '.KNOWLEDGE_READ_TOOLS_WORD.", zkontroluj logy a zvaž restart.\n",
    ]);
    $hidden = knowledgeReadToolsSeedHidden();

    $response = McpHttp::call(knowledgeReadToolsToken(), 'search_knowledge', ['query' => KNOWLEDGE_READ_TOOLS_WORD_PLAIN]);

    $response->assertOk();

    $structured = McpHttp::structured($response);
    $item = $structured['items'][0] ?? [];

    expect(McpHttp::isError($response))->toBeFalse()
        ->and(knowledgeReadToolsIds($response))->toBe([$visible->getKey()])
        ->and($item['kind'])->toBe('general')
        ->and($item['title'])->toBe('Postup '.KNOWLEDGE_READ_TOOLS_WORD)
        ->and($item['snippet'])->toContain(KNOWLEDGE_READ_TOOLS_WORD)
        ->and($item['snippet'])->not->toMatch('/[<>]|&(amp|lt|gt|quot|#\d+);/')
        ->and($structured['page'])->toBe(1)
        ->and($structured['per_page'])->toBe(20)
        ->and($structured['total'])->toBe(1)
        ->and($structured['last_page'])->toBe(1)
        ->and($response->getContent())->not->toContain($hidden['canary'])
        ->and($response->getContent())->not->toContain($hidden['hub_id'])
        ->and($response->getContent())->not->toContain($hidden['hub_reference']);
});

it('hides search_knowledge from a crm:read token and refuses the call', function (): void {
    KnowledgeFixtures::article(['title' => 'Postup '.KNOWLEDGE_READ_TOOLS_WORD]);
    $token = knowledgeReadToolsToken([ApiAbility::CrmRead->value]);

    $list = McpHttp::list($token);
    $call = McpHttp::call($token, 'search_knowledge', ['query' => KNOWLEDGE_READ_TOOLS_WORD_PLAIN]);

    expect(McpHttp::toolNames($list))->not->toContain('search_knowledge')
        ->and(McpHttp::isError($call))->toBeTrue()
        ->and($call->getContent())->not->toContain(KNOWLEDGE_READ_TOOLS_WORD);
});
