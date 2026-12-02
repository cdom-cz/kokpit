<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\Identity\ApiAbility;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Actions;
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
    /** The name under which a client registers this server. */
    private const string CLIENT_NAME = 'kokpit';

    /** What stands in the command where the Admin types the token; the guide never holds a real one. */
    private const string PLACEHOLDER = 'VAS_TOKEN';

    /** The environment variable the .mcp.json config reads the token from. */
    private const string VARIABLE = 'KOKPIT_MCP_TOKEN';

    /**
     * The font of the snippet textareas, set inline because the panel's compiled stylesheet has no monospace utility
     * for inputs; the inline styles carry no colour.
     */
    private const string MONOSPACE = 'font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;';

    /**
     * The address of the MCP endpoint of this instance.
     */
    public static function url(): string
    {
        return url('mcp');
    }

    /**
     * The command that registers the server in Claude Code, with a placeholder in place of the token.
     */
    public static function cliSnippet(): string
    {
        return 'claude mcp add --transport http '.self::CLIENT_NAME.' '.self::url()
            .' --header "Authorization: Bearer '.self::PLACEHOLDER.'"';
    }

    /**
     * The content of a .mcp.json file; the token comes from an environment variable, so the file holds none.
     */
    public static function jsonSnippet(): string
    {
        return json_encode([
            'mcpServers' => [
                self::CLIENT_NAME => [
                    'type' => 'http',
                    'url' => self::url(),
                    'headers' => ['Authorization' => 'Bearer ${'.self::VARIABLE.'}'],
                ],
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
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
            ->fillForm(static fn (): array => [
                'mcp_cli' => self::cliSnippet(),
                'mcp_json' => self::jsonSnippet(),
            ])
            ->schema([
                self::serverSection(),
                self::accessSection(),
                self::cliSection(),
                self::jsonSection(),
                self::limitsSection(),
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

    /**
     * Who may connect: the bearer header, the active Admin, the abilities of the endpoint and the tool filtering.
     */
    private static function accessSection(): Section
    {
        $abilities = array_map(static function (ApiAbility $ability): TextEntry {
            $key = str_replace(':', '_', $ability->value);

            return TextEntry::make('mcp_ability_'.$key)
                ->label($ability->getLabel())
                ->state(static fn (): string => __('kokpit.api_tokens.ability_descriptions.'.$key));
        }, ApiAbility::mcp());

        return Section::make(__('kokpit.api_tokens.mcp_guide.access.heading'))
            ->schema([
                Text::make(__('kokpit.api_tokens.mcp_guide.access.bearer')),
                Text::make(__('kokpit.api_tokens.mcp_guide.access.who')),
                ...$abilities,
                Text::make(__('kokpit.api_tokens.mcp_guide.access.tools'))
                    ->color('gray'),
            ]);
    }

    /*
     * One section per snippet: the copy script walks up from the clicked button to the first ancestor that holds a
     * marked textarea, so each button must sit in the section of its own textarea, never in the modal footer.
     */

    private static function cliSection(): Section
    {
        return Section::make(__('kokpit.api_tokens.mcp_guide.cli.heading'))
            ->schema([
                Text::make(__('kokpit.api_tokens.mcp_guide.cli.help', ['placeholder' => self::PLACEHOLDER]))
                    ->color('gray'),
                Textarea::make('mcp_cli')
                    ->label(__('kokpit.api_tokens.mcp_guide.cli.label'))
                    ->readOnly()
                    ->dehydrated(false)
                    ->rows(3)
                    ->extraInputAttributes([
                        'style' => self::MONOSPACE.' white-space: pre-wrap; overflow-wrap: anywhere;',
                        'x-on:focus' => '$el.select()',
                        'x-on:click' => '$el.select()',
                        'data-kokpit-mcp-snippet' => 'cli',
                        ...CopyToClipboardAction::sourceAttributes(),
                    ]),
                Actions::make([
                    CopyToClipboardAction::make('copyMcpCli', __('kokpit.api_tokens.mcp_guide.cli.copy'), __('kokpit.api_tokens.mcp_guide.cli.copied'), 'gray'),
                ]),
            ]);
    }

    private static function jsonSection(): Section
    {
        return Section::make(__('kokpit.api_tokens.mcp_guide.json.heading'))
            ->schema([
                Text::make(__('kokpit.api_tokens.mcp_guide.json.help', ['variable' => self::VARIABLE]))
                    ->color('gray'),
                Textarea::make('mcp_json')
                    ->label(__('kokpit.api_tokens.mcp_guide.json.label'))
                    ->readOnly()
                    ->dehydrated(false)
                    ->rows(static fn (): int => substr_count(self::jsonSnippet(), "\n") + 1)
                    ->extraInputAttributes([
                        'style' => self::MONOSPACE.' white-space: pre; overflow-x: auto;',
                        'x-on:focus' => '$el.select()',
                        'x-on:click' => '$el.select()',
                        'data-kokpit-mcp-snippet' => 'json',
                        ...CopyToClipboardAction::sourceAttributes(),
                    ]),
                Actions::make([
                    CopyToClipboardAction::make('copyMcpJson', __('kokpit.api_tokens.mcp_guide.json.copy'), __('kokpit.api_tokens.mcp_guide.json.copied'), 'gray'),
                ]),
            ]);
    }

    /**
     * The limits and the error answers. The numbers are read at render time from the keys the api-read and api-write
     * limiters use.
     */
    private static function limitsSection(): Section
    {
        return Section::make(__('kokpit.api_tokens.mcp_guide.limits.heading'))
            ->schema([
                Text::make(static fn (): string => __('kokpit.api_tokens.mcp_guide.limits.body', [
                    'read' => (int) config('kokpit.api.rate_limit.read'),
                    'write' => (int) config('kokpit.api.rate_limit.write'),
                ])),
                Text::make(__('kokpit.api_tokens.mcp_guide.limits.unauthorized'))
                    ->color('gray'),
                Text::make(__('kokpit.api_tokens.mcp_guide.limits.forbidden'))
                    ->color('gray'),
                Text::make(__('kokpit.api_tokens.mcp_guide.limits.rate_limited'))
                    ->color('gray'),
                Text::make(__('kokpit.api_tokens.mcp_guide.limits.tools'))
                    ->color('gray'),
            ]);
    }
}
