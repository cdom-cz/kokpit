<?php

declare(strict_types=1);

namespace App\Mcp\Support;

use App\Domain\Api\Idempotency\IdempotencyOutcome;
use App\Domain\Api\Idempotency\IdempotencyStore;
use App\Domain\Api\Models\IdempotencyKey;
use App\Domain\Identity\Models\User;
use App\Http\Middleware\EnsureIdempotency;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
use Throwable;

/**
 * The idempotency key of an MCP create tool (Phase 24, MCP-03, D-12, D-31, PD-24-7): the same store and the same semantics
 * as the Idempotency-Key header of the REST API ({@see EnsureIdempotency}), with the key carried as a tool argument,
 * because a tool call has no header the AI client controls.
 *
 * The key belongs to the access token that sent it, so a result is never replayed to another token. The request hash is
 * taken over the tool name and the validated arguments (keys sorted, the key itself left out): the same key with other
 * arguments is refused. A key whose first call is still running is refused too.
 *
 * What is guaranteed: for a call with a key and a personal access token, the claim is taken in its own statement, and the
 * database writes of the work and the stored result commit together or not at all. A retry with the same key and the same
 * arguments therefore gets the stored result or, when nothing was committed, runs the work as a first call. That holds
 * whether the earlier call threw anywhere in the work (a refusal of the secret guard, a validation error, a failed write,
 * a failure after the Action committed its own inner transaction), died before the commit (its claim is taken over after
 * `kokpit.api.idempotency_stale_lock_seconds`), or was slower than that and was taken over (it cannot store its result, so
 * it rolls back and answers the in-progress refusal). A completed key is never released; a failing release is reported and
 * never replaces the original error.
 *
 * What is not covered: effects of the work outside the database that happen before the commit (the six create tools reach
 * none: no file, mail or network call; the task notifications are queued after the commit, so a rolled-back call sends
 * none); a call without a key; a call without a personal access token, which has nothing to bind the key to (only reachable
 * in tests that sign in through `Sanctum::actingAs`); and the REST middleware, which is unchanged and keeps its own crash
 * window.
 */
final class IdempotentToolCall
{
    /** Printable ASCII without a space, 1 to 255 characters (the pattern of the REST header). */
    private const string KEY_PATTERN = '/\A[\x21-\x7E]{1,255}\z/';

    public function __construct(private readonly IdempotencyStore $store) {}

    /**
     * Runs the work once per key and token and returns its result; a repeated call returns the stored result.
     *
     * @param  array<string, mixed>  $arguments  the validated arguments of the call, with the optional `idempotency_key`
     * @param  Closure(): array<string, mixed>  $work  the write; returns the result array of the tool
     * @return array<string, mixed>
     *
     * @throws ValidationException a key that is malformed, reused for other arguments or still in progress
     */
    public function run(User $actor, string $tool, array $arguments, Closure $work): array
    {
        $key = $arguments['idempotency_key'] ?? null;

        if ($key === null) {
            return $work();
        }

        if (! is_string($key) || preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw ValidationException::withMessages(['idempotency_key' => __('mcp.errors.idempotency_key_invalid')]);
        }

        $tokenId = self::tokenId($actor);

        if ($tokenId === null) {
            return $work();
        }

        $claim = $this->store->claim($tokenId, $key, self::requestHash($tool, $arguments));

        switch ($claim->outcome) {
            case IdempotencyOutcome::Replay:
                /** @var array<string, mixed> */
                return json_decode((string) $claim->row?->response_body, true, 512, JSON_THROW_ON_ERROR);
            case IdempotencyOutcome::Mismatch:
                throw ValidationException::withMessages(['idempotency_key' => __('mcp.errors.idempotency_key_reused')]);
            case IdempotencyOutcome::InProgress:
                throw ValidationException::withMessages(['idempotency_key' => __('mcp.errors.idempotency_in_progress')]);
            case IdempotencyOutcome::Claimed:
                break;
        }

        $row = $claim->row;

        if ($row === null) {
            return $work();
        }

        try {
            return DB::transaction(function () use ($work, $row): array {
                $result = $work();

                $stored = $this->store->complete($row, 200, json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

                if (! $stored) {
                    // The claim was taken over while this call was running: the call that took it is the one in progress.
                    throw ValidationException::withMessages(['idempotency_key' => __('mcp.errors.idempotency_in_progress')]);
                }

                return $result;
            });
        } catch (Throwable $e) {
            // Everything of the work was rolled back, so the corrected retry with the same key is a first call again.
            $this->releaseQuietly($row);

            throw $e;
        }
    }

    /**
     * Gives the claim up; a failure of the release itself is reported and never replaces the original error.
     */
    private function releaseQuietly(IdempotencyKey $row): void
    {
        try {
            $this->store->release($row);
        } catch (Throwable $failure) {
            report($failure);
        }
    }

    /**
     * The hash that binds a key to one call: the tool name and the other arguments, associative keys sorted recursively.
     *
     * @param  array<string, mixed>  $arguments
     */
    public static function requestHash(string $tool, array $arguments): string
    {
        unset($arguments['idempotency_key']);

        return hash('sha256', $tool."\n".json_encode(self::sorted($arguments), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    /**
     * The key of the personal access token the call came with; null for a user without one (a session, a test actor).
     */
    private static function tokenId(mixed $user): ?string
    {
        $token = $user instanceof User ? $user->currentAccessToken() : null;

        return $token instanceof PersonalAccessToken ? (string) $token->getKey() : null;
    }

    /**
     * The value with the keys of every associative array sorted; a list keeps its order, which is part of its meaning.
     */
    private static function sorted(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::sorted(...), $value);
    }
}
