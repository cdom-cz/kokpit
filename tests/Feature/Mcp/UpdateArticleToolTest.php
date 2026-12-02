<?php

declare(strict_types=1);

use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\RedactVersion;
use App\Domain\Knowledge\Enums\IncidentSeverity;
use App\Domain\Knowledge\Enums\IncidentStatus;
use App\Domain\Knowledge\Enums\RedactionScope;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Knowledge\Support\MarkdownNormaliser;
use App\Domain\Knowledge\Support\RetrospectiveSections;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Tag;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\ApiFixtures;
use Tests\Support\KnowledgeFixtures;
use Tests\Support\McpHttp;
use Tests\Support\SecretFixtures;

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

/**
 * The numbers a client would have read from get_article for a freshly fixtured article.
 *
 * @return array{version: int, redaction_no: int}
 */
function updateArticleToolFresh(KnowledgeArticle $article): array
{
    $stored = updateArticleToolStored((string) $article->getKey());

    return ['version' => $stored->version_no, 'redaction_no' => $stored->redaction_no];
}

/**
 * The knowledge tag names of an article, sorted.
 *
 * @return list<string>
 */
function updateArticleToolTags(string $id): array
{
    return updateArticleToolSystem(static function () use ($id): array {
        $names = updateArticleToolStored($id)->tagsWithType('knowledge')->map(static fn (Tag $tag): string => (string) $tag->name)->all();
        sort($names);

        return array_values($names);
    });
}

/**
 * Calls update_article with the numbers of the stored article and the given changes.
 *
 * @param  array<string, mixed>  $changes
 */
function updateArticleToolCall(string $token, KnowledgeArticle $article, array $changes): TestResponse
{
    return McpHttp::call($token, 'update_article', updateArticleToolArguments((string) $article->getKey(), updateArticleToolFresh($article), $changes));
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
        ->and(array_keys($structured))->toBe(['article_id', 'kind', 'outcome', 'details_changed', 'version', 'redaction_no', 'sensitive'])
        ->and($structured['details_changed'])->toBeFalse()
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

it('changes the folder, the client and the project of a general article, keeps omitted tags and never returns the share flag', function (): void {
    [, $token] = updateArticleToolToken();
    $folder = KnowledgeFixtures::folder('Example folder');
    $oldClient = ApiFixtures::client();
    $newClient = ApiFixtures::client();
    $newProject = ApiFixtures::project($newClient);
    $article = KnowledgeFixtures::taggedArticle(['Ukázka', 'Postup'], [
        'title' => 'Ukázkový postup',
        'body_md' => updateArticleToolBody('Původní text.'),
        'folder_id' => $folder->getKey(),
        'client_id' => $oldClient->getKey(),
    ]);
    $id = (string) $article->getKey();

    $response = updateArticleToolCall($token, $article, [
        'folder_id' => null,
        'client_id' => $newClient->getKey(),
        'project_id' => $newProject->getKey(),
    ]);

    $structured = McpHttp::structured($response);
    $stored = updateArticleToolStored($id);

    expect(McpHttp::isError($response))->toBeFalse()
        ->and($structured)->not->toHaveKey('client_visible')
        ->and($structured['outcome'])->toBe('classification_changed')
        ->and($stored->folder_id)->toBeNull()
        ->and($stored->client_id)->toBe($newClient->getKey())
        ->and($stored->project_id)->toBe($newProject->getKey())
        ->and($stored->version_no)->toBe(1)
        ->and(updateArticleToolTags($id))->toBe(['Postup', 'Ukázka']);
});

it('withdraws the sharing of a shared article when the client changes and keeps it when only the body changes', function (): void {
    [, $token] = updateArticleToolToken();
    $client = ApiFixtures::client();
    $otherClient = ApiFixtures::client();
    $article = KnowledgeFixtures::shared($client->getKey(), ['title' => 'Ukázkový sdílený postup', 'body_md' => updateArticleToolBody('Původní text.')]);
    $id = (string) $article->getKey();

    $bodyOnly = updateArticleToolCall($token, $article, ['body' => 'Změněný text sdíleného postupu.']);
    $keptShared = updateArticleToolStored($id)->client_visible;

    $moved = updateArticleToolCall($token, $article, ['client_id' => $otherClient->getKey()]);
    $stored = updateArticleToolStored($id);

    expect(McpHttp::isError($bodyOnly))->toBeFalse()
        ->and($keptShared)->toBeTrue()
        ->and(McpHttp::isError($moved))->toBeFalse()
        ->and($stored->client_id)->toBe($otherClient->getKey())
        ->and($stored->client_visible)->toBeFalse()
        ->and(McpHttp::structured($moved))->not->toHaveKey('client_visible')
        ->and(McpHttp::text($moved))->not->toContain('client_visible');
});

it('changes the client, the project and the tags of an incident hub and refuses a folder', function (): void {
    [, $token] = updateArticleToolToken();
    $client = ApiFixtures::client();
    $project = ApiFixtures::project($client);
    $folder = KnowledgeFixtures::folder('Example folder');
    $hub = KnowledgeFixtures::incident(['body_md' => updateArticleToolBody('Popis ukázkového incidentu.')]);
    $id = (string) $hub->getKey();

    $refused = updateArticleToolCall($token, $hub, ['folder_id' => $folder->getKey()]);
    $changed = updateArticleToolCall($token, $hub, [
        'client_id' => $client->getKey(),
        'project_id' => $project->getKey(),
        'tags' => ['výpadek', 'síť'],
    ]);

    $stored = updateArticleToolStored($id);

    expect(McpHttp::isError($refused))->toBeTrue()
        ->and(McpHttp::errorText($refused))->toContain(__('knowledge.incidents.errors.folder_not_allowed'))
        ->and(McpHttp::isError($changed))->toBeFalse()
        ->and(McpHttp::structured($changed)['kind'])->toBe('incident')
        ->and($stored->folder_id)->toBeNull()
        ->and($stored->client_id)->toBe($client->getKey())
        ->and($stored->project_id)->toBe($project->getKey())
        ->and(updateArticleToolTags($id))->toBe(['síť', 'výpadek']);
});

it('changes only the given incident fields of a hub without a new version', function (): void {
    [, $token] = updateArticleToolToken();
    $hub = KnowledgeFixtures::incident(['title' => 'Ukázkový incident', 'body_md' => updateArticleToolBody('Popis ukázkového incidentu.')]);
    $before = updateArticleToolStored((string) $hub->getKey());

    $response = updateArticleToolCall($token, $hub, [
        'severity' => 'sev2',
        'incident_status' => 'resolved',
        'occurred_at' => '2026-03-01T09:30:00+01:00',
    ]);

    $structured = McpHttp::structured($response);
    $stored = updateArticleToolStored((string) $hub->getKey());

    expect(McpHttp::isError($response))->toBeFalse()
        ->and($structured['details_changed'])->toBeTrue()
        ->and($structured['outcome'])->toBe('unchanged')
        ->and($structured['version'])->toBe(1)
        ->and($stored->severity)->toBe(IncidentSeverity::Sev2)
        ->and($stored->incident_status)->toBe(IncidentStatus::Resolved)
        ->and($stored->occurred_at?->utc()->format('Y-m-d H:i'))->toBe('2026-03-01 08:30')
        ->and($stored->occurred_timezone)->toBe($before->occurred_timezone)
        ->and($stored->affected_system)->toBe($before->affected_system)
        ->and($stored->title)->toBe('Ukázkový incident')
        ->and($stored->body_md)->toBe($before->body_md)
        ->and(updateArticleToolVersions((string) $hub->getKey()))->toBe(1);
});

it('stores a hub body change and its incident fields together as one new version', function (): void {
    [, $token] = updateArticleToolToken();
    $hub = KnowledgeFixtures::incident(['body_md' => updateArticleToolBody('Popis ukázkového incidentu.')]);
    $id = (string) $hub->getKey();

    $response = updateArticleToolCall($token, $hub, [
        'body' => 'Nový popis ukázkového incidentu.',
        'affected_system' => 'Ukázkový systém',
    ]);

    $structured = McpHttp::structured($response);
    $stored = updateArticleToolStored($id);

    expect(McpHttp::isError($response))->toBeFalse()
        ->and($structured['outcome'])->toBe('updated')
        ->and($structured['details_changed'])->toBeTrue()
        ->and($stored->version_no)->toBe(2)
        ->and($stored->affected_system)->toBe('Ukázkový systém')
        ->and($stored->body_md)->toContain('Nový popis ukázkového incidentu.')
        ->and(updateArticleToolVersions($id))->toBe(2);
});

it('refuses an invalid incident field in Czech and changes nothing', function (): void {
    [, $token] = updateArticleToolToken();
    $hub = KnowledgeFixtures::incident(['body_md' => updateArticleToolBody('Popis ukázkového incidentu.')]);

    $zone = updateArticleToolCall($token, $hub, ['occurred_timezone' => 'Example/Nowhere']);
    $severity = updateArticleToolCall($token, $hub, ['severity' => 'sev9']);
    $stored = updateArticleToolStored((string) $hub->getKey());

    expect(McpHttp::isError($zone))->toBeTrue()
        ->and(McpHttp::errorText($zone))->toContain(__('knowledge.incidents.errors.timezone_unknown'))
        ->and(McpHttp::isError($severity))->toBeTrue()
        ->and(McpHttp::errorText($severity))->toContain('severity')
        ->and($stored->severity)->toBe(IncidentSeverity::Sev3);
});

it('changes the title and body of an incident sub-page', function (): void {
    [, $token] = updateArticleToolToken();
    $hub = KnowledgeFixtures::incident();
    $page = KnowledgeFixtures::incidentPage($hub, attributes: ['body_md' => updateArticleToolBody('Původní shrnutí.')]);

    $response = updateArticleToolCall($token, $page, ['title' => 'Nové shrnutí', 'body' => 'Nový text shrnutí.']);

    $stored = updateArticleToolStored((string) $page->getKey());

    expect(McpHttp::isError($response))->toBeFalse()
        ->and(McpHttp::structured($response)['kind'])->toBe('incident_page')
        ->and($stored->title)->toBe('Nové shrnutí')
        ->and($stored->body_md)->toContain('Nový text shrnutí.')
        ->and($stored->version_no)->toBe(2);
});

it('refuses folder, client, project and tags on a sub-page and on a retrospective in Czech and changes nothing', function (): void {
    [, $token] = updateArticleToolToken();
    $client = ApiFixtures::client();
    $project = ApiFixtures::project($client);
    $page = KnowledgeFixtures::incidentPage(KnowledgeFixtures::incident(), attributes: ['body_md' => updateArticleToolBody('Původní shrnutí.')]);
    $retrospective = KnowledgeFixtures::retrospective($project, ['body_md' => RetrospectiveSections::compose([])]);

    $arguments = [
        ['tags' => ['ukázka']],
        ['client_id' => $client->getKey()],
        ['folder_id' => KnowledgeFixtures::folder()->getKey()],
    ];

    foreach ([$page, $retrospective] as $article) {
        foreach ($arguments as $changes) {
            $response = updateArticleToolCall($token, $article, [...$changes, 'title' => 'Změněný název']);

            expect(McpHttp::isError($response))->toBeTrue()
                ->and(McpHttp::errorText($response))->toContain(__('mcp.errors.classification_not_allowed'))
                ->and(updateArticleToolStored((string) $article->getKey())->title)->not->toBe('Změněný název');
        }
    }

    expect(updateArticleToolTags((string) $page->getKey()))->toBe([]);
});

it('changes one section of a retrospective and keeps the other three', function (): void {
    [, $token] = updateArticleToolToken();
    $project = ApiFixtures::project(ApiFixtures::client());
    $retrospective = KnowledgeFixtures::retrospective($project, ['body_md' => RetrospectiveSections::compose([
        'description' => 'Ukázkový popis.',
        'went_well' => 'Původní text o tom, co se povedlo.',
        'learned' => 'Ukázkové poučení.',
        'do_better' => 'Ukázkový nápad na zlepšení.',
    ])]);

    $response = updateArticleToolCall($token, $retrospective, ['sections' => ['went_well' => 'Nový text o tom, co se povedlo.']]);

    $stored = updateArticleToolStored((string) $retrospective->getKey());
    $sections = RetrospectiveSections::parse($stored->body_md);

    expect(McpHttp::isError($response))->toBeFalse()
        ->and(McpHttp::structured($response)['kind'])->toBe('retrospective')
        ->and($sections['went_well'])->toBe('Nový text o tom, co se povedlo.')
        ->and($sections['description'])->toBe('Ukázkový popis.')
        ->and($sections['learned'])->toBe('Ukázkové poučení.')
        ->and($sections['do_better'])->toBe('Ukázkový nápad na zlepšení.')
        ->and($stored->version_no)->toBe(2);
});

it('refuses a retrospective body, a section with a heading line, sections on a general article and incident fields on a general article', function (): void {
    [, $token] = updateArticleToolToken();
    $project = ApiFixtures::project(ApiFixtures::client());
    $retrospective = KnowledgeFixtures::retrospective($project, ['body_md' => RetrospectiveSections::compose([])]);
    $general = KnowledgeFixtures::article(['title' => 'Ukázkový postup', 'body_md' => updateArticleToolBody('Původní text.')]);

    $body = updateArticleToolCall($token, $retrospective, ['body' => 'Celý nový text.']);
    $heading = updateArticleToolCall($token, $retrospective, ['sections' => ['went_well' => "Úvod\n\n## Co se povedlo\nDruhý nadpis"]]);
    $sections = updateArticleToolCall($token, $general, ['sections' => ['went_well' => 'Text sekce.']]);
    $incident = updateArticleToolCall($token, $general, ['severity' => 'sev1']);

    expect(McpHttp::errorText($body))->toContain(__('mcp.errors.retrospective_body_not_allowed'))
        ->and(McpHttp::errorText($heading))->toBe(__('mcp.errors.retrospective_section', [
            'section' => 'went_well',
            'reason' => __('mcp.errors.retrospective_reasons.heading'),
        ]))
        ->and(McpHttp::errorText($sections))->toContain(__('mcp.errors.sections_only_retrospective'))
        ->and(McpHttp::errorText($incident))->toContain(__('mcp.errors.incident_fields_not_allowed'))
        ->and(updateArticleToolStored((string) $retrospective->getKey())->version_no)->toBe(1)
        ->and(updateArticleToolStored((string) $general->getKey())->version_no)->toBe(1);
});

it('marks an article sensitive without a new version and then answers not found for every later read and update', function (): void {
    [, $token] = updateArticleToolToken();
    $article = KnowledgeFixtures::article(['title' => 'Ukázkový postup', 'body_md' => updateArticleToolBody('Původní text.')]);
    $id = (string) $article->getKey();

    $marked = updateArticleToolCall($token, $article, ['mark_sensitive' => true]);
    $read = McpHttp::call($token, 'get_article', ['article_id' => $id]);
    $again = McpHttp::call($token, 'update_article', updateArticleToolArguments($id, ['version' => 1, 'redaction_no' => 0], ['mark_sensitive' => false]));

    $structured = McpHttp::structured($marked);

    expect($structured['outcome'])->toBe('sensitivity_changed')
        ->and($structured['sensitive'])->toBeTrue()
        ->and($structured['version'])->toBe(1)
        ->and(updateArticleToolStored($id)->sensitive)->toBeTrue()
        ->and(McpHttp::errorText($read))->toBe(__('api.errors.not_found'))
        ->and(McpHttp::errorText($again))->toBe(__('api.errors.not_found'))
        ->and(updateArticleToolStored($id)->sensitive)->toBeTrue();
});

it('answers the one not-found text for a sensitive, archived, unknown or malformed article and changes nothing', function (): void {
    [, $token] = updateArticleToolToken();
    $sensitive = KnowledgeFixtures::article(['title' => 'Citlivý ukázkový článek', 'sensitive' => true]);
    $archived = KnowledgeFixtures::archived(['title' => 'Archivovaný ukázkový článek']);

    $targets = [
        (string) $sensitive->getKey(),
        (string) $archived->getKey(),
        (string) Str::uuid(),
        'not-a-uuid',
    ];

    foreach ($targets as $target) {
        $response = McpHttp::call($token, 'update_article', updateArticleToolArguments($target, ['version' => 1, 'redaction_no' => 0], ['title' => 'Změněný název']));

        expect(McpHttp::isError($response))->toBeTrue()
            ->and(McpHttp::errorText($response))->toBe(__('api.errors.not_found'));
    }

    expect(updateArticleToolStored((string) $sensitive->getKey())->title)->toBe('Citlivý ukázkový článek')
        ->and(updateArticleToolStored((string) $archived->getKey())->title)->toBe('Archivovaný ukázkový článek');
});

it('answers not found for a sub-page of an archived hub and for a plain sub-page of a sensitive hub', function (): void {
    [, $token] = updateArticleToolToken();
    $archivedHub = KnowledgeFixtures::incident();
    $archivedPage = KnowledgeFixtures::incidentPage($archivedHub, attributes: ['title' => 'Podstránka archivovaného incidentu']);
    updateArticleToolSystem(static function () use ($archivedHub): void {
        $archivedHub->delete();
    });
    $sensitiveHub = KnowledgeFixtures::incident(['sensitive' => true]);
    $sensitivePage = KnowledgeFixtures::incidentPage($sensitiveHub, attributes: ['title' => 'Podstránka citlivého incidentu']);

    foreach ([$archivedPage, $sensitivePage] as $page) {
        $response = updateArticleToolCall($token, $page, ['title' => 'Změněný název']);

        expect(McpHttp::isError($response))->toBeTrue()
            ->and(McpHttp::errorText($response))->toBe(__('api.errors.not_found'))
            ->and(updateArticleToolStored((string) $page->getKey())->title)->not->toBe('Změněný název');
    }
});

it('refuses a body with a possible secret naming the rule and the line but never the value, and marks nothing sensitive', function (): void {
    [, $token] = updateArticleToolToken();
    $article = KnowledgeFixtures::article(['title' => 'Ukázkový postup', 'body_md' => updateArticleToolBody('Původní text.')]);
    $id = (string) $article->getKey();
    $secret = SecretFixtures::passwordAssignment();

    $response = updateArticleToolCall($token, $article, ['body' => SecretFixtures::bodyWith($secret, 2)]);

    $text = McpHttp::errorText($response);
    $stored = updateArticleToolStored($id);

    expect(McpHttp::isError($response))->toBeTrue()
        ->and($text)->toContain(__('knowledge.guard.rules.password_assignment'))
        ->and($text)->toContain('řádek 2')
        ->and($stored->sensitive)->toBeFalse()
        ->and($stored->version_no)->toBe(1)
        ->and($stored->body_md)->toContain('Původní text.');

    foreach (SecretFixtures::needles($secret) as $needle) {
        expect($response->getContent())->not->toContain($needle);
    }
});

it('offers no argument that acknowledges a finding or clears the share flag: extra arguments change nothing', function (): void {
    [, $token] = updateArticleToolToken();
    $client = ApiFixtures::client();
    $article = KnowledgeFixtures::article(['title' => 'Ukázkový postup', 'body_md' => updateArticleToolBody('Původní text.'), 'client_id' => $client->getKey()]);

    $response = updateArticleToolCall($token, $article, [
        'body' => SecretFixtures::bodyWith(SecretFixtures::passwordAssignment(), 2),
        'acknowledge' => true,
        'client_visible' => true,
    ]);

    $stored = updateArticleToolStored((string) $article->getKey());

    expect(McpHttp::isError($response))->toBeTrue()
        ->and($stored->version_no)->toBe(1)
        ->and($stored->client_visible)->toBeFalse();
});
