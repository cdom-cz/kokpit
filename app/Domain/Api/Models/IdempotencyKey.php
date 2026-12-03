<?php

declare(strict_types=1);

namespace App\Domain\Api\Models;

use App\Domain\Shared\Auth\NotPartnerScoped;
use App\Domain\Shared\Models\KokpitModel;
use Carbon\CarbonImmutable;

/**
 * The claim of one Idempotency-Key of one owner, and the 2xx answer stored for its replay. The owner is
 * either an API token (token_id) or an OAuth connection of an MCP client (oauth_client_id and user_id);
 * the database allows exactly one of the two.
 *
 * Written only through IdempotencyStore. The row is infrastructure keyed by its owner, never data a
 * Partner could reach.
 *
 * @property string $id
 * @property string|null $token_id
 * @property string|null $oauth_client_id
 * @property string|null $user_id
 * @property string $key
 * @property string $request_hash
 * @property CarbonImmutable $locked_at
 * @property int|null $response_status
 * @property string|null $response_body
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable $expires_at
 */
#[NotPartnerScoped(reason: 'API and MCP infrastructure keyed by token or connection, never a Partner surface')]
final class IdempotencyKey extends KokpitModel
{
    protected $table = 'api_idempotency_keys';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'locked_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'response_status' => 'integer',
        ];
    }
}
