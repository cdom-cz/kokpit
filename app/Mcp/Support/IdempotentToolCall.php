<?php

declare(strict_types=1);

namespace App\Mcp\Support;

use App\Domain\Api\Idempotency\IdempotencyOutcome;
use App\Domain\Api\Idempotency\IdempotencyOwner;
use App\Domain\Api\Idempotency\IdempotencyStore;
use App\Domain\Api\Models\IdempotencyKey;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\OAuth\McpConnection;
use App\Http\Middleware\EnsureIdempotency;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The idempotency key of an MCP create tool (Phase 24, MCP-03, D-12, D-31, PD-24-7): the same store and the same semantics
 * as the Idempotency-Key header of the REST API ({@see EnsureIdempotency}), with the key carried as a tool argument,
 * because a tool call has no header the AI client controls.
 *
 * The key belongs to the OAuth connection that sent it (client and Admin), so a result is never replayed to another
 * client or another Admin. It is deliberately not bound to the access token: the client replaces that every hour, and a
 * retry across a refresh must replay the first result, never create a second row. The request hash is
 * taken over the tool name and the validated arguments (keys sorted, the key itself left out): the same key with other
 * arguments is refused. A key whose first call is still running is refused too.
 *
 * What is guaranteed: for a call with a key through an OAuth connection, the claim is taken in its own statement, and the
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
 * none); a call without a key; a call without an OAuth connection, which has nothing to bind the key to (not reachable
 * through /mcp, only by calling this class directly); and the REST middleware, which keeps its own crash window.
 */
final class IdempotentToolCall
{
    /** Printable ASCII without a space, 1 to 255 characters (the pattern of the REST header). */
    private const string KEY_PATTERN = '/\A[\x21-\x7E]{1,255}\z/';

    public function __construct(private readonly IdempotencyStore $store) {}

    /**
     * Runs the work once per key and connection and returns its result; a repeated call returns the stored result.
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

        $connection = McpConnection::of($actor);

        if ($connection === null) {
            return $work();
        }

        $owner = IdempotencyOwner::oauthConnection($connection->clientId, $connection->userId);
        $claim = $this->store->claim($owner, $key, self::requestHash($tool, $arguments));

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
