<?php

declare(strict_types=1);

use App\Domain\Identity\ApiAbility;
use App\Filament\Resources\ApiTokenResource\Pages\ListApiTokens;
use App\Filament\Support\McpConnectionGuideAction;
use Dom\HTMLDocument;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\Support\ApiFixtures;
use Tests\Support\Canary;
use Tests\Support\ClickHandlerHtml;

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

/*
 * The two snippets: the Claude Code command and the .mcp.json config, each with its own copy button.
 */

/**
 * The copy buttons of the modal as a browser would see them, with the snippet each one would copy: the textarea found
 * by the same upward walk as findSource() in resources/js/kokpit-clipboard.js.
 *
 * @return list<array{value: string, attributes: list<string>, label: string, snippet: ?string}>
 */
function mcpGuideCopyButtons(string $html): array
{
    $dom = HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR, 'UTF-8');
    $buttons = [];

    foreach ($dom->querySelectorAll('button') as $button) {
        $value = $button->getAttribute('x-on:click');

        if ($value === null || ! str_contains($value, 'kokpitCopyText')) {
            continue;
        }

        $names = [];

        foreach ($button->attributes as $attribute) {
            $names[] = $attribute->name;
        }

        $source = null;

        for ($node = $button; $node !== null && $source === null; $node = $node->parentElement) {
            $source = $node->querySelector('[data-kokpit-copy-source]');
        }

        $buttons[] = [
            'value' => $value,
            'attributes' => $names,
            'label' => trim((string) $button->textContent),
            'snippet' => $source?->getAttribute('data-kokpit-mcp-snippet'),
        ];
    }

    return $buttons;
}

it('builds the Claude Code command with the instance address and a placeholder token', function (): void {
    mcpGuideForceRoot();

    expect(McpConnectionGuideAction::cliSnippet())
        ->toBe('claude mcp add --transport http kokpit https://app.example.com/mcp --header "Authorization: Bearer VAS_TOKEN"');
});

it('builds a .mcp.json config that reads the token from an environment variable', function (): void {
    mcpGuideForceRoot();

    expect(json_decode(McpConnectionGuideAction::jsonSnippet(), true, 512, JSON_THROW_ON_ERROR))->toBe([
        'mcpServers' => [
            'kokpit' => [
                'type' => 'http',
                'url' => 'https://app.example.com/mcp',
                'headers' => ['Authorization' => 'Bearer ${KOKPIT_MCP_TOKEN}'],
            ],
        ],
    ]);
});

it('prints readable snippets that carry no token', function (): void {
    mcpGuideForceRoot();

    expect(McpConnectionGuideAction::jsonSnippet())
        ->toContain("\n")
        ->toContain('/mcp')
        ->not->toContain('\/mcp')
        // A Sanctum plain token always has a "|" between its id and its secret.
        ->not->toContain('|')
        ->and(McpConnectionGuideAction::cliSnippet())->not->toContain('|');
});

it('fills both snippets into the modal and keeps it close-only', function (): void {
    mcpGuideForceRoot();

    $page = Livewire::test(ListApiTokens::class)
        ->mountAction('mcpGuide')
        ->assertSchemaStateSet([
            'mcp_cli' => McpConnectionGuideAction::cliSnippet(),
            'mcp_json' => McpConnectionGuideAction::jsonSnippet(),
        ])
        ->assertMountedActionModalSee([
            'Claude Code (příkazová řádka)',
            'Konfigurace JSON',
            __('kokpit.api_tokens.mcp_guide.cli.help', ['placeholder' => 'VAS_TOKEN']),
            __('kokpit.api_tokens.mcp_guide.json.help', ['variable' => 'KOKPIT_MCP_TOKEN']),
        ]);

    expect(array_keys($page->instance()->getMountedAction()->getVisibleModalFooterActions()))->toBe(['cancel']);
});

it('gives each snippet a copy button that copies that snippet and no other', function (): void {
    $page = Livewire::test(ListApiTokens::class)->mountAction('mcpGuide');

    $buttons = mcpGuideCopyButtons($page->getMountedActionModalHtml());

    expect($buttons)->toHaveCount(2)
        ->and(array_column($buttons, 'snippet', 'label'))->toBe([
            'Zkopírovat příkaz' => 'cli',
            'Zkopírovat konfiguraci' => 'json',
        ]);

    foreach ($buttons as $button) {
        expect(ClickHandlerHtml::problems(['value' => $button['value'], 'attributes' => $button['attributes']]))->toBe([]);
    }
});

it('never shows the secret of an existing token', function (): void {
    $plain = $this->admin->createToken('Example MCP client', ['knowledge:read'])->plainTextToken;
    $secret = explode('|', $plain)[1];

    $page = Livewire::test(ListApiTokens::class)->mountAction('mcpGuide');

    expect($page->getMountedActionModalHtml())->not->toContain($secret);
});

/*
 * The facts of the modal: who may connect, with which abilities, the limits and the error answers.
 */

/**
 * The abilities the ability gate of the registered POST /mcp route names, sorted.
 *
 * @return list<string>
 */
function mcpGuideRouteAbilities(): array
{
    $route = collect(Route::getRoutes()->getRoutes())
        ->sole(static fn ($route): bool => $route->uri() === 'mcp' && in_array('POST', $route->methods(), true));

    $gates = array_values(array_filter(
        $route->gatherMiddleware(),
        static fn ($middleware): bool => is_string($middleware) && str_starts_with($middleware, 'ability:'),
    ));

    expect($gates)->toHaveCount(1);

    $abilities = explode(',', substr($gates[0], strlen('ability:')));
    sort($abilities);

    return $abilities;
}

it('names the four MCP abilities in declaration order', function (): void {
    expect(ApiAbility::mcp())->toBe([
        ApiAbility::KnowledgeRead,
        ApiAbility::KnowledgeWrite,
        ApiAbility::CrmRead,
        ApiAbility::CrmWrite,
    ]);
});

it('keeps the MCP abilities equal to the ability gate of the endpoint', function (): void {
    $values = array_map(static fn (ApiAbility $ability): string => $ability->value, ApiAbility::mcp());
    sort($values);

    expect($values)->toBe(mcpGuideRouteAbilities());
});

it('lists each MCP ability with its label and description and no other ability', function (): void {
    $expected = [];

    foreach (ApiAbility::mcp() as $ability) {
        $expected[] = $ability->getLabel();
        $expected[] = __('kokpit.api_tokens.ability_descriptions.'.str_replace(':', '_', $ability->value));
    }

    expect($expected)->toContain('Čtení znalostí', 'Zápis znalostí', 'Čtení klientů, projektů a úkolů', 'Zápis úkolů');

    Livewire::test(ListApiTokens::class)
        ->mountAction('mcpGuide')
        ->assertMountedActionModalSee($expected)
        ->assertMountedActionModalDontSee(['Čtení času', 'Zápis času', 'Čtení financí', 'Zápis financí', 'Čtení kontaktů']);
});

it('states how a client signs in and what it gets', function (): void {
    Livewire::test(ListApiTokens::class)
        ->mountAction('mcpGuide')
        ->assertMountedActionModalSee([
            'Klient posílá API token v hlavičce Authorization jako Bearer token. Přihlášení přes OAuth server nenabízí, klient proto musí umět poslat vlastní hlavičku.',
            'Připojit se lze jen tokenem aktivního administrátora, který má alespoň jedno z těchto oprávnění. Token vytvoříte tlačítkem Nový API token.',
            'Klient uvidí a smí volat jen nástroje oprávnění, která token má. Citlivé a archivované články znalostí přes MCP dostupné nejsou.',
        ]);
});

it('states the limits the instance is configured with', function (): void {
    config()->set('kokpit.api.rate_limit.read', 117);
    config()->set('kokpit.api.rate_limit.write', 59);

    $limits = __('kokpit.api_tokens.mcp_guide.limits.body', ['read' => 117, 'write' => 59]);

    expect($limits)->toContain('117', '59');

    Livewire::test(ListApiTokens::class)
        ->mountAction('mcpGuide')
        ->assertMountedActionModalSee($limits);
});

it('states the error answers of the endpoint', function (): void {
    Livewire::test(ListApiTokens::class)
        ->mountAction('mcpGuide')
        ->assertMountedActionModalSee([
            '401: token chybí, je neplatný, vypršel nebo byl zneplatněn, případně nepatří aktivnímu administrátorovi.',
            '403: token nemá žádné z oprávnění pro MCP.',
            '429: limit je vyčerpaný; hlavička Retry-After uvádí, za kolik sekund to lze zkusit znovu.',
            'Chyby jednotlivých nástrojů vrací server česky v odpovědi nástroje.',
        ]);
});

it('refuses to open the guide for a Partner', function (): void {
    $partner = Canary::partnerFor(ApiFixtures::client()->id);

    // The page was mounted while the Admin was signed in; the guide is asked for as a Partner.
    $this->actingAs($this->admin);
    $page = Livewire::test(ListApiTokens::class);
    $this->actingAs($partner);

    $page->call('mountAction', 'mcpGuide')->assertForbidden();
});
