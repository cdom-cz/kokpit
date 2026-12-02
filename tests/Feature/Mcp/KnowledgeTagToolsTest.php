<?php

declare(strict_types=1);

use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Support\MarkdownNormaliser;
use App\Domain\Knowledge\Support\RetrospectiveSections;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Tag;
use Illuminate\Support\Facades\DB;
use Tests\Support\ApiFixtures;
use Tests\Support\KnowledgeFixtures;
use Tests\Support\McpHttp;

/*
 * create_tag and the tag names of create_article and update_article over POST /mcp (Phase 24, MCP-04; D-25, D-26,
 * PD-24-8, PD-24-9): a knowledge tag is created once whatever the letter case and diacritics of the name, a client tag
 * of the same name is another tag, and a tag name that equals an existing knowledge tag attaches that tag instead of
 * creating a variant. Helpers carry the prefix `knowledgeTagTools`, because Pest loads every test file into one
 * namespace. Every name is fictional.
 */

/**
 * A token of a fresh Admin with knowledge:read and knowledge:write by default.
 *
 * @param  list<ApiAbility>  $abilities
 * @return array{0: User, 1: string}
 */
function knowledgeTagToolsToken(array $abilities = [ApiAbility::KnowledgeRead, ApiAbility::KnowledgeWrite]): array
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
function knowledgeTagToolsSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

/**
 * The names of every tag of one type, sorted.
 *
 * @return list<string>
 */
function knowledgeTagToolsTypeNames(string $type): array
{
    return knowledgeTagToolsSystem(static function () use ($type): array {
        $names = Tag::query()->where('type', $type)->get()->map(static fn (Tag $tag): string => (string) $tag->name)->all();
        sort($names);

        return array_values($names);
    });
}

/**
 * The knowledge tag names of an article, sorted.
 *
 * @return list<string>
 */
function knowledgeTagToolsArticleTags(string $id): array
{
    return knowledgeTagToolsSystem(static function () use ($id): array {
        $names = KnowledgeArticle::query()->withTrashed()->findOrFail($id)->tagsWithType('knowledge')
            ->map(static fn (Tag $tag): string => (string) $tag->name)->all();
        sort($names);

        return array_values($names);
    });
}

function knowledgeTagToolsStored(string $id): KnowledgeArticle
{
    return knowledgeTagToolsSystem(static fn (): KnowledgeArticle => KnowledgeArticle::query()->withTrashed()->findOrFail($id));
}

/**
 * The text a body is stored as, so a fixture article already holds the normalised form.
 */
function knowledgeTagToolsBody(string $text): string
{
    return app(MarkdownNormaliser::class)->normalise($text);
}

it('creates a knowledge tag once and returns the same tag for a case or diacritics variant of its name', function (): void {
    [, $token] = knowledgeTagToolsToken();

    $first = McpHttp::call($token, 'create_tag', ['name' => 'Škola']);
    $variants = array_map(
        static fn (string $name): array => McpHttp::structured(McpHttp::call($token, 'create_tag', ['name' => $name])),
        ['skola', 'ŠKOLA', ' škola ', 'Škola'],
    );

    $created = McpHttp::structured($first);

    expect(McpHttp::isError($first))->toBeFalse()
        ->and(array_keys($created))->toBe(['tag_id', 'name', 'created'])
        ->and($created['created'])->toBeTrue()
        ->and($created['name'])->toBe('Škola')
        ->and(knowledgeTagToolsTypeNames('knowledge'))->toBe(['Škola']);

    foreach ($variants as $variant) {
        expect($variant['created'])->toBeFalse()
            ->and($variant['tag_id'])->toBe($created['tag_id'])
            ->and($variant['name'])->toBe('Škola');
    }
});

it('creates a knowledge tag next to a client tag of the same name and lists only the knowledge one', function (): void {
    [, $token] = knowledgeTagToolsToken();
    $clientTag = knowledgeTagToolsSystem(static fn (): Tag => Tag::findOrCreateFromString('Faktura', 'client'));

    $response = McpHttp::call($token, 'create_tag', ['name' => 'Faktura']);
    $structured = McpHttp::structured($response);
    $listed = McpHttp::structured(McpHttp::call($token, 'list_folders_and_tags'))['tags'];
    $matching = array_values(array_filter($listed, static fn (array $tag): bool => $tag['name'] === 'Faktura'));

    expect(McpHttp::isError($response))->toBeFalse()
        ->and($structured['created'])->toBeTrue()
        ->and($structured['tag_id'])->not->toBe($clientTag->getKey())
        ->and(knowledgeTagToolsTypeNames('client'))->toBe(['Faktura'])
        ->and(knowledgeTagToolsTypeNames('knowledge'))->toBe(['Faktura'])
        ->and($matching)->toHaveCount(1)
        ->and($matching[0]['id'])->toBe($structured['tag_id']);
});

it('refuses an empty name, a name over 40 characters and a NUL byte in Czech, creates nothing and writes no activity row', function (): void {
    [, $token] = knowledgeTagToolsToken();

    foreach (['', '   ', str_repeat('š', 41), "ab\0cd"] as $name) {
        $response = McpHttp::call($token, 'create_tag', ['name' => $name]);

        expect(McpHttp::isError($response))->toBeTrue()
            ->and(McpHttp::errorText($response))->toContain(__('mcp.errors.tag_name_invalid'));
    }

    $activityBefore = DB::table('activity_log')->count();
    $ok = McpHttp::call($token, 'create_tag', ['name' => str_repeat('š', 40)]);

    expect(knowledgeTagToolsTypeNames('knowledge'))->toBe([str_repeat('š', 40)])
        ->and(McpHttp::isError($ok))->toBeFalse()
        ->and(DB::table('activity_log')->count())->toBe($activityBefore);
});

it('attaches the existing tag when create_article gets a variant of its name and creates no second tag', function (): void {
    [, $token] = knowledgeTagToolsToken();
    McpHttp::call($token, 'create_tag', ['name' => 'Škola'])->assertOk();

    $response = McpHttp::call($token, 'create_article', ['title' => 'Ukázkový postup', 'tags' => ['skola']]);

    $id = (string) McpHttp::structured($response)['article_id'];

    expect(McpHttp::isError($response))->toBeFalse()
        ->and(knowledgeTagToolsArticleTags($id))->toBe(['Škola'])
        ->and(knowledgeTagToolsTypeNames('knowledge'))->toBe(['Škola']);
});

it('attaches the existing tag and creates a new one when update_article gets tag names', function (): void {
    [, $token] = knowledgeTagToolsToken();
    McpHttp::call($token, 'create_tag', ['name' => 'Škola'])->assertOk();
    $article = KnowledgeFixtures::article(['title' => 'Ukázkový postup', 'body_md' => knowledgeTagToolsBody('Původní text.')]);
    $id = (string) $article->getKey();

    $response = McpHttp::call($token, 'update_article', [
        'article_id' => $id,
        'base_version' => 1,
        'base_redaction_no' => 0,
        'tags' => ['ŠKOLA', 'nový'],
    ]);

    expect(McpHttp::isError($response))->toBeFalse()
        ->and(knowledgeTagToolsArticleTags($id))->toBe(['nový', 'Škola'])
        ->and(knowledgeTagToolsTypeNames('knowledge'))->toBe(['nový', 'Škola']);
});

it('changes only the tags without a new version and without touching the edit time, and an empty list detaches every tag', function (): void {
    [, $token] = knowledgeTagToolsToken();
    $article = KnowledgeFixtures::taggedArticle(['Ukázka', 'Postup'], ['title' => 'Ukázkový postup', 'body_md' => knowledgeTagToolsBody('Původní text.')]);
    $id = (string) $article->getKey();
    $before = knowledgeTagToolsStored($id);

    $arguments = ['article_id' => $id, 'base_version' => 1, 'base_redaction_no' => 0];

    $changed = McpHttp::call($token, 'update_article', [...$arguments, 'tags' => ['Ukázka', 'Nový štítek']]);
    $afterChange = knowledgeTagToolsStored($id);
    $tagsAfterChange = knowledgeTagToolsArticleTags($id);

    $cleared = McpHttp::call($token, 'update_article', [...$arguments, 'tags' => []]);

    expect(McpHttp::structured($changed)['outcome'])->toBe('classification_changed')
        ->and(McpHttp::structured($changed)['version'])->toBe(1)
        ->and($afterChange->version_no)->toBe(1)
        ->and($afterChange->edited_at?->format('Y-m-d H:i:s.u'))->toBe($before->edited_at?->format('Y-m-d H:i:s.u'))
        ->and($tagsAfterChange)->toBe(['Nový štítek', 'Ukázka'])
        ->and(McpHttp::structured($cleared)['outcome'])->toBe('classification_changed')
        ->and(knowledgeTagToolsArticleTags($id))->toBe([])
        ->and(knowledgeTagToolsStored($id)->version_no)->toBe(1);
});

it('changes the tags of an incident hub and hides create_tag from a knowledge:read-only token', function (): void {
    [, $token] = knowledgeTagToolsToken();
    [, $readToken] = knowledgeTagToolsToken([ApiAbility::KnowledgeRead]);
    $hub = KnowledgeFixtures::incident(['body_md' => knowledgeTagToolsBody('Popis ukázkového incidentu.')]);
    $id = (string) $hub->getKey();

    $response = McpHttp::call($token, 'update_article', ['article_id' => $id, 'base_version' => 1, 'base_redaction_no' => 0, 'tags' => ['výpadek']]);
    $call = McpHttp::call($readToken, 'create_tag', ['name' => 'Ukázka']);

    expect(McpHttp::isError($response))->toBeFalse()
        ->and(knowledgeTagToolsArticleTags($id))->toBe(['výpadek'])
        ->and(McpHttp::toolNames(McpHttp::list($token)))->toContain('create_tag')
        ->and(McpHttp::toolNames(McpHttp::list($readToken)))->not->toContain('create_tag')
        ->and(McpHttp::isError($call))->toBeTrue()
        ->and(knowledgeTagToolsTypeNames('knowledge'))->toBe(['výpadek']);
});

it('removes every tag of a general article when update_article gets tags null, without a new version and with folder and client kept', function (): void {
    [, $token] = knowledgeTagToolsToken();
    $client = ApiFixtures::client();
    $folder = KnowledgeFixtures::folder();
    $article = KnowledgeFixtures::taggedArticle(['Ukázka', 'Postup'], [
        'title' => 'Ukázkový postup',
        'body_md' => knowledgeTagToolsBody('Původní text.'),
        'folder_id' => $folder->getKey(),
        'client_id' => $client->getKey(),
    ]);
    $id = (string) $article->getKey();
    $before = knowledgeTagToolsStored($id);

    $response = McpHttp::call($token, 'update_article', ['article_id' => $id, 'base_version' => 1, 'base_redaction_no' => 0, 'tags' => null]);
    $after = knowledgeTagToolsStored($id);

    expect(McpHttp::isError($response))->toBeFalse()
        ->and(McpHttp::structured($response)['outcome'])->toBe('classification_changed')
        ->and(McpHttp::structured($response)['version'])->toBe(1)
        ->and(knowledgeTagToolsArticleTags($id))->toBe([])
        ->and($after->folder_id)->toBe($before->folder_id)
        ->and($after->client_id)->toBe($before->client_id)
        ->and($after->version_no)->toBe(1)
        ->and($after->edited_at?->format('Y-m-d H:i:s.u'))->toBe($before->edited_at?->format('Y-m-d H:i:s.u'));
});

it('removes the tags of an incident hub on tags null and keeps them when the tags key is omitted', function (): void {
    [, $token] = knowledgeTagToolsToken();
    $hub = KnowledgeFixtures::incident(['body_md' => knowledgeTagToolsBody('Popis ukázkového incidentu.')]);
    $id = (string) $hub->getKey();
    knowledgeTagToolsSystem(static function () use ($hub): void {
        $hub->attachTags(['výpadek', 'síť'], 'knowledge');
    });
    $arguments = ['article_id' => $id, 'base_version' => 1, 'base_redaction_no' => 0];

    $kept = McpHttp::call($token, 'update_article', [...$arguments, 'body' => 'Nový popis ukázkového incidentu.']);
    $tagsAfterKept = knowledgeTagToolsArticleTags($id);
    $cleared = McpHttp::call($token, 'update_article', [...$arguments, 'base_version' => 2, 'tags' => null]);

    expect(McpHttp::isError($kept))->toBeFalse()
        ->and($tagsAfterKept)->toBe(['síť', 'výpadek'])
        ->and(McpHttp::isError($cleared))->toBeFalse()
        ->and(McpHttp::structured($cleared)['outcome'])->toBe('classification_changed')
        ->and(knowledgeTagToolsArticleTags($id))->toBe([])
        ->and(knowledgeTagToolsStored($id)->version_no)->toBe(2);
});

it('accepts tags null for an incident sub-page and a retrospective and changes nothing but the given title', function (): void {
    [, $token] = knowledgeTagToolsToken();
    $project = ApiFixtures::project(ApiFixtures::client());
    $page = KnowledgeFixtures::incidentPage(KnowledgeFixtures::incident(), attributes: ['body_md' => knowledgeTagToolsBody('Původní shrnutí.')]);
    $retrospective = KnowledgeFixtures::retrospective($project, ['body_md' => RetrospectiveSections::compose([])]);

    foreach ([$page, $retrospective] as $article) {
        $id = (string) $article->getKey();

        $response = McpHttp::call($token, 'update_article', [
            'article_id' => $id,
            'base_version' => 1,
            'base_redaction_no' => 0,
            'title' => 'Změněný název',
            'tags' => null,
        ]);

        expect(McpHttp::isError($response))->toBeFalse()
            ->and(knowledgeTagToolsStored($id)->title)->toBe('Změněný název')
            ->and(knowledgeTagToolsArticleTags($id))->toBe([]);
    }
});

it('still refuses a non-empty tags list for an incident sub-page and a retrospective in Czech', function (): void {
    [, $token] = knowledgeTagToolsToken();
    $project = ApiFixtures::project(ApiFixtures::client());
    $page = KnowledgeFixtures::incidentPage(KnowledgeFixtures::incident(), attributes: ['body_md' => knowledgeTagToolsBody('Původní shrnutí.')]);
    $retrospective = KnowledgeFixtures::retrospective($project, ['body_md' => RetrospectiveSections::compose([])]);

    foreach ([$page, $retrospective] as $article) {
        $response = McpHttp::call($token, 'update_article', [
            'article_id' => (string) $article->getKey(),
            'base_version' => 1,
            'base_redaction_no' => 0,
            'tags' => ['ukázka'],
        ]);

        expect(McpHttp::isError($response))->toBeTrue()
            ->and(McpHttp::errorText($response))->toContain(__('mcp.errors.classification_not_allowed'));
    }
});

it('states the null contract in the tags description of update_article in tools/list', function (): void {
    [, $token] = knowledgeTagToolsToken();

    $tools = McpHttp::message(McpHttp::list($token))['result']['tools'] ?? [];
    $update = array_values(array_filter(is_array($tools) ? $tools : [], static fn (mixed $tool): bool => is_array($tool) && ($tool['name'] ?? null) === 'update_article'));

    expect($update)->toHaveCount(1)
        ->and($update[0]['inputSchema']['properties']['tags']['description'] ?? '')->toContain('null or an empty list removes all tags, omit keeps them');
});

it('keeps the tags of a general article when update_article omits the tags key', function (): void {
    [, $token] = knowledgeTagToolsToken();
    $article = KnowledgeFixtures::taggedArticle(['Ukázka', 'Postup'], ['title' => 'Ukázkový postup', 'body_md' => knowledgeTagToolsBody('Původní text.')]);
    $id = (string) $article->getKey();

    $response = McpHttp::call($token, 'update_article', ['article_id' => $id, 'base_version' => 1, 'base_redaction_no' => 0, 'title' => 'Změněný název']);

    expect(McpHttp::isError($response))->toBeFalse()
        ->and(knowledgeTagToolsStored($id)->title)->toBe('Změněný název')
        ->and(knowledgeTagToolsArticleTags($id))->toBe(['Postup', 'Ukázka']);
});
