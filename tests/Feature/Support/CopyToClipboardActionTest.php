<?php

declare(strict_types=1);

use App\Filament\Support\CopyToClipboardAction;
use Filament\Actions\Action;
use Filament\Support\Assets\Asset;
use Filament\Support\Assets\Js;
use Filament\Support\Facades\FilamentAsset;
use Filament\Support\Icons\Heroicon;
use Tests\Support\ClickHandlerHtml;

/*
 * The shared Kopírovat mechanism of the copy modals (gaps G-18-2): the clipboard script, its asset registration, the
 * action factory and the Czech failure strings. The click expression is read back through an HTML parser, the way a
 * browser reads it, because a substring search of the rendered HTML cannot see an attribute ended by a double quote.
 * Every text is fictional.
 */

/**
 * The asset with the given id from a list of Filament assets, or null.
 *
 * @param  array<int, Asset>  $assets
 */
function copyToClipboardAsset(array $assets, string $id): ?Asset
{
    foreach ($assets as $asset) {
        if ($asset->getId() === $id) {
            return $asset;
        }
    }

    return null;
}

/** The clipboard script with block comments and line comments removed, so a static check looks at code only. */
function copyToClipboardScriptSource(): string
{
    $source = file_get_contents(resource_path('js/kokpit-clipboard.js'));
    expect($source)->toBeString()->not->toBe('');

    $source = (string) preg_replace('#/\*.*?\*/#s', '', $source);

    return (string) preg_replace('#^\s*//.*$#m', '', $source);
}

/**
 * The messages object of a click expression of the shape `kokpitCopyText($el, JSON.parse('...'))`: the single-quoted
 * literal is read as a JSON string (the JavaScript string value) and then as JSON.
 *
 * @return array<string, string>
 */
function copyToClipboardMessages(string $expression): array
{
    expect(preg_match("/^kokpitCopyText\\(\\\$el, JSON\\.parse\\('(.*)'\\)\\)\$/s", $expression, $match))->toBe(1);

    $json = json_decode('"'.$match[1].'"', false, 512, JSON_THROW_ON_ERROR);
    $messages = json_decode((string) $json, true, 512, JSON_THROW_ON_ERROR);

    expect($messages)->toBeArray();

    return $messages;
}

it('registers the clipboard script as a Filament asset of the app package', function (): void {
    $script = copyToClipboardAsset(FilamentAsset::getScripts(['app'], false), 'kokpit-clipboard');

    expect($script)->toBeInstanceOf(Js::class)
        ->and($script->getPackage())->toBe('app')
        ->and($script->getPath())->toBe(resource_path('js/kokpit-clipboard.js'))
        ->and($script->getRelativePublicPath())->toBe('js/app/kokpit-clipboard.js')
        ->and(resource_path('js/kokpit-clipboard.js'))->toBeFile();
});

it('keeps the clipboard script on the Clipboard API, the marked textarea and the notification only', function (): void {
    $script = copyToClipboardScriptSource();

    foreach ([
        'kokpitCopyText', 'data-kokpit-copy-source', 'navigator.clipboard', 'writeText', 'FilamentNotification',
        'setSelectionRange', '.success()', '.warning()',
    ] as $needle) {
        expect($script)->toContain($needle);
    }

    // The markup sinks, the evaluation forms, the network and logging calls and the Livewire state: none may appear.
    // Assembled from fragments so this list does not trip a scanner of its own.
    $forbidden = [
        'inner'.'HTML', 'outer'.'HTML', 'inner'.'Text', 'insertAdjacent'.'HTML', 'document.'.'write', 'ev'.'al(',
        'new '.'Function', 'exec'.'Command', 'console.', 'fetch(', 'XMLHttp'.'Request', 'sendBe'.'acon', 'Live'.'wire',
        '$'.'wire',
    ];

    foreach ($forbidden as $sink) {
        expect($script)->not->toContain($sink);
    }
});

it('builds the Kopírovat action with a click expression that calls the script and never calls the server', function (): void {
    $action = CopyToClipboardAction::make('copyExample', 'Kopírovat', 'Zkopírováno');
    $handler = $action->getAlpineClickHandler();

    expect($action)->toBeInstanceOf(Action::class)
        ->and($action->getName())->toBe('copyExample')
        ->and($action->getLabel())->toBe('Kopírovat')
        ->and($action->getIcon())->toBe(Heroicon::OutlinedClipboard)
        ->and($action->getColor())->toBe('primary')
        ->and($action->getView())->toBe(Action::BUTTON_VIEW)
        ->and($handler)->toStartWith('kokpitCopyText($el, JSON.parse(\'')
        ->and($handler)->toEndWith('\'))')
        ->and($handler)->not->toContain('"')
        ->and($action->isLivewireClickHandlerEnabled())->toBeFalse()
        ->and($action->getLivewireClickHandler())->toBeNull()
        ->and(CopyToClipboardAction::make('copyOther', 'Kopírovat', 'Zkopírováno', 'gray')->getColor())->toBe('gray');
});

it('passes the success message and the two failure messages to the script', function (): void {
    $handler = CopyToClipboardAction::make('copyExample', 'Kopírovat', 'Zkopírováno')->getAlpineClickHandler();

    expect($handler)->toBeString()
        ->and(copyToClipboardMessages((string) $handler))->toBe([
            'copied' => 'Zkopírováno',
            'failedTitle' => __('kokpit.clipboard.failed_title'),
            'failedBody' => __('kokpit.clipboard.failed_body'),
        ]);
});

it('renders a hostile message into a click expression that an HTML parser reads whole', function (): void {
    // An apostrophe, a double quote, a backslash, a closing script tag, an ampersand and a template placeholder.
    $hostile = implode(' ', ["it's", 'say "hi"', 'back\\slash', '</'.'script>', 'a & b', '${'.'x}']);

    $action = CopyToClipboardAction::make('copyHostile', 'Kopírovat', $hostile);
    $expression = (string) $action->getAlpineClickHandler();
    $button = ClickHandlerHtml::button($action->toHtml(), ['kokpitCopyText']);

    expect($button)->not->toBeNull()
        ->and(ClickHandlerHtml::problems($button))->toBe([])
        ->and($button['value'])->toBe($expression)
        ->and(substr_count($button['value'], "'"))->toBe(2)
        ->and(copyToClipboardMessages($button['value'])['copied'])->toBe($hostile);
});

it('marks the source textarea', function (): void {
    expect(CopyToClipboardAction::sourceAttributes())->toBe(['data-kokpit-copy-source' => '1'])
        ->and(CopyToClipboardAction::SOURCE_ATTRIBUTE)->toBe('data-kokpit-copy-source');
});

it('has Czech texts for the failure toast', function (): void {
    foreach (['kokpit.clipboard.failed_title', 'kokpit.clipboard.failed_body'] as $key) {
        expect(__($key))->not->toBe('')->not->toBe($key);
    }
});
