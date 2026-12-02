<?php

declare(strict_types=1);

use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Enums\IncidentPageType;
use App\Domain\Knowledge\Queries\FolderTree;
use App\Domain\Knowledge\Queries\KnowledgeSearch;
use App\Domain\Knowledge\Queries\SearchFilters;
use App\Domain\Knowledge\Queries\SearchHit;
use App\Domain\Knowledge\Queries\SearchQuery;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Tag;
use App\Domain\Shared\Tags\TagType;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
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

/**
 * The ids of the page the panel's search returns for the query, for the viewer of a system run (the rows of the test
 * are all visible, so the MCP tool must list exactly these).
 *
 * @return list<string>
 */
function knowledgeReadToolsPanelIds(string $query, int $page): array
{
    return app(PartnerContext::class)->runAsSystem(static fn (): array => array_values(array_map(
        static fn (SearchHit $hit): string => (string) $hit->article->getKey(),
        KnowledgeSearch::forViewer()->search(SearchQuery::parse($query), SearchFilters::none(), $page)->items(),
    )));
}

/**
 * The ids of the knowledge tags by name.
 *
 * @return array<string, string>
 */
function knowledgeReadToolsTagIds(): array
{
    return app(PartnerContext::class)->runAsSystem(static function (): array {
        $ids = [];

        foreach (Tag::getWithType(TagType::Knowledge->value) as $tag) {
            $ids[(string) $tag->name] = (string) $tag->getKey();
        }

        return $ids;
    });
}

/**
 * A sorted copy of a list of ids, for a comparison that does not depend on the ranking.
 *
 * @param  list<string>  $ids
 * @return list<string>
 */
function knowledgeReadToolsSorted(array $ids): array
{
    sort($ids);

    return $ids;
}

it('pages the hits by 20 in the order of the panel search', function (): void {
    for ($number = 1; $number <= 21; $number++) {
        KnowledgeFixtures::article([
            'title' => $number % 2 === 1 ? 'Postup '.$number.' '.KNOWLEDGE_READ_TOOLS_WORD : 'Poznámka '.$number,
            'body_md' => $number % 2 === 1 ? 'Krátký text.' : str_repeat(KNOWLEDGE_READ_TOOLS_WORD.' ', $number),
            'edited_at' => now()->subMinutes($number),
        ]);
    }

    $token = knowledgeReadToolsToken();
    $first = McpHttp::call($token, 'search_knowledge', ['query' => KNOWLEDGE_READ_TOOLS_WORD_PLAIN]);
    $second = McpHttp::call($token, 'search_knowledge', ['query' => KNOWLEDGE_READ_TOOLS_WORD_PLAIN, 'page' => 2]);

    expect(knowledgeReadToolsIds($first))->toHaveCount(20)
        ->and(knowledgeReadToolsIds($first))->toBe(knowledgeReadToolsPanelIds(KNOWLEDGE_READ_TOOLS_WORD_PLAIN, 1))
        ->and(knowledgeReadToolsIds($second))->toHaveCount(1)
        ->and(knowledgeReadToolsIds($second))->toBe(knowledgeReadToolsPanelIds(KNOWLEDGE_READ_TOOLS_WORD_PLAIN, 2))
        ->and(McpHttp::structured($first)['total'])->toBe(21)
        ->and(McpHttp::structured($first)['last_page'])->toBe(2)
        ->and(McpHttp::structured($second)['page'])->toBe(2);
});

it('narrows the search by kind, tag, folder, client and project like the panel', function (): void {
    $word = KNOWLEDGE_READ_TOOLS_WORD;
    $token = knowledgeReadToolsToken();
    $search = static fn (array $filters): array => knowledgeReadToolsSorted(knowledgeReadToolsIds(
        McpHttp::call($token, 'search_knowledge', ['query' => KNOWLEDGE_READ_TOOLS_WORD_PLAIN, ...$filters]),
    ));

    // kind
    $general = KnowledgeFixtures::article(['title' => 'Obecný '.$word]);
    $hub = KnowledgeFixtures::incident(['title' => 'Incident '.$word]);
    $page = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Overview, ['title' => 'Přehled '.$word]);

    expect($search(['kind' => ['incident']]))->toBe([$hub->getKey()])
        ->and($search(['kind' => ['general']]))->toBe([$general->getKey()])
        ->and($search(['kind' => ['incident_page']]))->toBe([$page->getKey()]);

    // tag: every selected tag is required
    $both = KnowledgeFixtures::taggedArticle(['Alfa', 'Beta'], ['title' => 'Oba štítky '.$word]);
    KnowledgeFixtures::taggedArticle(['Alfa'], ['title' => 'Jen alfa '.$word]);
    $tags = knowledgeReadToolsTagIds();

    expect($search(['tag' => [$tags['Alfa'], $tags['Beta']]]))->toBe([$both->getKey()])
        ->and($search(['tag' => [$tags['Beta']]]))->toBe([$both->getKey()]);

    // folder with its subfolders
    [$parent, $child] = KnowledgeFixtures::folderChain(2);
    $inParent = KnowledgeFixtures::article(['title' => 'V nadřazené '.$word, 'folder_id' => $parent->getKey()]);
    $inChild = KnowledgeFixtures::article(['title' => 'V podsložce '.$word, 'folder_id' => $child->getKey()]);

    expect($search(['folder' => $parent->getKey()]))->toBe(knowledgeReadToolsSorted([$inParent->getKey(), $inChild->getKey()]))
        ->and($search(['folder' => $child->getKey()]))->toBe([$inChild->getKey()]);

    // client and project
    $client = ApiFixtures::client();
    $project = ApiFixtures::project($client);
    $ofClient = KnowledgeFixtures::article(['title' => 'Klientský '.$word, 'client_id' => $client->getKey()]);
    $ofProject = KnowledgeFixtures::article(['title' => 'Projektový '.$word, 'client_id' => $client->getKey(), 'project_id' => $project->getKey()]);

    expect($search(['client' => $client->getKey()]))->toBe(knowledgeReadToolsSorted([$ofClient->getKey(), $ofProject->getKey()]))
        ->and($search(['client' => $client->getKey(), 'project' => $project->getKey()]))->toBe([$ofProject->getKey()]);
});

it('drops a filter value that is no known id, as the panel does', function (): void {
    KnowledgeFixtures::article(['title' => 'První '.KNOWLEDGE_READ_TOOLS_WORD]);
    KnowledgeFixtures::article(['title' => 'Druhý '.KNOWLEDGE_READ_TOOLS_WORD]);
    $token = knowledgeReadToolsToken();

    $plain = McpHttp::call($token, 'search_knowledge', ['query' => KNOWLEDGE_READ_TOOLS_WORD_PLAIN]);
    $forged = McpHttp::call($token, 'search_knowledge', [
        'query' => KNOWLEDGE_READ_TOOLS_WORD_PLAIN,
        'kind' => ['neexistuje'],
        'tag' => [(string) Str::uuid(), 'not-a-uuid'],
        'folder' => (string) Str::uuid(),
        'client' => 'not-a-uuid',
        'project' => (string) Str::uuid(),
    ]);

    expect(McpHttp::isError($forged))->toBeFalse()
        ->and(knowledgeReadToolsIds($forged))->toBe(knowledgeReadToolsIds($plain))
        ->and(knowledgeReadToolsIds($forged))->toHaveCount(2);
});

it('returns no hits for an empty query and does not fail on a query of 300 characters', function (): void {
    KnowledgeFixtures::article(['title' => 'Postup '.KNOWLEDGE_READ_TOOLS_WORD]);
    $token = knowledgeReadToolsToken();

    $empty = McpHttp::call($token, 'search_knowledge', ['query' => '']);
    $long = McpHttp::call($token, 'search_knowledge', ['query' => str_repeat('a', 300)]);

    expect(McpHttp::isError($empty))->toBeFalse()
        ->and(McpHttp::structured($empty)['items'])->toBe([])
        ->and(McpHttp::structured($empty)['total'])->toBe(0)
        ->and(McpHttp::isError($long))->toBeFalse()
        ->and(McpHttp::structured($long)['items'])->toBe([]);
});

it('lists the visible knowledge newest first, 20 to a page, without the hidden articles', function (): void {
    $ids = [];

    for ($number = 1; $number <= 21; $number++) {
        $ids[$number] = KnowledgeFixtures::article([
            'title' => 'Článek '.$number,
            'edited_at' => now()->subMinutes($number),
        ])->getKey();
    }

    $hidden = knowledgeReadToolsSeedHidden();
    $token = knowledgeReadToolsToken();

    $first = McpHttp::call($token, 'list_recent');
    $second = McpHttp::call($token, 'list_recent', ['page' => 2]);

    $newestFirst = array_values($ids);

    expect(knowledgeReadToolsIds($first))->toBe(array_slice($newestFirst, 0, 20))
        ->and(knowledgeReadToolsIds($second))->toBe(array_slice($newestFirst, 20))
        ->and(McpHttp::structured($first)['total'])->toBe(21)
        ->and(McpHttp::structured($first)['per_page'])->toBe(20)
        ->and(McpHttp::structured($first)['last_page'])->toBe(2)
        ->and($first->getContent())->not->toContain($hidden['canary'])
        ->and($first->getContent())->not->toContain($hidden['hub_id'])
        ->and($second->getContent())->not->toContain($hidden['canary']);
});

it('lists sub-pages only when the kind filter asks for them and never those of a hidden hub', function (): void {
    $hub = KnowledgeFixtures::incident(['title' => 'Viditelný incident']);
    $page = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Overview, ['title' => 'Viditelná stránka']);
    $hidden = knowledgeReadToolsSeedHidden();
    $token = knowledgeReadToolsToken();

    $without = McpHttp::call($token, 'list_recent');
    $with = McpHttp::call($token, 'list_recent', ['kind' => ['incident_page']]);

    $item = McpHttp::structured($with)['items'][0] ?? [];

    expect(knowledgeReadToolsIds($without))->not->toContain($page->getKey())
        ->and(knowledgeReadToolsIds($with))->toBe([$page->getKey()])
        ->and($item['hub_id'])->toBe($hub->getKey())
        ->and($item['page_type'])->toBe('overview')
        ->and(McpHttp::structured($with)['total'])->toBe(1)
        ->and($with->getContent())->not->toContain($hidden['canary'])
        ->and($with->getContent())->not->toContain($hidden['hub_id'])
        ->and($with->getContent())->not->toContain($hidden['hub_reference']);
});

it('counts only visible articles in the folder tree and leaves the panel counts unchanged', function (): void {
    $parent = KnowledgeFixtures::folder('Složka A');
    $child = KnowledgeFixtures::folder('Složka B', $parent);
    KnowledgeFixtures::article(['title' => 'Viditelný', 'folder_id' => $parent->getKey()]);
    KnowledgeFixtures::article(['title' => 'Citlivý', 'folder_id' => $parent->getKey(), 'sensitive' => true]);
    KnowledgeFixtures::archived(['title' => 'Archivovaný', 'folder_id' => $parent->getKey()]);
    KnowledgeFixtures::article(['title' => 'V podsložce', 'folder_id' => $child->getKey()]);

    $response = McpHttp::call(knowledgeReadToolsToken(), 'list_folders_and_tags');

    $folders = McpHttp::structured($response)['folders'] ?? [];
    $panel = app(PartnerContext::class)->runAsSystem(static fn (): array => FolderTree::load()->nodes());

    expect(McpHttp::isError($response))->toBeFalse()
        ->and($folders)->toBe([
            ['id' => $parent->getKey(), 'parent_id' => null, 'name' => 'Složka A', 'path' => ['Složka A'], 'depth' => 1, 'count' => 2],
            ['id' => $child->getKey(), 'parent_id' => $parent->getKey(), 'name' => 'Složka B', 'path' => ['Složka A', 'Složka B'], 'depth' => 2, 'count' => 1],
        ])
        // The panel still counts the sensitive article for the Admin: A holds three (own two and B's one).
        ->and(array_map(static fn (array $node): int => $node['count'], $panel))->toBe([3, 1]);
});

it('counts visible articles per knowledge tag and lists every knowledge tag in Czech order', function (): void {
    KnowledgeFixtures::taggedArticle(['Xray', 'Čočka', 'Cihla'], ['title' => 'Viditelný']);
    KnowledgeFixtures::taggedArticle(['Xray'], ['title' => 'Citlivý incident', 'kind' => ArticleKind::Incident, 'sensitive' => true]);
    $archived = KnowledgeFixtures::taggedArticle(['Yankee'], ['title' => 'Archivovaný']);
    app(PartnerContext::class)->runAsSystem(static function () use ($archived): void {
        $archived->delete();
    });

    $response = McpHttp::call(knowledgeReadToolsToken(), 'list_folders_and_tags');

    $tags = McpHttp::structured($response)['tags'] ?? [];
    $byName = array_column($tags, 'id', 'name');
    $ids = knowledgeReadToolsTagIds();
    ksort($byName);
    ksort($ids);

    expect(array_column($tags, 'name'))->toBe(['Cihla', 'Čočka', 'Xray', 'Yankee'])
        ->and(array_column($tags, 'count', 'name'))->toBe(['Cihla' => 1, 'Čočka' => 1, 'Xray' => 1, 'Yankee' => 0])
        ->and($byName)->toBe($ids);
});

it('never lists a client or task tag, even one named like a knowledge tag', function (): void {
    KnowledgeFixtures::taggedArticle(['Xray'], ['title' => 'Viditelný']);
    app(PartnerContext::class)->runAsSystem(static function (): void {
        Tag::findOrCreate('Xray', TagType::Client->value);
        Tag::findOrCreate('Xray', TagType::Task->value);
        Tag::findOrCreate('Jen klient', TagType::Client->value);
    });

    $response = McpHttp::call(knowledgeReadToolsToken(), 'list_folders_and_tags');

    $tags = McpHttp::structured($response)['tags'] ?? [];

    expect(array_column($tags, 'name'))->toBe(['Xray'])
        ->and($response->getContent())->not->toContain('Jen klient');
});

it('lists list_folders_and_tags for knowledge:read only', function (): void {
    $read = McpHttp::list(knowledgeReadToolsToken());
    $write = McpHttp::list(knowledgeReadToolsToken([ApiAbility::KnowledgeWrite->value]));
    $call = McpHttp::call(knowledgeReadToolsToken([ApiAbility::KnowledgeWrite->value]), 'list_folders_and_tags');

    expect(McpHttp::toolNames($read))->toContain('get_article', 'search_knowledge', 'list_recent', 'list_folders_and_tags')
        ->and(McpHttp::toolNames($write))->not->toContain('list_folders_and_tags')
        ->and(McpHttp::isError($call))->toBeTrue();
});

it('reports the incident reference of a visible hub and the edit time in UTC', function (): void {
    $hub = KnowledgeFixtures::incident(['title' => 'Viditelný incident', 'edited_at' => Carbon::parse('2026-03-04 10:15:00+01:00')->utc()]);

    $response = McpHttp::call(knowledgeReadToolsToken(), 'list_recent', ['kind' => ['incident']]);

    $item = McpHttp::structured($response)['items'][0] ?? [];

    expect($item['article_id'])->toBe($hub->getKey())
        ->and($item['incident'])->toBe($hub->incidentReference())
        ->and($item['edited_at'])->toBe('2026-03-04T09:15:00+00:00');
});
