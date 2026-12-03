<?php

declare(strict_types=1);

namespace App\Filament\Resources\McpConnectionResource\Pages;

use App\Filament\Resources\McpConnectionResource;
use App\Filament\Support\McpConnectionGuideAction;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

/**
 * The list of connected MCP clients, with the connection guide as its header action.
 */
final class ListMcpConnections extends ListRecords
{
    protected static string $resource = McpConnectionResource::class;

    public function getTitle(): string
    {
        return __('kokpit.mcp_connections.title');
    }

    public function getSubheading(): string
    {
        return __('kokpit.mcp_connections.subheading');
    }

    /**
     * @return list<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            $this->mcpGuideAction(),
        ];
    }

    public function mcpGuideAction(): Action
    {
        return McpConnectionGuideAction::make();
    }
}
