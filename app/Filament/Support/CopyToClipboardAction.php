<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Js;

/**
 * The Kopírovat button of the copy modals (the article export for AI, the task export, the API token), the one door
 * through which every such click expression is built (gaps G-18-2, ruling R-18-16-2).
 *
 * The click expression is printed into an HTML attribute. Filament writes a double quote inside an attribute value as
 * a backslash and a quote, which HTML does not treat as an escape: the attribute then ends at the first double quote,
 * the rest becomes stray attributes and Alpine meets a syntax error. So the expression must never contain a double
 * quote. The three messages go in as one argument made with {@see Js::from()}, which prints a single-quoted
 * `JSON.parse('...')` with every quote, tag and ampersand escaped, and nothing else here builds such an expression.
 *
 * The click is purely client-side: the global function `kokpitCopyText` of `resources/js/kokpit-clipboard.js` copies
 * the text of the read-only preview textarea marked with {@see self::sourceAttributes()}, with a success toast and,
 * on any failure, a selected text and a warning toast. No Livewire click handler and no server round trip is used.
 */
final class CopyToClipboardAction
{
    /**
     * The font of a monospace source field, set inline because the panel's compiled stylesheet has no monospace
     * utility for inputs; it carries no colour.
     */
    public const string MONOSPACE = 'font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;';

    /** The marker attribute of the textarea whose text the button copies. */
    public const SOURCE_ATTRIBUTE = 'data-kokpit-copy-source';

    /**
     * The attributes to merge into the input attributes of the read-only preview textarea.
     *
     * @return array<string, string>
     */
    public static function sourceAttributes(): array
    {
        return [self::SOURCE_ATTRIBUTE => '1'];
    }

    /**
     * @param  string  $name  the action name
     * @param  string  $label  the label of the button
     * @param  string  $copied  the text of the success toast
     * @param  string  $color  the colour of the button
     */
    public static function make(string $name, string $label, string $copied, string $color = 'primary'): Action
    {
        $messages = Js::from([
            'copied' => $copied,
            'failedTitle' => __('kokpit.clipboard.failed_title'),
            'failedBody' => __('kokpit.clipboard.failed_body'),
        ])->toHtml();

        return Action::make($name)
            ->label($label)
            ->icon(Heroicon::OutlinedClipboard)
            ->color($color)
            ->button()
            ->alpineClickHandler('kokpitCopyText($el, '.$messages.')')
            ->livewireClickHandlerEnabled(false);
    }
}
