<?php

declare(strict_types=1);

use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\RedactVersion;
use App\Domain\Knowledge\Enums\RedactionScope;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Knowledge\Support\MarkdownNormaliser;
use App\Domain\Shared\Auth\PartnerContext;
use Illuminate\Support\Facades\DB;
use Tests\Support\ApiFixtures;
use Tests\Support\KnowledgeFixtures;
use Tests\Support\McpHttp;

/*
 * update_article over POST /mcp (Phase 24, MCP-03, MCP-07; D-09, D-10, D-11, D-14, D-15, D-19, D-20, PD-24-10): an
 * Admin's token with knowledge:read and knowledge:write reads an article with get_article and updates it with the
 * version and the redaction number it read; a stale base is refused in Czech and nothing is written. Helpers carry the
 * prefix `updateArticleTool`, because Pest loads every test file into one namespace. Every title, body and name is
 * fictional; secret-shaped text comes from SecretFixtures, assembled at runtime.
 */

/**
 * A token of a fresh Admin with knowledge:read and knowledge:write by default.
 *
 * @param  list<ApiAbility>  $abilities
 * @return array{0: User, 1: string}
 */
function updateArticleToolToken(array $abilities = [ApiAbility::KnowledgeRead, ApiAbility::KnowledgeWrite]): array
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
function updateArticleToolSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

function updateArticleToolStored(string $id): KnowledgeArticle
{
    return updateArticleToolSystem(static fn (): KnowledgeArticle => KnowledgeArticle::query()->withTrashed()->findOrFail($id));
}

function updateArticleToolVersions(string $id): int
{
    return updateArticleToolSystem(static fn (): int => KnowledgeArticleVersion::query()->where('article_id', $id)->count());
}

/**
 * The text a body is stored as, so a fixture article already holds the normalised form and an update that sends the
 * same text changes nothing.
 */
function updateArticleToolBody(string $text): string
{
    return app(MarkdownNormaliser::class)->normalise($text);
}

/**
 * The version numbers of an article as get_article reports them to the client.
 *
 * @return array{version: int, redaction_no: int}
 */
function updateArticleToolRead(string $token, string $id): array
{
    $structured = McpHttp::structured(McpHttp::call($token, 'get_article', ['article_id' => $id]));

    return ['version' => (int) $structured['version'], 'redaction_no' => (int) $structured['redaction_no']];
}

/**
 * The arguments of update_article with the numbers the client read.
 *
 * @param  array{version: int, redaction_no: int}  $read
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function updateArticleToolArguments(string $id, array $read, array $changes): array
{
    return [
        'article_id' => $id,
        'base_version' => $read['version'],
        'base_redaction_no' => $read['redaction_no'],
        ...$changes,
    ];
}

it('updates the body with the version it read, creates the next version and reads it back', function (): void {
    [, $token] = updateArticleToolToken();
    $article = KnowledgeFixtures::article(['title' => 'Ukázkový postup', 'body_md' => updateArticleToolBody('Původní text.')]);
    $id = (string) $article->getKey();
    $read = updateArticleToolRead($token, $id);

    $response = McpHttp::call($token, 'update_article', updateArticleToolArguments($id, $read, ['body' => 'Nový text ukázkového postupu.']));

    $structured = McpHttp::structured($response);
    $stored = updateArticleToolStored($id);
    $reread = McpHttp::call($token, 'get_article', ['article_id' => $id]);

    expect(McpHttp::isError($response))->toBeFalse()
        ->and(array_keys($structured))->toBe(['article_id', 'kind', 'outcome', 'version', 'redaction_no', 'sensitive'])
        ->and($structured['kind'])->toBe('general')
        ->and($structured['outcome'])->toBe('updated')
        ->and($structured['version'])->toBe($read['version'] + 1)
        ->and($stored->version_no)->toBe($read['version'] + 1)
        ->and($stored->title)->toBe('Ukázkový postup')
        ->and($stored->body_md)->toContain('Nový text ukázkového postupu.')
        ->and(updateArticleToolSystem(static fn (): bool => KnowledgeArticleVersion::query()->where('article_id', $id)->where('version_no', $read['version'] + 1)->exists()))->toBeTrue()
        ->and(McpHttp::text($reread))->toContain('Nový text ukázkového postupu.')
        ->and(McpHttp::structured($reread)['version'])->toBe($read['version'] + 1);
});

it('refuses a second update with the old version in Czech, names the current version and keeps the stored text', function (): void {
    [, $token] = updateArticleToolToken();
    $article = KnowledgeFixtures::article(['title' => 'Ukázkový postup', 'body_md' => updateArticleToolBody('Původní text.')]);
    $id = (string) $article->getKey();
    $read = updateArticleToolRead($token, $id);

    McpHttp::call($token, 'update_article', updateArticleToolArguments($id, $read, ['body' => 'První změna.']))->assertOk();
    $stale = McpHttp::call($token, 'update_article', updateArticleToolArguments($id, $read, ['body' => 'Druhá změna, která přepíše první.']));

    $stored = updateArticleToolStored($id);

    expect(McpHttp::isError($stale))->toBeTrue()
        ->and(McpHttp::errorText($stale))->toBe(__('mcp.errors.stale', ['version' => $read['version'] + 1]))
        ->and($stored->version_no)->toBe($read['version'] + 1)
        ->and($stored->body_md)->toContain('První změna.')
        ->and($stored->body_md)->not->toContain('Druhá změna')
        ->and(updateArticleToolVersions($id))->toBe($read['version'] + 1);
});

it('refuses an update with the old redaction number after the current version was redacted', function (): void {
    [$admin, $token] = updateArticleToolToken();
    $article = KnowledgeFixtures::article(['title' => 'Ukázkový postup', 'body_md' => updateArticleToolBody('Řádek ukázkového textu.')]);
    $id = (string) $article->getKey();
    $read = updateArticleToolRead($token, $id);

    updateArticleToolSystem(static fn () => app(RedactVersion::class)->handle($admin, $article, 1, RedactionScope::Whole, '', 'Example reason: a fictional line was redacted'));

    $stale = McpHttp::call($token, 'update_article', updateArticleToolArguments($id, $read, ['body' => 'Text napsaný před redakcí.']));

    $stored = updateArticleToolStored($id);

    expect(updateArticleToolStored($id)->redaction_no)->toBe($read['redaction_no'] + 1)
        ->and(McpHttp::isError($stale))->toBeTrue()
        ->and(McpHttp::errorText($stale))->toBe(__('mcp.errors.stale_redaction'))
        ->and($stored->body_md)->not->toContain('Text napsaný před redakcí.')
        ->and($stored->version_no)->toBe($read['version']);
});

it('requires base_version and base_redaction_no and writes nothing without them', function (): void {
    [, $token] = updateArticleToolToken();
    $article = KnowledgeFixtures::article(['title' => 'Ukázkový postup', 'body_md' => updateArticleToolBody('Původní text.')]);
    $id = (string) $article->getKey();

    $withoutVersion = McpHttp::call($token, 'update_article', ['article_id' => $id, 'base_redaction_no' => 0, 'body' => 'Změna.']);
    $withoutRedaction = McpHttp::call($token, 'update_article', ['article_id' => $id, 'base_version' => 1, 'body' => 'Změna.']);

    expect(McpHttp::isError($withoutVersion))->toBeTrue()
        ->and(McpHttp::errorText($withoutVersion))->toContain('base_version')
        ->and(McpHttp::isError($withoutRedaction))->toBeTrue()
        ->and(McpHttp::errorText($withoutRedaction))->toContain('base_redaction_no')
        ->and(updateArticleToolStored($id)->body_md)->toContain('Původní text.')
        ->and(updateArticleToolStored($id)->version_no)->toBe(1);
});

it('answers unchanged and writes no version when only the same title is sent', function (): void {
    [, $token] = updateArticleToolToken();
    $article = KnowledgeFixtures::article(['title' => 'Ukázkový postup', 'body_md' => updateArticleToolBody('Původní text.')]);
    $id = (string) $article->getKey();
    $read = updateArticleToolRead($token, $id);

    $response = McpHttp::call($token, 'update_article', updateArticleToolArguments($id, $read, ['title' => 'Ukázkový postup']));

    $structured = McpHttp::structured($response);

    expect(McpHttp::isError($response))->toBeFalse()
        ->and($structured['outcome'])->toBe('unchanged')
        ->and($structured['version'])->toBe($read['version'])
        ->and(updateArticleToolVersions($id))->toBe($read['version']);
});

it('logs the update with the source mcp, the token id and the Admin as causer, holding neither the old nor the new body', function (): void {
    [$admin, $token] = updateArticleToolToken();
    $old = 'Původní věta '.bin2hex(random_bytes(4));
    $new = 'Nová věta '.bin2hex(random_bytes(4));
    $article = KnowledgeFixtures::article(['title' => 'Ukázkový postup', 'body_md' => updateArticleToolBody($old)]);
    $id = (string) $article->getKey();
    $read = updateArticleToolRead($token, $id);

    McpHttp::call($token, 'update_article', updateArticleToolArguments($id, $read, ['body' => $new]))->assertOk();

    $rows = DB::table('activity_log')->where('subject_id', $id)->where('event', 'updated')->get();
    $everything = DB::table('activity_log')->get()->map(static fn (object $row): string => json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))->implode("\n");
    $properties = (array) json_decode((string) $rows[0]->properties, true);

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->source)->toBe('mcp')
        ->and($rows[0]->causer_id)->toBe($admin->getKey())
        ->and($properties)->toHaveKey('token_id')
        ->and($everything)->not->toContain($old)
        ->and($everything)->not->toContain($new);
});

it('hides update_article from a knowledge:read-only token and refuses its call', function (): void {
    [, $token] = updateArticleToolToken([ApiAbility::KnowledgeRead]);
    $article = KnowledgeFixtures::article(['title' => 'Ukázkový postup', 'body_md' => updateArticleToolBody('Původní text.')]);

    $call = McpHttp::call($token, 'update_article', updateArticleToolArguments((string) $article->getKey(), ['version' => 1, 'redaction_no' => 0], ['body' => 'Změna.']));

    expect(McpHttp::toolNames(McpHttp::list($token)))->not->toContain('update_article')
        ->and(McpHttp::isError($call))->toBeTrue()
        ->and(updateArticleToolStored((string) $article->getKey())->version_no)->toBe(1);
});
