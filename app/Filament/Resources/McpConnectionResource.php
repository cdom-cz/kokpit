<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Domain\Identity\Actions\RevokeMcpConnection;
use App\Domain\Identity\Models\OAuthClient;
use App\Domain\Identity\Models\User;
use App\Domain\Shared\Auth\AccessRule;
use App\Domain\Shared\Auth\Audience;
use App\Filament\Concerns\EnforcesResourceAccessRule;
use App\Filament\Resources\McpConnectionResource\Pages\ListMcpConnections;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The AI clients connected to the signed-in Admin over MCP, with the one action to disconnect one.
 *
 * A list page only: a connection is made by the client itself and approved on the consent screen. A client is listed
 * while it holds a not revoked access token of the signed-in Admin (also an expired one: its refresh token may still
 * renew it). "Connected" is the last approval of the client, "last renewed" the newest of those tokens. The client name
 * and the redirect host were chosen by the client and are rendered as plain text.
 */
#[AccessRule(Audience::AdminOnly, reason: 'A connected MCP client reads and writes clients, projects, tasks and knowledge; only the Admin manages connections.')]
final class McpConnectionResource extends Resource
{
    use EnforcesResourceAccessRule;

    protected static ?string $model = OAuthClient::class;

    protected static ?string $slug = 'mcp-connections';

    protected static ?int $navigationSort = 93;

    public static function getNavigationLabel(): string
    {
        return __('kokpit.mcp_connections.navigation_label');
    }

    public static function getNavigationGroup(): string
    {
        return __('kokpit.api_tokens.navigation_group');
    }

    public static function getNavigationIcon(): Heroicon
    {
        return Heroicon::OutlinedCpuChip;
    }

    public static function getModelLabel(): string
    {
        return __('kokpit.mcp_connections.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('kokpit.mcp_connections.plural_model_label');
    }

    /**
     * A client registers itself; there is nothing to create here.
     */
    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * Only the clients of the signed-in Admin, so another Admin's connection cannot be reached by a forged record key.
     */
    public static function getEloquentQuery(): Builder
    {
        $own = static fn (Builder $query): Builder => $query->where('user_id', auth()->id())->where('revoked', false);

        return parent::getEloquentQuery()
            ->whereHas('tokens', $own)
            ->withMax(['tokens as last_refreshed_at' => $own], 'created_at');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('kokpit.mcp_connections.columns.name'))
                    ->weight('semibold')
                    ->extraAttributes(['style' => 'overflow-wrap: anywhere;']),
                TextColumn::make('redirect_hosts')
                    ->label(__('kokpit.mcp_connections.columns.redirect_hosts'))
                    ->state(static fn (OAuthClient $record): string => self::redirectHosts($record))
                    ->extraAttributes(['style' => 'overflow-wrap: anywhere;']),
                TextColumn::make('approved_at')
                    ->label(__('kokpit.mcp_connections.columns.connected_at'))
                    ->dateTime('j. n. Y H:i')
                    ->sortable(),
                TextColumn::make('last_refreshed_at')
                    ->label(__('kokpit.mcp_connections.columns.last_refreshed_at'))
                    ->dateTime('j. n. Y H:i'),
            ])
            ->defaultSort('created_at', 'desc')
            ->defaultPaginationPageOption(25)
            ->paginated([25])
            ->recordActions([
                self::revokeAction(),
            ])
            ->emptyStateIcon(Heroicon::OutlinedCpuChip)
            ->emptyStateHeading(__('kokpit.mcp_connections.empty.heading'))
            ->emptyStateDescription(__('kokpit.mcp_connections.empty.description'));
    }

    /**
     * The hosts the client may be redirected to; a URI without a host is shown whole.
     */
    private static function redirectHosts(OAuthClient $client): string
    {
        $hosts = array_map(
            static fn (mixed $uri): string => (string) (parse_url((string) $uri, PHP_URL_HOST) ?: $uri),
            $client->redirect_uris,
        );

        return implode(', ', array_unique($hosts));
    }

    private static function revokeAction(): Action
    {
        return Action::make('revoke')
            ->label(__('kokpit.mcp_connections.actions.revoke'))
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->button()
            ->requiresConfirmation()
            ->modalHeading(__('kokpit.mcp_connections.revoke.heading'))
            ->modalDescription(static fn (OAuthClient $record): string => __('kokpit.mcp_connections.revoke.body', ['name' => $record->name]))
            ->modalSubmitActionLabel(__('kokpit.mcp_connections.revoke.submit'))
            ->modalCancelActionLabel(__('kokpit.mcp_connections.revoke.cancel'))
            ->extraModalWindowAttributes(['style' => 'overflow-wrap: anywhere;'])
            ->action(static function (OAuthClient $record): void {
                abort_unless(self::canAccess(), 403);

                $actor = auth()->user();
                assert($actor instanceof User);

                $revoked = app(RevokeMcpConnection::class)->handle($actor, (string) $record->getKey());

                $notification = Notification::make();

                if ($revoked) {
                    $notification->success()->title(__('kokpit.mcp_connections.toasts.revoked'))->send();

                    return;
                }

                $notification->info()->title(__('kokpit.mcp_connections.toasts.already_gone'))->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMcpConnections::route('/'),
        ];
    }
}
