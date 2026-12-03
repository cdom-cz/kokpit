<?php

declare(strict_types=1);

namespace App\Domain\Identity\Auth;

use App\Domain\Identity\Models\User;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * The user provider of the `mcp` guard: only an active Admin exists for it.
 *
 * It is the single choke point of the guard, as Sanctum::authenticateAccessTokensUsing is for the REST API: a Partner,
 * a user without a role and a deactivated Admin get 401 on every request, even with a valid access token.
 */
final class ActiveAdminUserProvider extends EloquentUserProvider
{
    public function retrieveById(mixed $identifier): ?User
    {
        return $this->onlyActiveAdmin(parent::retrieveById($identifier));
    }

    public function retrieveByToken(mixed $identifier, #[\SensitiveParameter] $token): ?User
    {
        return $this->onlyActiveAdmin(parent::retrieveByToken($identifier, $token));
    }

    /**
     * @param  array<array-key, mixed>  $credentials
     */
    public function retrieveByCredentials(#[\SensitiveParameter] array $credentials): ?User
    {
        return $this->onlyActiveAdmin(parent::retrieveByCredentials($credentials));
    }

    private function onlyActiveAdmin(?Authenticatable $user): ?User
    {
        return $user instanceof User && $user->isActiveAdmin() ? $user : null;
    }
}
