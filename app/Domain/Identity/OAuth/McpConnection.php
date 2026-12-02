<?php

declare(strict_types=1);

namespace App\Domain\Identity\OAuth;

use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\AccessToken;

/**
 * The OAuth connection of the user of an /mcp request: which client acts for which Admin, with which access token.
 *
 * This is the one place that reads Passport's access token of the request user. A connection is the stable pair of
 * client and user; the access token behind it is replaced every time the client refreshes, so anything that must
 * survive a refresh (limits, idempotency keys, the audit trail) is bound to the pair.
 *
 * Only a bearer access token counts. Passport's TransientToken (its cookie path, which can() every scope) is never a
 * connection.
 */
final readonly class McpConnection
{
    private function __construct(
        public string $clientId,
        public string $userId,
        public string $accessTokenId,
        private bool $hasMcpScope,
    ) {}

    public static function of(mixed $user): ?self
    {
        if (! $user instanceof User) {
            return null;
        }

        // Sanctum's trait declares its own token type; during an /mcp request Passport put its token there.
        /** @var mixed $token */
        $token = $user->currentAccessToken();

        if (! $token instanceof AccessToken) {
            return null;
        }

        // The claims of the validated token, read from its attributes: a property access on AccessToken would fall
        // back to a database lookup for a missing one.
        $claims = $token->toArray();
        $clientId = $claims['oauth_client_id'] ?? null;
        $userId = $claims['oauth_user_id'] ?? null;
        $accessTokenId = $claims['oauth_access_token_id'] ?? null;

        if (! is_string($clientId) || $clientId === '' || ! is_string($accessTokenId) || $accessTokenId === '' || $userId !== $user->id) {
            return null;
        }

        return new self($clientId, $user->id, $accessTokenId, $token->can(Registrar::OAUTH_SCOPE));
    }

    /**
     * An approved connection holds all the MCP abilities, through the one scope mcp:use; there is no per-ability consent.
     */
    public function grants(ApiAbility $ability): bool
    {
        return $this->hasMcpScope && in_array($ability, ApiAbility::mcp(), true);
    }

    /**
     * The rate limit bucket of the connection.
     */
    public function bucketKey(): string
    {
        return 'mcp:'.$this->clientId.':'.$this->userId;
    }
}
