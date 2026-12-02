<?php

declare(strict_types=1);

namespace App\Domain\Api\Idempotency;

/**
 * Who an Idempotency-Key belongs to: the personal access token of a REST call, or the OAuth connection (client and
 * Admin) of an MCP call. A key is never replayed to another owner.
 */
final readonly class IdempotencyOwner
{
    /**
     * @param  array<string, string>  $columns
     */
    private function __construct(private array $columns) {}

    public static function personalToken(string $tokenId): self
    {
        return new self(['token_id' => $tokenId]);
    }

    /**
     * Bound to the stable pair, not to an access token: the client replaces its access token every hour.
     */
    public static function oauthConnection(string $clientId, string $userId): self
    {
        return new self(['oauth_client_id' => $clientId, 'user_id' => $userId]);
    }

    /**
     * The owner columns of api_idempotency_keys with their values.
     *
     * @return array<string, string>
     */
    public function columns(): array
    {
        return $this->columns;
    }
}
