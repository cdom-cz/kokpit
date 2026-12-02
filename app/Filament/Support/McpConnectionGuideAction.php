<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;

/**
 * The header button of the API token screen that explains how an AI client connects to the MCP server.
 *
 * The modal is informational: it has the close button only, no submit and no state to save. Every statement it shows
 * is backed by code: the endpoint and its ability gate (routes/ai.php), who may sign in and the named limiters
 * (App\Providers\ApiServiceProvider), which limiter a request consumes (App\Http\Middleware\ThrottleMcpCalls) and
 * what the server offers (App\Mcp\Servers\KokpitServer). The server address comes from the url helper at runtime,
 * so no host is ever stored in the repository.
 */
final class McpConnectionGuideAction
{
    /**
     * The address of the MCP endpoint of this instance.
     */
    public static function url(): string
    {
        return url('mcp');
    }

    public static function make(): Action
    {
        return Action::make('mcpGuide')
            ->label(__('kokpit.api_tokens.actions.mcp_guide'))
            ->icon(Heroicon::OutlinedCpuChip)
            ->color('gray')
            ->modalHeading(__('kokpit.api_tokens.mcp_guide.heading'))
            ->modalDescription(__('kokpit.api_tokens.mcp_guide.description'))
            ->modalWidth(Width::ThreeExtraLarge)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('kokpit.api_tokens.mcp_guide.close'))
            ->schema([
                self::serverSection(),
            ]);
    }

    private static function serverSection(): Section
    {
        return Section::make(__('kokpit.api_tokens.mcp_guide.server.heading'))
            ->schema([
                TextEntry::make('mcp_url')
                    ->label(__('kokpit.api_tokens.mcp_guide.server.url'))
                    ->state(static fn (): string => self::url())
                    ->fontFamily(FontFamily::Mono)
                    ->copyable()
                    ->copyMessage(__('kokpit.api_tokens.mcp_guide.server.copied'))
                    ->extraAttributes(['style' => 'overflow-wrap: anywhere;']),
                Text::make(__('kokpit.api_tokens.mcp_guide.server.transport'))
                    ->color('gray'),
            ]);
    }
}
