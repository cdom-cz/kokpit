<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Crm;

use App\Domain\Clients\Models\Client;
use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Http\Resources\Api\V1\ClientResource;
use App\Mcp\Support\KokpitTool;
use App\Mcp\Support\LookupPage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * list_clients (Phase 24, MCP-05, D-21, D-23, R-24-05-3): the clients the REST lookup lists, found by name, a page of
 * twenty at a time, newest first.
 *
 * The base query and the resource are those of GET /api/v1/clients: an archived client is outside the default scope
 * and only the id and the name leave, never a contact, an address, a company number or a rate.
 */
#[Name('list_clients')]
#[Description('List clients, newest first, 20 per page. Each item has id and name and nothing else (no contact, address, company number or rates). Archived clients are not returned. Filter by name (case and diacritics ignored).')]
#[IsReadOnly(true)]
final class ListClientsTool extends KokpitTool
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
            'name' => $schema->string()
                ->description('Only clients whose name contains this text, ignoring case and diacritics.'),
            'page' => $schema->integer()
                ->min(1)
                ->description('The page number, starting at 1. Default 1.'),
        ];
    }

    protected function run(Request $request, User $actor): Response|ResponseFactory
    {
        $input = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = Client::query();

        LookupPage::nameFilter($query, 'clients.name', LookupPage::text($input, 'name'));

        return $this->result(LookupPage::of(
            $query,
            'clients',
            LookupPage::pageNumber($input),
            static fn (Client $client): array => ClientResource::make($client)->resolve(),
        ));
    }
}
