<?php

declare(strict_types=1);

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Activity;
use App\Domain\Shared\Models\Tag;
use App\Domain\Shared\Tags\TagType;
use Tests\Support\ApiFixtures;
use Tests\Support\KnowledgeFixtures;
use Tests\Support\McpHttp;
use Tests\Support\SecretFixtures;

/*
 * The secret guard on incident metadata and tag names over POST /mcp (v1.1 milestone audit; 21-REVIEW WR-02): MCP has
 * no way to acknowledge a finding, a refusal stores nothing and consumes no incident number, and no answer holds any
 * part of the refused value. Every value is fictional, and secret-shaped text comes from SecretFixtures, assembled at
 * runtime. Helpers carry the prefix `guardGapsMcp`, because Pest loads every test file into one namespace.
 */

/**
 * A fresh Admin and the access token of a connection the Admin approved.
 *
 * @return array{0: User, 1: string}
 */
function guardGapsMcpToken(): array
{
    $admin = ApiFixtures::admin();

    return [$admin, ApiFixtures::mcpToken($admin)];
}

/**
 * Runs the callback as the system, so the partner scope never hides a row the test wants to inspect.
 *
 * @template TReturn
 *
 * @param  Closure(): TReturn  $callback
 * @return TReturn
 */
function guardGapsMcpSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

function guardGapsMcpArticleCount(): int
{
    return guardGapsMcpSystem(static fn (): int => KnowledgeArticle::query()->withTrashed()->count());
}

/**
 * The arguments of a valid create_incident call; the given ones win.
 *
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function guardGapsMcpIncident(array $changes = []): array
{
    return [
        'title' => 'Ukázkový výpadek služby',
        'body' => "Krátký popis ukázkového výpadku.\n",
        'occurred_at' => '2026-11-30T21:15:00+01:00',
        'occurred_timezone' => 'Europe/Prague',
        'severity' => 'sev2',
        'incident_status' => 'open',
        'affected_system' => 'Ukázkový systém',
        ...$changes,
    ];
}

/**
 * The number of an incident reference such as INC-0007.
 */
function guardGapsMcpNumber(mixed $reference): int
{
    preg_match('/^INC-(\d{4,})$/', (string) $reference, $matches);

    return (int) ($matches[1] ?? 0);
}

/**
 * The names of every knowledge tag, sorted.
 *
 * @return list<string>
 */
function guardGapsMcpTagNames(): array
{
    return guardGapsMcpSystem(static function (): array {
        $names = Tag::query()->where('type', TagType::Knowledge->value)->get()->map(static fn (Tag $tag): string => (string) $tag->name)->all();
        sort($names);

        return array_values($names);
    });
}

/**
 * The stored article row.
 */
function guardGapsMcpStored(string $id): KnowledgeArticle
{
    return guardGapsMcpSystem(static fn (): KnowledgeArticle => KnowledgeArticle::query()->withTrashed()->findOrFail($id));
}

it('refuses create_incident with a secret in the affected system and consumes no number', function (): void {
    [, $token] = guardGapsMcpToken();
    $secret = SecretFixtures::awsAccessKey();

    $first = McpHttp::structured(McpHttp::call($token, 'create_incident', guardGapsMcpIncident()));
    $refused = McpHttp::call($token, 'create_incident', guardGapsMcpIncident(['affected_system' => 'Example system '.$secret]));

    expect(McpHttp::isError($refused))->toBeTrue()
        ->and(McpHttp::errorText($refused))->toContain('affected_system')
        ->and(McpHttp::errorText($refused))->toContain(__('knowledge.guard.rules.aws_access_key'))
        ->and(guardGapsMcpArticleCount())->toBe(1);

    foreach (SecretFixtures::needles($secret) as $needle) {
        expect($refused->getContent())->not->toContain($needle);
    }

    $second = McpHttp::structured(McpHttp::call($token, 'create_incident', guardGapsMcpIncident()));

    expect(guardGapsMcpNumber($first['incident']))->toBeGreaterThan(0)
        ->and(guardGapsMcpNumber($second['incident']))->toBe(guardGapsMcpNumber($first['incident']) + 1);
});

it('refuses create_incident with an Ambiguous affected system, because MCP never acknowledges', function (): void {
    [, $token] = guardGapsMcpToken();
    $secret = SecretFixtures::passwordAssignment();

    $refused = McpHttp::call($token, 'create_incident', guardGapsMcpIncident(['affected_system' => 'Example system '.$secret]));

    expect(McpHttp::isError($refused))->toBeTrue()
        ->and(McpHttp::errorText($refused))->toContain(__('knowledge.guard.rules.password_assignment'))
        ->and(guardGapsMcpArticleCount())->toBe(0);

    foreach (SecretFixtures::needles($secret) as $needle) {
        expect($refused->getContent())->not->toContain($needle);
    }
});

it('refuses create_tag with a secret-shaped name and stores no tag', function (): void {
    [, $token] = guardGapsMcpToken();
    $secret = SecretFixtures::awsAccessKey();

    $refused = McpHttp::call($token, 'create_tag', ['name' => $secret]);

    expect(McpHttp::isError($refused))->toBeTrue()
        ->and(McpHttp::errorText($refused))->toContain(__('knowledge.guard.rules.aws_access_key'))
        ->and(guardGapsMcpTagNames())->toBe([]);

    foreach (SecretFixtures::needles($secret) as $needle) {
        expect($refused->getContent())->not->toContain($needle);
    }
});

it('refuses create_article with a secret-shaped new tag and stores neither the article nor a tag', function (): void {
    [, $token] = guardGapsMcpToken();
    $secret = SecretFixtures::githubToken();

    $refused = McpHttp::call($token, 'create_article', [
        'title' => 'Ukázkový článek se štítkem',
        'body' => 'Řádek jedna.',
        'tags' => ['Example ops', $secret],
    ]);

    expect(McpHttp::isError($refused))->toBeTrue()
        ->and(McpHttp::errorText($refused))->toContain(__('knowledge.guard.rules.github_token'))
        ->and(guardGapsMcpArticleCount())->toBe(0)
        ->and(guardGapsMcpTagNames())->toBe([]);

    foreach (SecretFixtures::needles($secret) as $needle) {
        expect($refused->getContent())->not->toContain($needle);
    }
});

it('refuses update_article that adds an Ambiguous new tag and keeps the article as it was', function (): void {
    [, $token] = guardGapsMcpToken();
    $article = KnowledgeFixtures::taggedArticle(['Example ops']);
    $stored = guardGapsMcpStored((string) $article->getKey());
    $secret = SecretFixtures::passwordAssignment();

    $refused = McpHttp::call($token, 'update_article', [
        'article_id' => $stored->getKey(),
        'base_version' => $stored->version_no,
        'base_redaction_no' => $stored->redaction_no,
        'tags' => ['Example ops', $secret],
    ]);

    $after = guardGapsMcpStored((string) $article->getKey());

    expect(McpHttp::isError($refused))->toBeTrue()
        ->and(McpHttp::errorText($refused))->toContain(__('knowledge.guard.rules.password_assignment'))
        ->and($after->version_no)->toBe($stored->version_no)
        ->and($after->sensitive)->toBeFalse()
        ->and(guardGapsMcpTagNames())->toBe(['Example ops']);

    foreach (SecretFixtures::needles($secret) as $needle) {
        expect($refused->getContent())->not->toContain($needle);
    }
});

it('refuses update_article with a secret in the affected system and stores neither the version nor the metadata', function (string $secret, string $rule): void {
    [, $token] = guardGapsMcpToken();

    $created = McpHttp::structured(McpHttp::call($token, 'create_incident', guardGapsMcpIncident()));
    $id = (string) $created['article_id'];
    $stored = guardGapsMcpStored($id);

    $refused = McpHttp::call($token, 'update_article', [
        'article_id' => $id,
        'base_version' => $created['version'],
        'base_redaction_no' => $created['redaction_no'],
        'body' => "Doplněný popis ukázkového výpadku.\n",
        'affected_system' => 'Example system '.$secret,
    ]);

    $after = guardGapsMcpStored($id);
    $acknowledged = guardGapsMcpSystem(static fn (): int => Activity::query()->where('subject_id', $id)->where('event', 'secret_acknowledged')->count());

    expect(McpHttp::isError($refused))->toBeTrue()
        ->and(McpHttp::errorText($refused))->toContain(__('knowledge.guard.rules.'.$rule))
        ->and($after->version_no)->toBe($stored->version_no)
        ->and($after->body_md)->toBe($stored->body_md)
        ->and($after->affected_system)->toBe('Ukázkový systém')
        ->and($after->sensitive)->toBeFalse()
        ->and($acknowledged)->toBe(0);

    foreach (SecretFixtures::needles($secret) as $needle) {
        expect($refused->getContent())->not->toContain($needle);
    }
})->with(fn (): array => [
    'a Blocking finding' => [SecretFixtures::awsAccessKey(), 'aws_access_key'],
    'an Ambiguous finding' => [SecretFixtures::passwordAssignment(), 'password_assignment'],
]);
