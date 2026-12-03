<?php

declare(strict_types=1);

namespace App\Mcp\Support;

use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\OAuth\McpConnection;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Throwable;

/**
 * The base of every MCP tool of Kokpit (Phase 24, PD-24-1, D-05, D-20).
 *
 * The tool is the authorisation unit of the one /mcp endpoint, whose route group checks that the OAuth access token
 * carries the scope mcp:use. A tool declares exactly one ability in {@see self::requiredAbility()} and re-checks that
 * the request comes through an OAuth connection that grants it ({@see McpConnection::grants()}):
 *
 * - {@see self::shouldRegister()} hides the tool from the tool list and from call resolution without such a
 *   connection, so the tool does not exist there;
 * - {@see self::handle()} repeats the check before anything runs (defence in depth) and answers a Czech error;
 * - an exception in {@see self::run()} is mapped to a Czech answer by {@see ToolErrors}, never to its own message.
 *
 * A subclass implements {@see self::run()} and never catches an exception itself, unless it re-keys a field error.
 * Tool and parameter descriptions are English, the errors that reach a person are Czech.
 */
abstract class KokpitTool extends Tool
{
    /**
     * The one ability a connection needs to see and call this tool.
     */
    abstract public static function requiredAbility(): ApiAbility;

    /**
     * True for a tool that writes, which counts against the write limit (PD-24-4).
     */
    abstract public static function isWrite(): bool;

    /**
     * Hides the tool from the list and from call resolution unless the connection of an Admin grants its ability.
     */
    public function shouldRegister(Request $request): bool
    {
        return $this->tokenMayUse($request->user());
    }

    final public function handle(Request $request): Response|ResponseFactory
    {
        $actor = $request->user();

        if (! $actor instanceof User || ! $this->tokenMayUse($actor)) {
            return Response::error(__('mcp.errors.ability_missing'));
        }

        try {
            return $this->run($request, $actor);
        } catch (Throwable $e) {
            return ToolErrors::from($e);
        }
    }

    /**
     * The work of the tool for the Admin behind the connection; the ability is already checked.
     */
    abstract protected function run(Request $request, User $actor): Response|ResponseFactory;

    /**
     * An answer with structured content and one text block: the given text, or the data as JSON.
     *
     * @param  array<string, mixed>  $data
     */
    protected function result(array $data, ?string $text = null): ResponseFactory
    {
        $text ??= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return Response::make(Response::text($text))->withStructuredContent($data);
    }

    private function tokenMayUse(mixed $user): bool
    {
        return McpConnection::of($user)?->grants(static::requiredAbility()) === true;
    }
}
