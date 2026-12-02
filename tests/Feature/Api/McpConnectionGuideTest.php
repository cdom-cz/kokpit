<?php

declare(strict_types=1);

use App\Filament\Resources\ApiTokenResource\Pages\ListApiTokens;
use App\Filament\Support\McpConnectionGuideAction;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\Support\Canary;

/*
 * The MCP connection guide of the API token screen (MCP-01): an informational modal behind a header button that tells
 * the Admin how an AI client connects to the /mcp endpoint. Every value is fictional; the URL root is forced to a
 * fictional example.com root, so no host of a real instance can appear.
 */

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $this->admin = Canary::admin();
    $this->actingAs($this->admin);
});

/**
 * Makes the url helper build addresses under the fictional root. The scheme is forced too: the generator otherwise
 * replaces the scheme of a forced root with the scheme of the current request.
 */
function mcpGuideForceRoot(): void
{
    URL::forceRootUrl('https://app.example.com');
    URL::forceScheme('https');
}

it('puts the guide button between the documentation link and the new token button', function (): void {
    $actions = Livewire::test(ListApiTokens::class)->instance()->getCachedHeaderActions();

    expect(array_values(array_map(static fn (Action $action): ?string => $action->getName(), $actions)))
        ->toBe(['docs', 'mcpGuide', 'createToken']);
});

it('shows the button in gray with its Czech label and icon', function (): void {
    $action = Livewire::test(ListApiTokens::class)->instance()->getCachedHeaderActions()[1];

    expect($action->getName())->toBe('mcpGuide')
        ->and($action->getLabel())->toBe('Připojení přes MCP')
        ->and($action->getColor())->toBe('gray')
        ->and($action->getIcon())->toBe(Heroicon::OutlinedCpuChip);
});

it('opens a modal that offers nothing but closing', function (): void {
    $page = Livewire::test(ListApiTokens::class)
        ->mountAction('mcpGuide')
        ->assertActionMounted('mcpGuide');

    $action = $page->instance()->getMountedAction();
    $footer = $action->getVisibleModalFooterActions();

    expect($action->getModalHeading())->toBe('Připojení AI klienta přes MCP')
        ->and(array_keys($footer))->toBe(['cancel'])
        ->and($footer['cancel']->getLabel())->toBe('Zavřít');
});

it('builds the server address from the root of the instance', function (): void {
    mcpGuideForceRoot();

    expect(McpConnectionGuideAction::url())->toBe('https://app.example.com/mcp');
});

it('shows the server address and the transport in the modal', function (): void {
    mcpGuideForceRoot();

    Livewire::test(ListApiTokens::class)
        ->mountAction('mcpGuide')
        ->assertMountedActionModalSee([
            'Adresa serveru',
            McpConnectionGuideAction::url(),
            'Transport HTTP (Streamable HTTP). Server nabízí jen nástroje, žádné zdroje ani prompty.',
        ]);
});

it('points the address at a registered POST endpoint', function (): void {
    $routes = array_filter(
        Route::getRoutes()->getRoutes(),
        static fn ($route): bool => $route->uri() === 'mcp' && in_array('POST', $route->methods(), true),
    );

    expect($routes)->toHaveCount(1);
});
