<?php

declare(strict_types=1);

use App\Domain\Knowledge\Enums\CauseState;
use App\Domain\Knowledge\Enums\FollowUpStatus;
use App\Domain\Knowledge\Enums\IncidentPageType;
use App\Domain\Knowledge\Enums\IncidentSeverity;
use App\Domain\Knowledge\Enums\IncidentStatus;
use App\Domain\Knowledge\Guard\SecretRule;
use App\Domain\Knowledge\Support\RetrospectiveSections;
use Illuminate\Support\Arr;

/*
 * lang/cs/knowledge.php holds every Czech string of the knowledge screens and the secret guard under
 * English keys (UI-SPEC copywriting contract). This file pins that every rule has a label and that the
 * keys the later plans read exist with their agreed wording.
 */

it('gives every secret rule a Czech label different from its key', function (): void {
    foreach (SecretRule::cases() as $rule) {
        $key = 'knowledge.guard.rules.'.$rule->value;

        expect(__($key))->not->toBe($key)->and(__($key))->not->toBe('');
    }
});

it('composes a finding line from the rule label and the line number', function (): void {
    expect(__('knowledge.guard.finding', ['rule' => __('knowledge.guard.rules.github_token'), 'line' => 3]))
        ->toBe('Token GitHub — řádek 3')
        ->and(__('knowledge.guard.finding_without_line', ['rule' => __('knowledge.guard.rules.scan_failed')]))
        ->toBe('Kontrolu tajných údajů nešlo dokončit');
});

it('holds the strings of the rendered article', function (): void {
    $render = [
        'knowledge.render.callouts.note' => 'Poznámka',
        'knowledge.render.callouts.tip' => 'Tip',
        'knowledge.render.callouts.important' => 'Důležité',
        'knowledge.render.callouts.warning' => 'Varování',
        'knowledge.render.callouts.caution' => 'Pozor',
        'knowledge.render.code.copy' => 'Kopírovat kód',
        'knowledge.render.code.copied' => 'Zkopírováno',
        'knowledge.render.code.copy_failed' => 'Kopírování se nezdařilo',
        'knowledge.render.code.label' => 'Kód: :language',
        'knowledge.render.code.label_plain' => 'Kód',
        'knowledge.render.task.done' => 'Hotovo:',
        'knowledge.render.task.open' => 'Nehotovo:',
    ];

    foreach ($render as $key => $value) {
        expect(__($key, ['language' => ':language']))->toBe($value);
    }
});

it('holds the strings of the save refusals', function (): void {
    expect(__('knowledge.notifications.write_failed_title'))->toBe('Článek se nepodařilo uložit')
        ->and(__('knowledge.notifications.write_failed_body'))->toBe('Váš text zůstal v editoru, aby ho šlo zkopírovat. Zkuste článek uložit znovu.')
        ->and(__('knowledge.notifications.archived_meanwhile_title'))->toBe('Článek byl mezitím archivován')
        ->and(__('knowledge.notifications.archived_meanwhile_body'))->toBe('Váš text zůstal v editoru, aby ho šlo zkopírovat. Článek nejprve obnovte a změny pak uložte znovu.')
        ->and(__('knowledge.errors.nul_character'))->toBe('Text obsahuje neplatný znak (NUL). Odstraňte ho a uložte znovu.');
});

it('holds the strings of the editor, the actions and the notifications', function (): void {
    expect(__('knowledge.navigation_group'))->toBe('Znalosti')
        ->and(__('knowledge.articles.navigation_label'))->toBe('Obecné znalosti')
        ->and(__('knowledge.tabs.write'))->toBe('Psaní')
        ->and(__('knowledge.tabs.preview'))->toBe('Náhled')
        ->and(__('knowledge.actions.save_anyway'))->toBe('Uložit článek i přesto')
        ->and(__('knowledge.actions.load_current'))->toBe('Načíst aktuální verzi')
        ->and(__('knowledge.notifications.saved', ['version' => 4]))->toBe('Článek byl uložen jako verze 4')
        ->and(__('knowledge.notifications.unchanged'))->toBe('Nic se nezměnilo, nová verze nevznikla.')
        ->and(__('knowledge.guard.blocking_heading'))->toBe('Text obsahuje tajný údaj a nelze ho uložit')
        ->and(__('knowledge.errors.title_too_long', ['max' => 200]))->toBe('Název může mít nejvýše 200 znaků.');
});

/*
 * Phase 19 (folders, tags, links, version history, diff, restore and redaction): the table below is the copy
 * contract of plan 19-02 (UI-SPEC Copywriting Contract). A later plan reads a string by its key and never words
 * one of its own, so a drifting text fails here. The plural keys are written with the pipe of the plural syntax.
 */

dataset('phase 19 copy', [
    'folders.heading' => ['knowledge.folders.heading', 'Složky'],
    'folders.tree_label' => ['knowledge.folders.tree_label', 'Složky'],
    'folders.all' => ['knowledge.folders.all', 'Všechny články'],
    'folders.none' => ['knowledge.folders.none', 'Bez složky'],
    'folders.current_selection' => ['knowledge.folders.current_selection', 'Složky: :name'],
    'folders.new' => ['knowledge.folders.new', 'Nová složka'],
    'folders.create_submit' => ['knowledge.folders.create_submit', 'Vytvořit složku'],
    'folders.new_subfolder' => ['knowledge.folders.new_subfolder', 'Nová podsložka'],
    'folders.rename' => ['knowledge.folders.rename', 'Přejmenovat'],
    'folders.rename_heading' => ['knowledge.folders.rename_heading', 'Přejmenovat složku'],
    'folders.move' => ['knowledge.folders.move', 'Přesunout'],
    'folders.move_heading' => ['knowledge.folders.move_heading', 'Přesunout složku'],
    'folders.delete' => ['knowledge.folders.delete', 'Smazat'],
    'folders.delete_heading' => ['knowledge.folders.delete_heading', 'Smazat složku „:name“'],
    'folders.delete_description' => ['knowledge.folders.delete_description', 'Složka je prázdná. Smazání nelze vrátit zpět.'],
    'folders.delete_submit' => ['knowledge.folders.delete_submit', 'Smazat složku'],
    'folders.name' => ['knowledge.folders.name', 'Název složky'],
    'folders.parent' => ['knowledge.folders.parent', 'Nadřazená složka'],
    'folders.root' => ['knowledge.folders.root', 'Kořen (bez nadřazené složky)'],
    'folders.move_helper' => ['knowledge.folders.move_helper', 'Strom může mít nejvýše :max úrovní. Složky, kam přesun nejde, nelze vybrat.'],
    'folders.expand' => ['knowledge.folders.expand', 'Rozbalit :name'],
    'folders.collapse' => ['knowledge.folders.collapse', 'Sbalit :name'],
    'folders.menu' => ['knowledge.folders.menu', 'Akce složky :name'],
    'folders.chip' => ['knowledge.folders.chip', 'Složka: :path (včetně podsložek)'],
    'folders.chip_remove' => ['knowledge.folders.chip_remove', 'Zrušit filtr složky'],
    'folders.contents_articles' => ['knowledge.folders.contents_articles', '{1} :count článek (včetně archivovaných)|[2,4] :count články (včetně archivovaných)|[5,*] :count článků (včetně archivovaných)'],
    'folders.contents_folders' => ['knowledge.folders.contents_folders', '{1} :count podsložku|[2,4] :count podsložky|[5,*] :count podsložek'],
    'folders.contents_join' => ['knowledge.folders.contents_join', ':articles a :folders'],
    'folders.empty_heading' => ['knowledge.folders.empty_heading', 'Zatím tu nejsou žádné složky.'],
    'folders.empty_body' => ['knowledge.folders.empty_body', 'Složky řadí články do stromu. Vytvořte první.'],
    'folders.notifications.created' => ['knowledge.folders.notifications.created', 'Složka byla vytvořena'],
    'folders.notifications.renamed' => ['knowledge.folders.notifications.renamed', 'Složka byla přejmenována'],
    'folders.notifications.moved' => ['knowledge.folders.notifications.moved', 'Složka byla přesunuta'],
    'folders.notifications.deleted' => ['knowledge.folders.notifications.deleted', 'Složka byla smazána'],
    'folders.notifications.missing' => ['knowledge.folders.notifications.missing', 'Složka už neexistuje. Strom se načetl znovu.'],
    'folders.errors.name_required' => ['knowledge.folders.errors.name_required', 'Vyplňte název složky.'],
    'folders.errors.name_taken' => ['knowledge.folders.errors.name_taken', 'Složka s tímto názvem už na stejné úrovni existuje.'],
    'folders.errors.name_too_long' => ['knowledge.folders.errors.name_too_long', 'Název složky může mít nejvýše :max znaků.'],
    'folders.errors.create_depth' => ['knowledge.folders.errors.create_depth', 'Sem už podsložku přidat nejde: strom může mít nejvýše :max úrovní.'],
    'folders.errors.move_title' => ['knowledge.folders.errors.move_title', 'Složku se nepodařilo přesunout'],
    'folders.errors.cycle' => ['knowledge.folders.errors.cycle', 'Složku nelze přesunout do sebe ani do její vlastní podsložky.'],
    'folders.errors.depth' => ['knowledge.folders.errors.depth', 'Složku nelze přesunout sem: strom by byl hlubší než :max úrovní. Složka s podsložkami se počítá i s nimi.'],
    'folders.errors.delete_title' => ['knowledge.folders.errors.delete_title', 'Složku nelze smazat.'],
    'folders.errors.not_empty' => ['knowledge.folders.errors.not_empty', 'Složka není prázdná: obsahuje :contents. Přesuňte obsah jinam a zkuste to znovu.'],
    'tags.label' => ['knowledge.tags.label', 'Štítky'],
    'tags.helper' => ['knowledge.tags.helper', 'Štítky znalostí jsou oddělené od štítků klientů.'],
    'tags.filter_indicator' => ['knowledge.tags.filter_indicator', 'Všechny štítky: :tags'],
    'tags.errors.too_long' => ['knowledge.tags.errors.too_long', 'Štítek může mít nejvýše :max znaků.'],
    'tags.errors.too_many' => ['knowledge.tags.errors.too_many', 'Článek může mít nejvýše :max štítků.'],
    'links.section' => ['knowledge.links.section', 'Zařazení'],
    'links.folder' => ['knowledge.links.folder', 'Složka'],
    'links.folder_placeholder' => ['knowledge.links.folder_placeholder', 'Bez složky'],
    'links.client' => ['knowledge.links.client', 'Klient'],
    'links.client_placeholder' => ['knowledge.links.client_placeholder', 'Bez klienta'],
    'links.project' => ['knowledge.links.project', 'Projekt'],
    'links.project_placeholder' => ['knowledge.links.project_placeholder', 'Bez projektu'],
    'links.project_needs_client' => ['knowledge.links.project_needs_client', 'Nejdřív vyberte klienta.'],
    'links.errors.folder_missing' => ['knowledge.links.errors.folder_missing', 'Vybraná složka už neexistuje.'],
    'links.errors.client_missing' => ['knowledge.links.errors.client_missing', 'Vybraný klient už neexistuje.'],
    'links.errors.project_mismatch' => ['knowledge.links.errors.project_mismatch', 'Vybraný projekt nepatří k vybranému klientovi.'],
    'links.tab.title' => ['knowledge.links.tab.title', 'Znalosti'],
    'links.tab.add' => ['knowledge.links.tab.add', 'Přidat článek'],
    'links.tab.empty_heading' => ['knowledge.links.tab.empty_heading', 'Zatím tu nejsou žádné články.'],
    'links.tab.empty_client' => ['knowledge.links.tab.empty_client', 'K tomuto klientovi zatím není připojený žádný článek.'],
    'links.tab.empty_project' => ['knowledge.links.tab.empty_project', 'K tomuto projektu zatím není připojený žádný článek.'],
    'columns.folder' => ['knowledge.columns.folder', 'Složka'],
    'columns.tags' => ['knowledge.columns.tags', 'Štítky'],
    'columns.project' => ['knowledge.columns.project', 'Projekt'],
    'empty.folder_heading' => ['knowledge.empty.folder_heading', 'V této složce zatím nic není.'],
    'empty.folder_body' => ['knowledge.empty.folder_body', 'Zařaďte sem článek v jeho úpravách nebo napište nový.'],
    'empty.unfiled_heading' => ['knowledge.empty.unfiled_heading', 'Žádné nezařazené články.'],
    'empty.unfiled_body' => ['knowledge.empty.unfiled_body', 'Články bez složky se zobrazí tady.'],
    'empty.filtered_heading' => ['knowledge.empty.filtered_heading', 'Žádný článek neodpovídá filtrům.'],
    'empty.filtered_body' => ['knowledge.empty.filtered_body', 'Zrušte filtr nebo vyberte jiné štítky.'],
    'empty.reset_filters' => ['knowledge.empty.reset_filters', 'Zrušit filtry'],
    'notifications.classification_changed' => ['knowledge.notifications.classification_changed', 'Zařazení článku bylo uloženo, nová verze nevznikla.'],
    'notifications.stale_redacted_title' => ['knowledge.notifications.stale_redacted_title', 'Text článku byl mezitím změněn nebo redigován'],
    'notifications.stale_redacted_body' => ['knowledge.notifications.stale_redacted_body', 'Uložení se neprovedlo, aby se do článku nevrátil redigovaný text. Znovu otevřete článek a zkontrolujte změny.'],
    'versions.navigation' => ['knowledge.versions.navigation', 'Verze'],
    'versions.title' => ['knowledge.versions.title', 'Verze článku „:title“'],
    'versions.version_label' => ['knowledge.versions.version_label', 'Verze :n'],
    'versions.columns.version' => ['knowledge.versions.columns.version', 'Verze'],
    'versions.columns.author' => ['knowledge.versions.columns.author', 'Autor'],
    'versions.columns.created_at' => ['knowledge.versions.columns.created_at', 'Vytvořeno'],
    'versions.columns.markers' => ['knowledge.versions.columns.markers', 'Značky'],
    'versions.badges.current' => ['knowledge.versions.badges.current', 'Aktuální'],
    'versions.badges.restored_from' => ['knowledge.versions.badges.restored_from', 'Obnoveno z verze :n'],
    'versions.badges.redacted' => ['knowledge.versions.badges.redacted', 'Redigováno'],
    'versions.actions.view' => ['knowledge.versions.actions.view', 'Zobrazit verzi'],
    'versions.actions.compare_previous' => ['knowledge.versions.actions.compare_previous', 'Porovnat s předchozí'],
    'versions.actions.more' => ['knowledge.versions.actions.more', 'Další akce'],
    'versions.actions.back' => ['knowledge.versions.actions.back', 'Zpět na verze'],
    'versions.actions.view_current' => ['knowledge.versions.actions.view_current', 'Zobrazit aktuální verzi'],
    'versions.meta' => ['knowledge.versions.meta', 'Verze :n · :author · :date'],
    'versions.callouts.old' => ['knowledge.versions.callouts.old', 'Toto je starší verze. Aktuální je verze :current.'],
    'versions.callouts.redacted_heading' => ['knowledge.versions.callouts.redacted_heading', 'Tato verze byla redigována'],
    'versions.callouts.redacted_body' => ['knowledge.versions.callouts.redacted_body', 'Část textu, nebo celý text, byl nahrazen značkou [REDIGOVÁNO].'],
    'versions.callouts.archived' => ['knowledge.versions.callouts.archived', 'Článek je archivovaný. Chcete-li verzi obnovit, nejdřív článek obnovte.'],
    'diff.title' => ['knowledge.diff.title', 'Rozdíl verzí'],
    'diff.from' => ['knowledge.diff.from', 'Z verze'],
    'diff.to' => ['knowledge.diff.to', 'Na verzi'],
    'diff.option' => ['knowledge.diff.option', 'Verze :n · :date'],
    'diff.summary' => ['knowledge.diff.summary', 'Přidáno :added, odstraněno :removed řádků'],
    'diff.title_unchanged' => ['knowledge.diff.title_unchanged', 'Název se nezměnil: :title'],
    'diff.caption' => ['knowledge.diff.caption', 'Rozdíl mezi verzí :from a verzí :to'],
    'diff.column_old' => ['knowledge.diff.column_old', 'Řádek ve verzi :from'],
    'diff.column_new' => ['knowledge.diff.column_new', 'Řádek ve verzi :to'],
    'diff.column_marker' => ['knowledge.diff.column_marker', 'Změna'],
    'diff.column_text' => ['knowledge.diff.column_text', 'Text'],
    'diff.added' => ['knowledge.diff.added', 'Přidáno:'],
    'diff.removed' => ['knowledge.diff.removed', 'Odstraněno:'],
    'diff.collapsed' => ['knowledge.diff.collapsed', 'Nezměněných řádků: :count'],
    'diff.truncated' => ['knowledge.diff.truncated', 'Rozdíl je příliš dlouhý, zobrazeno prvních :max řádků.'],
    'diff.identical' => ['knowledge.diff.identical', 'Obě verze mají stejný text.'],
    'diff.same_version' => ['knowledge.diff.same_version', 'Vybrali jste stejnou verzi. Zvolte dvě různé verze.'],
    'diff.too_large' => ['knowledge.diff.too_large', 'Verze se liší příliš na to, aby šly porovnat po řádcích. Otevřete každou zvlášť.'],
    'diff.view_to' => ['knowledge.diff.view_to', 'Zobrazit verzi :n'],
    'restore.action' => ['knowledge.restore.action', 'Obnovit tuto verzi'],
    'restore.heading' => ['knowledge.restore.heading', 'Obnovit verzi :from?'],
    'restore.description' => ['knowledge.restore.description', 'Název a text se vrátí na stav verze :from a uloží se jako nová verze :next. Žádná verze se nesmaže.'],
    'restore.diff_caption' => ['knowledge.restore.diff_caption', 'Změny oproti aktuální verzi :current'],
    'restore.submit' => ['knowledge.restore.submit', 'Obnovit jako novou verzi'],
    'restore.submit_anyway' => ['knowledge.restore.submit_anyway', 'Obnovit i přesto'],
    'restore.cancel' => ['knowledge.restore.cancel', 'Zrušit'],
    'restore.identical' => ['knowledge.restore.identical', 'Tato verze se shoduje s aktuálním textem. Nová verze nevznikne.'],
    'restore.blocking_heading' => ['knowledge.restore.blocking_heading', 'Verzi nelze obnovit, obsahuje tajný údaj'],
    'restore.blocking_body' => ['knowledge.restore.blocking_body', 'Redigujte tajný údaj v této verzi a obnovte ji znovu.'],
    'restore.ambiguous_heading' => ['knowledge.restore.ambiguous_heading', 'Obnovovaná verze může obsahovat tajný údaj'],
    'restore.ambiguous_body' => ['knowledge.restore.ambiguous_body', 'Zkontrolujte uvedené řádky. Pokud je to v pořádku, obnovte verzi i přesto. Článek se pak označí jako citlivý.'],
    'restore.redact_link' => ['knowledge.restore.redact_link', 'Redigovat verzi'],
    'restore.notifications.restored' => ['knowledge.restore.notifications.restored', 'Verze :from byla obnovena jako verze :next'],
    'restore.notifications.restored_sensitive' => ['knowledge.restore.notifications.restored_sensitive', 'Verze :from byla obnovena jako verze :next a článek byl označen jako citlivý'],
    'restore.notifications.stale_title' => ['knowledge.restore.notifications.stale_title', 'Článek mezitím někdo změnil'],
    'restore.notifications.stale_body' => ['knowledge.restore.notifications.stale_body', 'Aktuální text článku se mezitím změnil. Zavřete okno, znovu otevřete obnovení a zkontrolujte změny.'],
    'redact.action' => ['knowledge.redact.action', 'Redigovat verzi'],
    'redact.heading' => ['knowledge.redact.heading', 'Redigovat verzi :n'],
    'redact.irreversible_heading' => ['knowledge.redact.irreversible_heading', 'Redigování nelze vrátit zpět'],
    'redact.irreversible_body' => ['knowledge.redact.irreversible_body', 'Vybraný text se v uložené verzi nenávratně přepíše značkou [REDIGOVÁNO]. Zobrazení, rozdíl i obnovení této verze pak použijí upravený text.'],
    'redact.rotate_heading' => ['knowledge.redact.rotate_heading', 'Skutečné řešení je tajný údaj změnit'],
    'redact.rotate_body' => ['knowledge.redact.rotate_body', 'Redigování odstraní jen kopii z Kokpitu. Únik vždy řešte změnou nebo zneplatněním údaje u jeho vydavatele (heslo, klíč, token).'],
    'redact.later_versions_keep' => ['knowledge.redact.later_versions_keep', 'Pozdější verze, které obsahují stejný text, si ho ponechají, dokud každou z nich neredigujete zvlášť.'],
    'redact.current_body' => ['knowledge.redact.current_body', 'Tato verze je aktuální: redigování se projeví i v aktuálním textu článku.'],
    'redact.source_label' => ['knowledge.redact.source_label', 'Text verze s čísly řádků'],
    'redact.source_truncated' => ['knowledge.redact.source_truncated', 'Zobrazeno prvních :max řádků. Další řádky lze vybrat podle jejich čísla.'],
    'redact.scope' => ['knowledge.redact.scope', 'Rozsah'],
    'redact.scope_lines' => ['knowledge.redact.scope_lines', 'Jen vybrané řádky'],
    'redact.scope_whole' => ['knowledge.redact.scope_whole', 'Celý text verze'],
    'redact.scope_helper' => ['knowledge.redact.scope_helper', 'U soukromého klíče zvolte raději celý text verze. Název verze se nerediguje.'],
    'redact.lines' => ['knowledge.redact.lines', 'Čísla řádků'],
    'redact.lines_helper' => ['knowledge.redact.lines_helper', 'Čísla oddělte čárkou, rozsah zapište pomlčkou, například 3, 7-9.'],
    'redact.reason' => ['knowledge.redact.reason', 'Důvod redigování'],
    'redact.reason_helper' => ['knowledge.redact.reason_helper', 'Do protokolu změn se zapíše jen to, že důvod existuje, ne jeho text. Nepište do něj tajný údaj.'],
    'redact.submit' => ['knowledge.redact.submit', 'Redigovat verzi'],
    'redact.cancel' => ['knowledge.redact.cancel', 'Zrušit'],
    'redact.errors.lines_required' => ['knowledge.redact.errors.lines_required', 'Vyberte alespoň jeden řádek.'],
    'redact.errors.lines_invalid' => ['knowledge.redact.errors.lines_invalid', 'Zapište čísla řádků, například 3, 7-9.'],
    'redact.errors.line_missing' => ['knowledge.redact.errors.line_missing', 'Řádek :n ve verzi neexistuje.'],
    'redact.errors.nothing_to_redact' => ['knowledge.redact.errors.nothing_to_redact', 'Vybrané řádky jsou prázdné nebo už redigované, není co redigovat.'],
    'redact.errors.too_long' => ['knowledge.redact.errors.too_long', 'Po nahrazení značkou by byl text verze delší než :max znaků. Zvolte celý text verze.'],
    'redact.errors.reason_required' => ['knowledge.redact.errors.reason_required', 'Vyplňte důvod redigování.'],
    'redact.errors.reason_too_long' => ['knowledge.redact.errors.reason_too_long', 'Důvod může mít nejvýše :max znaků.'],
    'redact.notifications.redacted' => ['knowledge.redact.notifications.redacted', 'Verze :n byla redigována'],
    'redact.notifications.key_extended' => ['knowledge.redact.notifications.key_extended', 'Výběr se rozšířil na celý soukromý klíč (řádky :from–:to).'],
    'redact.notifications.remaining_title' => ['knowledge.redact.notifications.remaining_title', 'Ve verzi může dál zůstat tajný údaj'],
    'redact.notifications.remaining_body' => ['knowledge.redact.notifications.remaining_body', 'Kontrola po redigování našla: :findings. Zvažte redigování celého textu verze.'],
    'redact.notifications.failed_title' => ['knowledge.redact.notifications.failed_title', 'Verzi se nepodařilo redigovat'],
    'redact.notifications.failed_body' => ['knowledge.redact.notifications.failed_body', 'Nic se nezměnilo. Zkuste to znovu.'],
]);

it('resolves every Phase 19 key to its agreed Czech wording', function (string $key, string $text): void {
    expect(__($key))->toBe($text);
})->with('phase 19 copy');

it('inflects the contents of a folder in the Czech plural forms', function (): void {
    expect(trans_choice('knowledge.folders.contents_articles', 1))->toBe('1 článek (včetně archivovaných)')
        ->and(trans_choice('knowledge.folders.contents_articles', 3))->toBe('3 články (včetně archivovaných)')
        ->and(trans_choice('knowledge.folders.contents_articles', 5))->toBe('5 článků (včetně archivovaných)')
        ->and(trans_choice('knowledge.folders.contents_folders', 1))->toBe('1 podsložku')
        ->and(trans_choice('knowledge.folders.contents_folders', 2))->toBe('2 podsložky')
        ->and(trans_choice('knowledge.folders.contents_folders', 7))->toBe('7 podsložek')
        ->and(__('knowledge.folders.contents_join', ['articles' => '3 články', 'folders' => '2 podsložky']))->toBe('3 články a 2 podsložky');
});

it('fills the placeholders of the depth refusal and the not-empty refusal', function (): void {
    expect(__('knowledge.folders.errors.depth', ['max' => 6]))->toEndWith('hlubší než 6 úrovní. Složka s podsložkami se počítá i s nimi.')
        ->and(__('knowledge.folders.errors.not_empty', ['contents' => '2 články a 1 podsložku']))
        ->toBe('Složka není prázdná: obsahuje 2 články a 1 podsložku. Přesuňte obsah jinam a zkuste to znovu.');
});

it('names the restored and redacted versions in Czech in the history and in the activity log', function (): void {
    expect(__('knowledge.versions.badges.restored_from', ['n' => 2]))->toBe('Obnoveno z verze 2')
        ->and(__('knowledge.versions.badges.redacted'))->toBe('Redigováno')
        ->and(__('kokpit.activity.events.version_restored'))->toBe('Verze obnovena')
        ->and(__('kokpit.activity.events.version_redacted'))->toBe('Verze redigována');
});

it('shows the redaction marker as [REDIGOVÁNO] on every screen that names it', function (): void {
    expect(__('knowledge.versions.callouts.redacted_body'))->toContain('[REDIGOVÁNO]')
        ->and(__('knowledge.redact.irreversible_body'))->toContain('[REDIGOVÁNO]');
});

it('leaves no Phase 19 string empty or equal to its own key', function (): void {
    $strings = Arr::dot(Arr::only(require lang_path('cs/knowledge.php'), ['folders', 'tags', 'links', 'versions', 'diff', 'restore', 'redact']));

    expect($strings)->not->toBe([]);

    foreach ($strings as $path => $text) {
        expect($text)->toBeString()->not->toBe('')->not->toBe('knowledge.'.$path);
    }
});

dataset('knowledge images keys', [
    'render.image.missing' => ['knowledge.render.image.missing', 'Obrázek není k dispozici'],
    'images.editor.insert' => ['knowledge.images.editor.insert', 'Vložit obrázek'],
    'images.editor.uploading' => ['knowledge.images.editor.uploading', 'Nahrávám obrázek…'],
    'images.editor.done' => ['knowledge.images.editor.done', 'Obrázek byl vložen'],
    'images.notice' => ['knowledge.images.notice', 'Obrázek může obsahovat tajné údaje a jeho obsah nejde automaticky zkontrolovat. Pokud ano, označte článek jako citlivý.'],
    'images.errors.title' => ['knowledge.images.errors.title', 'Obrázek nebyl nahrán'],
    'images.errors.not_an_image' => ['knowledge.images.errors.not_an_image', 'Soubor není podporovaný obrázek. Použijte PNG, JPEG, WebP nebo GIF.'],
    'images.errors.svg' => ['knowledge.images.errors.svg', 'SVG se nenahrává, protože může obsahovat skripty. Použijte PNG, JPEG, WebP nebo GIF.'],
    'images.errors.too_large' => ['knowledge.images.errors.too_large', 'Soubor má více než 10 MB. Zmenšete ho a nahrajte znovu.'],
    'images.errors.too_many_pixels' => ['knowledge.images.errors.too_many_pixels', 'Obrázek má příliš mnoho pixelů. Zmenšete ho a nahrajte znovu.'],
    'images.errors.animated' => ['knowledge.images.errors.animated', 'Animované GIFy se nepodporují. Nahrajte statický obrázek nebo jeden snímek.'],
    'images.errors.failed' => ['knowledge.images.errors.failed', 'Obrázek se nepodařilo zpracovat. Zkuste to znovu.'],
    'images.errors.foreign_reference' => ['knowledge.images.errors.foreign_reference', 'Text odkazuje na obrázek jiného článku. Obrázky nejde sdílet mezi články. Nahrajte ho do tohoto článku znovu.'],
    'images.manager.heading' => ['knowledge.images.manager.heading', 'Obrázky'],
    'images.manager.columns.preview' => ['knowledge.images.manager.columns.preview', 'Náhled'],
    'images.manager.columns.file' => ['knowledge.images.manager.columns.file', 'Soubor'],
    'images.manager.columns.dimensions' => ['knowledge.images.manager.columns.dimensions', 'Rozměry'],
    'images.manager.columns.size' => ['knowledge.images.manager.columns.size', 'Velikost'],
    'images.manager.columns.uploaded_at' => ['knowledge.images.manager.columns.uploaded_at', 'Nahráno'],
    'images.manager.columns.usage' => ['knowledge.images.manager.columns.usage', 'Použití'],
    'images.manager.usage.current' => ['knowledge.images.manager.usage.current', 'V aktuálním textu'],
    'images.manager.usage.older' => ['knowledge.images.manager.usage.older', 'Jen ve starších verzích'],
    'images.manager.usage.unused' => ['knowledge.images.manager.usage.unused', 'Nepoužitý'],
    'images.manager.empty_heading' => ['knowledge.images.manager.empty_heading', 'Článek zatím nemá žádné obrázky'],
    'images.manager.empty_body' => ['knowledge.images.manager.empty_body', 'Vložte obrázek v editoru tlačítkem, vložením ze schránky nebo přetažením.'],
    'images.delete.action' => ['knowledge.images.delete.action', 'Smazat navždy'],
    'images.delete.heading' => ['knowledge.images.delete.heading', 'Smazat obrázek navždy?'],
    'images.delete.irreversible' => ['knowledge.images.delete.irreversible', 'Obrázek se okamžitě odstraní z úložiště. Všechny odkazy na něj v aktuálním textu i ve všech verzích se pak zobrazí jen jako popisek. Smazání nelze vrátit zpět.'],
    'images.delete.rotate' => ['knowledge.images.delete.rotate', 'Smazání odstraní jen kopii z Kokpitu. Pokud obrázek obsahoval tajný údaj, změňte nebo zneplatněte ho i u jeho vydavatele (heslo, klíč, token).'],
    'images.delete.reason' => ['knowledge.images.delete.reason', 'Důvod smazání'],
    'images.delete.reason_helper' => ['knowledge.images.delete.reason_helper', 'Do protokolu změn se zapíše jen to, že důvod existuje, ne jeho text. Nepište do něj tajný údaj.'],
    'images.delete.submit' => ['knowledge.images.delete.submit', 'Smazat obrázek navždy'],
    'images.delete.cancel' => ['knowledge.images.delete.cancel', 'Zrušit'],
    'images.delete.errors.reason_required' => ['knowledge.images.delete.errors.reason_required', 'Vyplňte důvod smazání.'],
    'images.delete.notifications.deleted' => ['knowledge.images.delete.notifications.deleted', 'Obrázek byl smazán'],
    'images.delete.notifications.failed' => ['knowledge.images.delete.notifications.failed', 'Obrázek se nepodařilo smazat. Nic se nezměnilo, zkuste to znovu.'],
]);

it('resolves every Phase 20 key to its agreed Czech wording', function (string $key, string $text): void {
    expect(__($key))->toBe($text);
})->with('knowledge images keys');

it('leaves no Phase 20 image string empty or equal to its own key', function (): void {
    $strings = Arr::dot(Arr::only(require lang_path('cs/knowledge.php'), ['images']));

    expect($strings)->not->toBe([]);

    foreach ($strings as $path => $text) {
        expect($text)->toBeString()->not->toBe('')->not->toBe('knowledge.images.'.$path);
    }

    expect(__('knowledge.render.image.missing'))->not->toBe('knowledge.render.image.missing');
});

it('fills the placeholders of the image strings', function (): void {
    expect(__('knowledge.images.delete.errors.reason_too_long', ['max' => 500]))->toBe('Důvod může mít nejvýše 500 znaků.')
        ->and(__('knowledge.images.manager.dimensions', ['width' => 1200, 'height' => 800]))->toBe('1200 × 800 px');
});

/*
 * Phase 21 (NAV-01, RETRO-02, RETRO-03): the copy contract of plan 21-03 (R-21-03-1 to R-21-03-3). Later plans read a
 * string by its key and never word one of their own, so a drifting text fails here.
 */

/**
 * @return array<string, string> the key of every Phase 21 string of lang/cs/knowledge.php with its exact wording
 */
function phase21KnowledgeCopy(): array
{
    return [
        'knowledge.incidents.model_label' => 'incident',
        'knowledge.incidents.plural_model_label' => 'incidenty',
        'knowledge.incidents.fields.occurred_at' => 'Čas výskytu',
        'knowledge.incidents.fields.occurred_at_helper' => 'Místní čas ve zvoleném časovém pásmu.',
        'knowledge.incidents.fields.occurred_timezone' => 'Časové pásmo',
        'knowledge.incidents.fields.severity' => 'Závažnost',
        'knowledge.incidents.fields.status' => 'Stav',
        'knowledge.incidents.fields.affected_system' => 'Dotčený systém',
        'knowledge.incidents.fields.affected_system_helper' => 'Krátký název, například Fakturace nebo Web.',
        'knowledge.incidents.sections.details' => 'Údaje incidentu',
        'knowledge.incidents.sections.causes' => 'Příčiny',
        'knowledge.incidents.sections.timeline' => 'Časová osa',
        'knowledge.incidents.sections.actions' => 'Provedené kroky',
        'knowledge.incidents.sections.follow_ups' => 'Následné úkoly',
        'knowledge.incidents.sections.pages' => 'Podstránky',
        'knowledge.incidents.sections.description' => 'Popis',
        'knowledge.incidents.columns.number' => 'Číslo',
        'knowledge.incidents.columns.title' => 'Název',
        'knowledge.incidents.columns.occurred_at' => 'Výskyt',
        'knowledge.incidents.columns.severity' => 'Závažnost',
        'knowledge.incidents.columns.status' => 'Stav',
        'knowledge.incidents.columns.affected_system' => 'Systém',
        'knowledge.incidents.filters.severity' => 'Závažnost',
        'knowledge.incidents.filters.status' => 'Stav',
        'knowledge.incidents.meta.occurred' => ':time (:zone)',
        'knowledge.incidents.actions.create' => 'Nový incident',
        'knowledge.incidents.actions.edit_details' => 'Upravit údaje',
        'knowledge.incidents.actions.details_heading' => 'Údaje incidentu',
        'knowledge.incidents.actions.details_submit' => 'Uložit údaje',
        'knowledge.incidents.notifications.created' => 'Incident :number vytvořen',
        'knowledge.incidents.notifications.details_saved' => 'Údaje incidentu uloženy',
        'knowledge.incidents.notifications.details_unchanged' => 'Údaje se nezměnily',
        'knowledge.incidents.empty.list_heading' => 'Zatím žádný incident',
        'knowledge.incidents.empty.list_description' => 'Zapište první incident a jeho průběh.',
        'knowledge.incidents.empty.archived_heading' => 'Žádný archivovaný incident',
        'knowledge.incidents.errors.occurred_at_required' => 'Vyplňte čas výskytu.',
        'knowledge.incidents.errors.occurred_at_invalid' => 'Čas výskytu není platné datum a čas.',
        'knowledge.incidents.errors.timezone_unknown' => 'Zvolte časové pásmo ze seznamu.',
        'knowledge.incidents.errors.severity_invalid' => 'Zvolte závažnost ze seznamu.',
        'knowledge.incidents.errors.status_invalid' => 'Zvolte stav ze seznamu.',
        'knowledge.incidents.errors.affected_system_required' => 'Vyplňte dotčený systém.',
        'knowledge.incidents.errors.affected_system_too_long' => 'Dotčený systém může mít nejvýše :max znaků.',
        'knowledge.incidents.errors.folder_not_allowed' => 'Incident nejde zařadit do složky.',
        'knowledge.incidents.errors.archived' => 'Archivovaný incident nejde měnit. Nejdřív ho obnovte.',

        'knowledge.incident_entries.fields.state' => 'Stav',
        'knowledge.incident_entries.fields.text' => 'Text',
        'knowledge.incident_entries.fields.occurred_at' => 'Čas',
        'knowledge.incident_entries.fields.taken_at' => 'Provedeno',
        'knowledge.incident_entries.fields.title' => 'Úkol',
        'knowledge.incident_entries.fields.details' => 'Podrobnosti',
        'knowledge.incident_entries.fields.due_date' => 'Termín',
        'knowledge.incident_entries.fields.status' => 'Stav',
        'knowledge.incident_entries.fields.task' => 'Úkol v Kokpitu',
        // Quick task 261204-7sg: the field labels of the guard lines of the details and follow-up to task dialogs.
        'knowledge.incident_entries.fields.affected_system' => 'Dotčený systém',
        'knowledge.incident_entries.fields.description' => 'Popis úkolu',
        'knowledge.incident_entries.actions.add_cause' => 'Přidat příčinu',
        'knowledge.incident_entries.actions.add_timeline' => 'Přidat záznam',
        'knowledge.incident_entries.actions.add_action' => 'Přidat krok',
        'knowledge.incident_entries.actions.add_follow_up' => 'Přidat následný úkol',
        'knowledge.incident_entries.actions.edit' => 'Upravit',
        'knowledge.incident_entries.actions.delete' => 'Smazat',
        'knowledge.incident_entries.actions.delete_heading' => 'Smazat záznam?',
        'knowledge.incident_entries.actions.delete_description' => 'Záznam se smaže a nejde vrátit. Historie incidentu si ponechá jen zmínku bez obsahu.',
        'knowledge.incident_entries.empty.causes' => 'Zatím žádná příčina',
        'knowledge.incident_entries.empty.timeline' => 'Zatím žádný záznam časové osy',
        'knowledge.incident_entries.empty.actions' => 'Zatím žádný provedený krok',
        'knowledge.incident_entries.empty.follow_ups' => 'Zatím žádný následný úkol',
        'knowledge.incident_entries.filters.overdue' => 'Po termínu',
        'knowledge.incident_entries.notifications.added' => 'Záznam přidán',
        'knowledge.incident_entries.notifications.saved' => 'Záznam uložen',
        'knowledge.incident_entries.notifications.unchanged' => 'Záznam se nezměnil',
        'knowledge.incident_entries.notifications.deleted' => 'Záznam smazán',
        'knowledge.incident_entries.notifications.failed' => 'Záznam se nepodařilo uložit. Nic se nezměnilo, zkuste to znovu.',
        'knowledge.incident_entries.errors.text_required' => 'Vyplňte text.',
        'knowledge.incident_entries.errors.text_too_long' => 'Text může mít nejvýše :max znaků.',
        'knowledge.incident_entries.errors.title_required' => 'Vyplňte název úkolu.',
        'knowledge.incident_entries.errors.title_too_long' => 'Název úkolu může mít nejvýše :max znaků.',
        'knowledge.incident_entries.errors.details_too_long' => 'Podrobnosti mohou mít nejvýše :max znaků.',
        'knowledge.incident_entries.errors.time_required' => 'Vyplňte čas.',
        'knowledge.incident_entries.errors.time_invalid' => 'Čas není platné datum a čas.',
        'knowledge.incident_entries.errors.due_date_invalid' => 'Termín není platné datum.',
        'knowledge.incident_entries.errors.state_invalid' => 'Zvolte stav ze seznamu.',
        'knowledge.incident_entries.errors.not_found' => 'Záznam už neexistuje. Obnovte stránku.',
        'knowledge.incident_entries.guard.blocking_heading' => 'Text obsahuje tajný údaj a nejde uložit',
        'knowledge.incident_entries.guard.ambiguous_heading' => 'Text může obsahovat tajný údaj',
        'knowledge.incident_entries.guard.ambiguous_body' => 'Zkontrolujte nálezy. Pokud text uložíte i tak, incident se označí jako citlivý.',
        'knowledge.incident_entries.guard.ambiguous_refused_body' => 'Úkol v projektu, který vidí klient, nejde s tímto nálezem vytvořit. Upravte text, nebo zvolte jiný projekt.',
        'knowledge.incident_entries.guard.finding' => ':field: :rule — řádek :line',
        'knowledge.incident_entries.guard.acknowledge' => 'Uložit i tak a označit incident jako citlivý',

        'knowledge.follow_up_task.action' => 'Vytvořit úkol',
        'knowledge.follow_up_task.heading' => 'Vytvořit úkol z následného úkolu',
        'knowledge.follow_up_task.description' => 'Název, popis a termín se zkopírují jednou. Pozdější změny úkolu se do incidentu nepropíšou.',
        'knowledge.follow_up_task.submit' => 'Vytvořit úkol',
        'knowledge.follow_up_task.fields.project' => 'Projekt',
        'knowledge.follow_up_task.fields.title' => 'Název úkolu',
        'knowledge.follow_up_task.fields.description' => 'Popis úkolu',
        'knowledge.follow_up_task.fields.due_date' => 'Termín',
        'knowledge.follow_up_task.project_missing' => 'Projekt incidentu nejde vybrat (je dokončený nebo archivovaný). Zvolte projekt.',
        'knowledge.follow_up_task.client_visible_warning' => 'Tento projekt vidí klient. Úkol uvidí i uživatelé klienta, proto do něj nepište interní podrobnosti incidentu.',
        'knowledge.follow_up_task.open_task' => 'Úkol :reference',
        'knowledge.follow_up_task.task_archived' => 'Úkol :reference je archivovaný',
        'knowledge.follow_up_task.task_missing' => 'Úkol už neexistuje',
        'knowledge.follow_up_task.notifications.created' => 'Úkol :reference vytvořen',
        'knowledge.follow_up_task.notifications.already_linked' => 'Úkol už existuje: :reference',

        'knowledge.incident_pages.model_label' => 'podstránka incidentu',
        'knowledge.incident_pages.plural_model_label' => 'podstránky incidentu',
        'knowledge.incident_pages.actions.create' => 'Přidat podstránku',
        'knowledge.incident_pages.actions.create_heading' => 'Nová podstránka',
        'knowledge.incident_pages.actions.create_submit' => 'Vytvořit podstránku',
        'knowledge.incident_pages.fields.type' => 'Typ',
        'knowledge.incident_pages.fields.title' => 'Název',
        'knowledge.incident_pages.empty' => 'Zatím žádná podstránka',
        'knowledge.incident_pages.breadcrumb_hub' => ':number · :title',
        'knowledge.incident_pages.errors.hub_archived' => 'K archivovanému incidentu nejde přidat podstránku.',
        'knowledge.incident_pages.errors.type_invalid' => 'Zvolte typ ze seznamu.',

        'knowledge.retrospectives.model_label' => 'retrospektiva',
        'knowledge.retrospectives.plural_model_label' => 'retrospektivy',
        'knowledge.retrospectives.default_title' => 'Retrospektiva :project',
        'knowledge.retrospectives.sections.description' => 'Popis a výstup',
        'knowledge.retrospectives.sections.went_well' => 'Co se povedlo',
        'knowledge.retrospectives.sections.learned' => 'Co jsme se naučili',
        'knowledge.retrospectives.sections.do_better' => 'Co udělat lépe',
        'knowledge.retrospectives.columns.project' => 'Projekt',
        'knowledge.retrospectives.columns.title' => 'Název',
        'knowledge.retrospectives.columns.edited_at' => 'Upraveno',
        'knowledge.retrospectives.actions.create' => 'Vytvořit retrospektivu',
        'knowledge.retrospectives.actions.open' => 'Otevřít retrospektivu',
        'knowledge.retrospectives.actions.open_live' => 'Otevřít živou retrospektivu',
        'knowledge.retrospectives.notifications.created' => 'Retrospektiva vytvořena',
        'knowledge.retrospectives.notifications.opened' => 'Projekt už má retrospektivu, otevírám ji',
        'knowledge.retrospectives.notifications.restore_refused_title' => 'Retrospektivu nejde obnovit',
        'knowledge.retrospectives.notifications.restore_refused_body' => 'Projekt už má živou retrospektivu. Archivujte ji, než obnovíte tuto.',
        'knowledge.retrospectives.empty.list_heading' => 'Zatím žádná retrospektiva',
        'knowledge.retrospectives.empty.list_description' => 'Retrospektivu vytvoříte tlačítkem na stránce projektu.',
        'knowledge.retrospectives.empty.archived_heading' => 'Žádná archivovaná retrospektiva',
        'knowledge.retrospectives.errors.project_not_selectable' => 'U archivovaného projektu nebo klienta nejde retrospektivu vytvořit.',
        'knowledge.retrospectives.errors.heading_in_section' => 'Sekce nesmí obsahovat řádek s nadpisem některé sekce.',
        'knowledge.retrospectives.errors.unclosed_fence' => 'Sekce obsahuje neuzavřený blok kódu. Uzavřete ho.',
        'knowledge.retrospectives.errors.nul_character' => 'Text obsahuje neplatný znak (NUL). Odstraňte ho a uložte znovu.',
        'knowledge.retrospectives.errors.too_long' => 'Retrospektiva je příliš dlouhá; zkraťte některou sekci.',
        'knowledge.retrospectives.guard.finding' => ':rule — sekce „:section“, řádek :line',

        'knowledge.overview.heading' => 'Přehled času',
        'knowledge.overview.worked' => 'Odpracováno',
        'knowledge.overview.billed' => 'Vyfakturováno',
        'knowledge.overview.unbilled' => 'Nevyfakturováno',
        'knowledge.overview.non_billable' => 'Nefakturovatelné',
        'knowledge.overview.estimate' => 'Odhad',
        'knowledge.overview.no_estimate' => 'Bez odhadu',
        'knowledge.overview.difference' => 'Proti odhadu',
        'knowledge.overview.over' => 'o :time více',
        'knowledge.overview.under' => 'o :time méně',
        'knowledge.overview.on_estimate' => 'přesně podle odhadu',
        'knowledge.overview.computed_at' => 'Spočítáno :time (:age)',
        'knowledge.overview.running_note' => 'Běžící časovač se započítá do okamžiku výpočtu.',
        'knowledge.overview.refresh' => 'Přepočítat',
        'knowledge.overview.refreshed' => 'Přehled času přepočítán',
    ];
}

dataset('phase 21 copy', fn (): array => array_map(
    static fn (string $key, string $text): array => [$key, $text],
    array_keys(phase21KnowledgeCopy()),
    phase21KnowledgeCopy(),
));

it('resolves every Phase 21 key to its agreed Czech wording', function (string $key, string $text): void {
    expect(__($key))->toBe($text);
})->with('phase 21 copy');

it('names the three knowledge menu entries Obecné znalosti, Incidenty and Retrospektivy', function (): void {
    expect(__('knowledge.navigation_group'))->toBe('Znalosti')
        ->and(__('knowledge.articles.navigation_label'))->toBe('Obecné znalosti')
        ->and(__('knowledge.incidents.navigation_label'))->toBe('Incidenty')
        ->and(__('knowledge.retrospectives.navigation_label'))->toBe('Retrospektivy');
});

it('leaves no Phase 21 knowledge string empty or equal to its own key', function (): void {
    $strings = Arr::dot(Arr::only(
        require lang_path('cs/knowledge.php'),
        ['incidents', 'incident_entries', 'follow_up_task', 'incident_pages', 'retrospectives', 'overview'],
    ));

    expect($strings)->not->toBe([]);

    foreach ($strings as $path => $text) {
        expect($text)->toBeString()->not->toBe('')->not->toBe('knowledge.'.$path);
    }
});

it('pins every Phase 21 knowledge string and no more', function (): void {
    $strings = Arr::dot(Arr::only(
        require lang_path('cs/knowledge.php'),
        ['incidents', 'incident_entries', 'follow_up_task', 'incident_pages', 'retrospectives', 'overview'],
    ));

    // The pinned table holds the navigation labels of the sections too, which are in the six sections above.
    expect(array_keys($strings))->toEqualCanonicalizing(
        array_map(
            static fn (string $key): string => substr($key, strlen('knowledge.')),
            array_merge(array_keys(phase21KnowledgeCopy()), [
                'knowledge.incidents.navigation_label',
                'knowledge.retrospectives.navigation_label',
            ]),
        ),
    );
});

it('keeps the time overview free of rates, prices and amounts', function (): void {
    $overview = Arr::dot(Arr::only(require lang_path('cs/knowledge.php'), ['overview']));

    expect($overview)->not->toBe([]);

    foreach ($overview as $path => $text) {
        foreach (['Kč', 'sazb', 'cen', 'částk'] as $word) {
            expect(mb_strtolower($text))->not->toContain(mb_strtolower($word), 'knowledge.'.$path.' mentions "'.$word.'"');
        }
    }
});

it('pins the fixed retrospective headings to the retrospective section labels in key order', function (): void {
    $labels = [];

    foreach (RetrospectiveSections::KEYS as $key) {
        $labels[$key] = __('knowledge.retrospectives.sections.'.$key);
    }

    expect(RetrospectiveSections::HEADINGS)->toBe($labels)
        ->and(array_keys(RetrospectiveSections::HEADINGS))->toBe(RetrospectiveSections::KEYS)
        ->and(array_values(RetrospectiveSections::HEADINGS))->toBe(['Popis a výstup', 'Co se povedlo', 'Co jsme se naučili', 'Co udělat lépe']);
});

it('gives every case of the Phase 21 enums its Czech label', function (): void {
    $labels = [
        IncidentSeverity::class => ['sev1' => 'SEV1', 'sev2' => 'SEV2', 'sev3' => 'SEV3', 'sev4' => 'SEV4'],
        IncidentStatus::class => ['open' => 'Otevřený', 'resolved' => 'Vyřešený', 'closed' => 'Uzavřený'],
        IncidentPageType::class => [
            'overview' => 'Přehled',
            'report' => 'Zpráva',
            'changes' => 'Změny',
            'runbook' => 'Runbook',
            'monitoring' => 'Monitoring',
            'tasks' => 'Úkoly',
        ],
        CauseState::class => ['hypothesis' => 'Hypotéza', 'confirmed' => 'Potvrzená', 'ruled_out' => 'Vyloučená'],
        FollowUpStatus::class => ['open' => 'Otevřený', 'done' => 'Hotový', 'cancelled' => 'Zrušený'],
    ];

    foreach ($labels as $enum => $expected) {
        $actual = [];

        foreach ($enum::cases() as $case) {
            $actual[$case->value] = $case->getLabel();

            // A missing translation would come back as the lookup key, which is never equal to the raw value.
            expect($case->getLabel())->not->toStartWith('enums.');
        }

        expect($actual)->toBe($expected);
    }
});

it('resolves the activity events and attribute labels of Phase 21', function (): void {
    $events = [
        'incident_entry_added' => 'Záznam incidentu přidán',
        'incident_entry_changed' => 'Záznam incidentu upraven',
        'incident_entry_removed' => 'Záznam incidentu smazán',
        'incident_details_changed' => 'Údaje incidentu upraveny',
        'follow_up_task_created' => 'Z následného úkolu vytvořen úkol',
        'retrospective_overview_refreshed' => 'Přehled času přepočítán',
    ];

    foreach ($events as $event => $text) {
        expect(__('kokpit.activity.events.'.$event))->toBe($text);
    }

    $attributes = [
        'incident_number' => 'Číslo incidentu',
        'occurred_at' => 'Čas výskytu',
        'occurred_timezone' => 'Časové pásmo',
        'severity' => 'Závažnost',
        'incident_status' => 'Stav incidentu',
        'page_type' => 'Typ podstránky',
    ];

    foreach ($attributes as $attribute => $text) {
        expect(__('kokpit.activity.attributes.knowledge_article.'.$attribute))->toBe($text);
    }
});

it('fills the placeholders of the Phase 21 strings', function (): void {
    expect(__('knowledge.incidents.notifications.created', ['number' => 'INC-12']))->toBe('Incident INC-12 vytvořen')
        ->and(__('knowledge.incident_entries.guard.finding', ['field' => 'Text', 'rule' => 'Token GitHub', 'line' => 3]))
        ->toBe('Text: Token GitHub — řádek 3')
        ->and(__('knowledge.retrospectives.guard.finding', ['rule' => 'Token GitHub', 'section' => 'Co se povedlo', 'line' => 2]))
        ->toBe('Token GitHub — sekce „Co se povedlo“, řádek 2')
        ->and(__('knowledge.overview.over', ['time' => '2 h']))->toBe('o 2 h více');
});

/*
 * Phase 23 (sharing with a client, the AI export and the Partner screens): the copy contract of plan 23-02 (R-23-02-6).
 * The groups `sharing`, `export` and `partner` are pinned key by key, so a drifting text, a new key or a missing key
 * fails here. The Partner group names no version, folder, tag, kind, author or sensitivity (PD-23-13), and no string of
 * the three groups names a change of kind (PD-23-1).
 */

/**
 * Every key of the three groups of Phase 23 with its agreed Czech text.
 *
 * @return array<string, string>
 */
function phase23KnowledgeCopy(): array
{
    return [
        'sharing.share_action' => 'Sdílet s klientem',
        'sharing.share_heading' => 'Sdílet článek s klientem?',
        'sharing.share_description' => 'Partner klienta :client uvidí tento článek tak, jak je teď, i po každé další úpravě, bez dalšího schvalování. Zobrazí se mu i obrázky v článku.',
        'sharing.share_submit' => 'Sdílet článek',
        'sharing.shared' => 'Článek je sdílený s klientem',
        'sharing.share_failed_title' => 'Sdílení se nepodařilo zapnout',
        'sharing.share_failed_body' => 'Článek už nesplňuje podmínky sdílení: musí to být obecný článek propojený s klientem a nesmí být citlivý.',
        'sharing.stop_action' => 'Ukončit sdílení',
        'sharing.stop_heading' => 'Ukončit sdílení článku?',
        'sharing.stop_description' => 'Partner klienta :client článek přestane vidět. Sdílení můžete kdykoli zapnout znovu.',
        'sharing.stop_submit' => 'Ukončit sdílení',
        'sharing.stopped' => 'Sdílení článku bylo ukončeno',
        'sharing.badge' => 'Sdíleno s klientem',
        'sharing.column' => 'Sdíleno',
        'sharing.column_tooltip' => 'Sdíleno s klientem',
        'sharing.helper_sensitive' => 'Článek je sdílený s klientem. Označením jako citlivý se sdílení ukončí.',
        'sharing.helper_client' => 'Článek je sdílený s klientem. Změna nebo odebrání klienta sdílení ukončí.',
        'sharing.withdrawn_title' => 'Sdílení článku bylo ukončeno',
        'sharing.withdrawn_sensitive' => 'Článek je označený jako citlivý, citlivý článek nejde sdílet s klientem.',
        'sharing.withdrawn_client' => 'Článek už není propojený s tímto klientem. Sdílení se nepřenáší na jiného klienta.',
        'sharing.withdrawn_mcp_title' => 'Zápis přes MCP ukončil sdílení článku',
        'sharing.withdrawn_mcp_content' => 'Název nebo text článku se změnil přes MCP. Zkontrolujte ho a pak ho případně sdílejte znovu.',
        'sharing.withdrawn_open' => 'Otevřít článek',
        'sharing.archive_description' => 'Archivovaný článek zmizí ze seznamu, ale zůstane uložený i s historií. Půjde ho obnovit. Klient ho po archivaci přestane vidět.',
        'sharing.restore_heading' => 'Obnovit článek?',
        'sharing.restore_description' => 'Článek byl sdílený s klientem. Po obnovení ho Partner klienta hned zase uvidí. Sdílení pak můžete ukončit na obrazovce článku.',
        'sharing.hidden_reason.client_archived' => 'klient je archivovaný',
        'sharing.hidden_reason.project_archived' => 'propojený projekt je archivovaný',
        'sharing.hidden_reason.project_hidden' => 'propojený projekt není viditelný pro klienta',
        'sharing.share_description_hidden' => 'Sdílení se zapne, ale Partner klienta :client článek zatím neuvidí: :reason. Jakmile tato překážka pomine, uvidí ho bez dalšího schvalování.',
        'sharing.badge_hidden' => 'Sdíleno s klientem, zatím ho nevidí: :reason',
        'sharing.restore_description_hidden' => 'Článek byl sdílený s klientem. Ani po obnovení ho Partner klienta zatím neuvidí: :reason. Sdílení můžete ukončit na obrazovce článku.',
        'sharing.version_restore_hidden' => 'Článek je sdílený s klientem, ale Partner ho zatím nevidí: :reason.',

        'export.action' => 'Kopírovat jako Markdown pro AI',
        'export.heading' => 'Markdown pro AI',
        'export.description' => 'Text článku s metadaty v záhlaví ve formátu YAML, připravený k vložení do AI nástroje. Obrázky jsou v textu jen odkazy, jejich obsah se nekopíruje.',
        'export.label' => 'Markdown s metadaty',
        'export.copy' => 'Kopírovat',
        'export.copied' => 'Markdown je zkopírovaný do schránky',
        'export.close' => 'Zavřít',
        'export.refused_title' => 'Obsah je teď citlivý',
        'export.refused_body' => 'Obsah byl mezitím označen jako citlivý. Otevřete akci znovu a potvrďte upozornění.',
        'export.sensitive_heading' => 'Kopírovat citlivý obsah do AI nástroje?',
        'export.sensitive_warning' => 'Tento obsah je citlivý: je označený jako citlivý, nebo patří k citlivému incidentu. Může obsahovat přístupové údaje nebo jiné důvěrné informace. Po potvrzení se zobrazí celý text pro AI a jeho vložením do AI nástroje opustí Kokpit.',
        'export.sensitive_confirm' => 'Rozumím, zobrazit text',
        'export.sensitive_cancel' => 'Zrušit',
        'export.sensitive_preview_description' => 'Citlivý obsah s metadaty v záhlaví ve formátu YAML. Vložte ho jen do AI nástroje, kterému svěřujete důvěrné informace. Obrázky jsou v textu jen odkazy, jejich obsah se nekopíruje.',

        'partner.navigation' => 'Znalosti',
        'partner.model_label' => 'Článek',
        'partner.plural_model_label' => 'Znalosti',
        'partner.columns.title' => 'Název',
        'partner.columns.project' => 'Projekt',
        'partner.columns.edited_at' => 'Změněno',
        'partner.empty_value' => '—',
        'partner.filter.title' => 'Název',
        'partner.filter.placeholder' => 'Část názvu',
        'partner.meta.changed' => 'Změněno :date',
        'partner.meta.project' => 'Projekt: :project',
        'partner.empty.heading' => 'Zatím tu nejsou žádné sdílené znalosti',
        'partner.empty.body' => 'Články, které pro vás správce zpřístupní, se objeví tady.',
        'partner.empty_filtered.heading' => 'Žádný článek neodpovídá filtru',
        'partner.empty_filtered.body' => 'Zkuste kratší část názvu.',
        'partner.empty_filtered.action' => 'Zrušit filtr',
        'partner.load_failed.heading' => 'Stránku se nepodařilo načíst',
        'partner.load_failed.body' => 'Na naší straně nastala chyba. Zkuste stránku načíst znovu. Pokud se to opakuje, dejte vědět správci.',
        'partner.load_failed.retry' => 'Zkusit znovu',
    ];
}

dataset('phase 23 copy', fn (): array => array_map(
    static fn (string $key, string $text): array => ['knowledge.'.$key, $text],
    array_keys(phase23KnowledgeCopy()),
    phase23KnowledgeCopy(),
));

it('resolves every Phase 23 key to its agreed Czech wording', function (string $key, string $text): void {
    expect(__($key))->toBe($text);
})->with('phase 23 copy');

it('holds exactly the keys of the Phase 23 dataset in the sharing, export and partner groups, no more and no fewer', function (): void {
    $strings = require lang_path('cs/knowledge.php');
    $actual = [];

    foreach (['sharing', 'export', 'partner'] as $group) {
        foreach (array_keys(Arr::dot($strings[$group])) as $key) {
            $actual[] = $group.'.'.$key;
        }
    }

    $expected = array_keys(phase23KnowledgeCopy());

    sort($actual, SORT_STRING);
    sort($expected, SORT_STRING);

    expect($actual)->toBe($expected);
});

it('leaves no Phase 23 string empty or equal to its key', function (string $key, string $text): void {
    expect(__($key))->not->toBe('')->and(__($key))->not->toBe($key)->and(trim($text))->not->toBe('');
})->with('phase 23 copy');

it('names no version, folder, tag, kind, author or sensitivity in any Partner string', function (): void {
    foreach (phase23KnowledgeCopy() as $key => $text) {
        if (! str_starts_with($key, 'partner.')) {
            continue;
        }

        expect(preg_match('/verz|složk|štítk|druh|autor|citliv/iu', __('knowledge.'.$key)))->toBe(0, "knowledge.{$key} must not name an internal of the article");
    }
});

it('fills the placeholders of the Phase 23 strings', function (): void {
    $share = __('knowledge.sharing.share_description', ['client' => 'Example client']);
    $stop = __('knowledge.sharing.stop_description', ['client' => 'Example client']);

    expect($share)->toContain('Partner klienta Example client uvidí')->and($share)->not->toContain(':client')
        ->and($stop)->toContain('Partner klienta Example client článek')->and($stop)->not->toContain(':client')
        ->and(__('knowledge.partner.meta.changed', ['date' => '29. 11. 2026']))->toBe('Změněno 29. 11. 2026')
        ->and(__('knowledge.partner.meta.project', ['project' => 'Example project']))->toBe('Projekt: Example project');
});

it('has no Phase 23 key or string that names a change of kind', function (): void {
    foreach (phase23KnowledgeCopy() as $key => $text) {
        expect(str_contains($key, 'kind'))->toBeFalse("the key {$key} must not name a kind")
            ->and(preg_match('/druh|změn\w*\s+typ|\bkind\b/iu', __('knowledge.'.$key)))->toBe(0, "knowledge.{$key} must not name a change of kind");
    }
});
