<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Crm;

use App\Domain\Api\ReferenceResolver;
use App\Domain\Clients\Models\Client;
use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Http\Resources\Api\V1\ClientResource;
use App\Mcp\Support\KokpitTool;
use App\Mcp\Support\ToolErrors;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * get_client (Phase 24, MCP-05, D-21, D-23, D-24, R-24-05-3): one client by its UUID, exactly as the REST lookup returns
 * it. An unknown, malformed or archived reference gets the one not-found text.
 */
#[Name('get_client')]
#[Description('Read one client by its UUID. Returns id and name and nothing else (no contact, address, company number or rates). Returns not found for unknown or archived clients.')]
#[IsReadOnly(true)]
final class GetClientTool extends KokpitTool
{
    public static function requiredAbility(): ApiAbility
    {
        return ApiAbility::CrmRead;
    }

    public static function isWrite(): bool
    {
        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'client' => $schema->string()
                ->format('uuid')
                ->description('The client UUID, as returned by list_clients.')
                ->required(),
        ];
    }

    protected function run(Request $request, User $actor): Response|ResponseFactory
    {
        $reference = $request->validate(['client' => ['required', 'string']])['client'];

        $client = is_string($reference) ? app(ReferenceResolver::class)->selectableClient($reference) : null;

        if (! $client instanceof Client) {
            return ToolErrors::notFound();
        }

        return $this->result(ClientResource::make($client)->resolve());
    }
}
