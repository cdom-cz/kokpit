<?php

declare(strict_types=1);

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Shared\Auth\PartnerContext;
use Tests\Support\ApiFixtures;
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
