<?php

declare(strict_types=1);

use App\Domain\Identity\ApiAbility;
use App\Filament\Resources\ApiTokenResource\Pages\ListApiTokens;
use App\Filament\Resources\McpConnectionResource\Pages\ListMcpConnections;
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
 * The MCP connection guide of the API token and MCP connections screens (MCP-01): an informational modal behind a header
 * button that tells the Admin how an AI client connects to the /mcp endpoint through OAuth. Every value is fictional; the URL root is forced to a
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

it('builds the Claude Code command with the instance address and nothing else', function (): void {
    mcpGuideForceRoot();

    expect(McpConnectionGuideAction::cliSnippet())
        ->toBe('claude mcp add --transport http kokpit https://app.example.com/mcp');
});

it('builds a .mcp.json config of the address alone, without a header', function (): void {
    mcpGuideForceRoot();

    expect(json_decode(McpConnectionGuideAction::jsonSnippet(), true, 512, JSON_THROW_ON_ERROR))->toBe([
        'mcpServers' => [
            'kokpit' => [
                'type' => 'http',
                'url' => 'https://app.example.com/mcp',
            ],
        ],
    ]);
});

it('prints readable snippets that carry no token and no placeholder', function (): void {
    mcpGuideForceRoot();

    expect(McpConnectionGuideAction::jsonSnippet())
        ->toContain("\n")
        ->toContain('/mcp')
        ->not->toContain('\/mcp')
        ->not->toContain('headers')
        ->not->toContain('${')
        // A Sanctum plain token always has a "|" between its id and its secret.
        ->not->toContain('|')
        ->and(McpConnectionGuideAction::cliSnippet())->not->toContain('|')->not->toContain('--header');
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
            __('kokpit.api_tokens.mcp_guide.cli.help'),
            __('kokpit.api_tokens.mcp_guide.json.help'),
        ]);

    expect(array_keys($page->instance()->getMountedAction()->getVisibleModalFooterActions()))->toBe(['cancel']);
});

it('words nothing in the whole modal as a token header', function (): void {
    $html = Livewire::test(ListApiTokens::class)->mountAction('mcpGuide')->getMountedActionModalHtml();

    expect($html)->not->toContain('Bearer')
        ->not->toContain('Authorization')
        ->not->toContain('VAS_TOKEN')
        ->not->toContain('KOKPIT_MCP_TOKEN');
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
 * The facts of the modal: the sign-in, who may approve, what a connection may use, how long it lasts, how it ends, the
 * limits and the error answers.
 */

it('names the four MCP abilities in declaration order', function (): void {
    expect(ApiAbility::mcp())->toBe([
        ApiAbility::KnowledgeRead,
        ApiAbility::KnowledgeWrite,
        ApiAbility::CrmRead,
        ApiAbility::CrmWrite,
    ]);
});

it('lists each MCP ability with its label and description, in order, and no other ability', function (): void {
    $expected = [];

    foreach (ApiAbility::mcp() as $ability) {
        $expected[] = $ability->getLabel();
        $expected[] = __('kokpit.api_tokens.ability_descriptions.'.str_replace(':', '_', $ability->value));
    }

    expect($expected)->toContain('Čtení znalostí', 'Zápis znalostí', 'Čtení klientů, projektů a úkolů', 'Zápis úkolů');

    $page = Livewire::test(ListApiTokens::class)
        ->mountAction('mcpGuide')
        ->assertMountedActionModalDontSee(['Čtení času', 'Zápis času', 'Čtení financí', 'Zápis financí', 'Čtení kontaktů']);

    $html = $page->getMountedActionModalHtml();
    $offset = 0;

    // Each text is found behind the one before it, so the order is the declaration order.
    foreach ($expected as $text) {
        $position = strpos($html, e($text), $offset);

        expect([$text => $position !== false])->toBe([$text => true]);

        $offset = (int) $position + strlen(e($text));
    }
});

it('states how a client signs in, who approves, what it gets and where it is disconnected', function (): void {
    Livewire::test(ListApiTokens::class)
        ->mountAction('mcpGuide')
        ->assertMountedActionModalSee([
            'Klient po přidání serveru otevře prohlížeč, kde se přihlásíte do Kokpitu s ověřovacím kódem a přístup povolíte. Nic nikam nekopírujete.',
            'Povolit připojení může jen aktivní administrátor. Povolené připojení smí používat všechny nástroje MCP:',
            'Připojené klienty uvidíte a odpojíte v nabídce Správa, MCP připojení.',
            'API tokeny pro MCP nefungují, slouží jen pro REST API.',
            'Citlivé a archivované články znalostí přes MCP dostupné nejsou.',
        ]);
});

it('states the lifetimes the instance is configured with', function (): void {
    config()->set('kokpit.mcp.oauth.access_token_minutes', 47);
    config()->set('kokpit.mcp.oauth.refresh_token_days', 13);

    $lifetime = __('kokpit.api_tokens.mcp_guide.access.lifetime', ['minutes' => 47, 'days' => 13]);

    expect($lifetime)->toContain('47', '13');

    Livewire::test(ListApiTokens::class)
        ->mountAction('mcpGuide')
        ->assertMountedActionModalSee($lifetime);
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
            '401: klient není přihlášený, přístup vypršel nebo byl odpojen, případně nepatří aktivnímu administrátorovi. Klient pak nabídne nové přihlášení.',
            '403: přístupový token nemá rozsah mcp:use.',
            '429: limit je vyčerpaný; hlavička Retry-After uvádí, za kolik sekund to lze zkusit znovu.',
            'Chyby jednotlivých nástrojů vrací server česky v odpovědi nástroje.',
        ]);
});

it('opens the same guide on the MCP connections screen', function (): void {
    Livewire::test(ListMcpConnections::class)
        ->mountAction('mcpGuide')
        ->assertActionMounted('mcpGuide')
        ->assertMountedActionModalSee([McpConnectionGuideAction::url(), __('kokpit.api_tokens.mcp_guide.access.oauth')]);
});

it('refuses to open the guide for a Partner', function (): void {
    $partner = Canary::partnerFor(ApiFixtures::client()->id);

    // The page was mounted while the Admin was signed in; the guide is asked for as a Partner.
    $this->actingAs($this->admin);
    $page = Livewire::test(ListApiTokens::class);
    $this->actingAs($partner);

    $page->call('mountAction', 'mcpGuide')->assertForbidden();
});
