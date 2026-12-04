<?php

declare(strict_types=1);

return [

    'navigation_group' => 'Znalosti',

    'articles' => [
        'navigation_label' => 'Obecné znalosti',
        'model_label' => 'článek',
        'plural_model_label' => 'články',
    ],

    'fields' => [
        'title' => 'Název',
        'body' => 'Text článku',
        'sensitive' => 'Citlivý článek',
        'sensitive_helper' => 'Citlivý článek nepůjde sdílet s klientem a do AI nástroje ho zkopírujete jen po potvrzení upozornění. Označte ho, pokud text obsahuje přístupové údaje.',
    ],

    'tabs' => [
        'write' => 'Psaní',
        'preview' => 'Náhled',
    ],

    'editor' => [
        'task_list' => 'Seznam úkolů',
    ],

    // D-01 to D-03: the folder tree, its actions and the refusals of a move or a delete.
    'folders' => [
        'heading' => 'Složky',
        'tree_label' => 'Složky',
        'all' => 'Všechny články',
        'none' => 'Bez složky',
        'current_selection' => 'Složky: :name',
        'new' => 'Nová složka',
        'create_submit' => 'Vytvořit složku',
        'new_subfolder' => 'Nová podsložka',
        'rename' => 'Přejmenovat',
        'rename_heading' => 'Přejmenovat složku',
        'move' => 'Přesunout',
        'move_heading' => 'Přesunout složku',
        'delete' => 'Smazat',
        'delete_heading' => 'Smazat složku „:name“',
        'delete_description' => 'Složka je prázdná. Smazání nelze vrátit zpět.',
        'delete_submit' => 'Smazat složku',
        'name' => 'Název složky',
        'parent' => 'Nadřazená složka',
        'root' => 'Kořen (bez nadřazené složky)',
        'move_helper' => 'Strom může mít nejvýše :max úrovní. Složky, kam přesun nejde, nelze vybrat.',
        'expand' => 'Rozbalit :name',
        'collapse' => 'Sbalit :name',
        'menu' => 'Akce složky :name',
        'chip' => 'Složka: :path (včetně podsložek)',
        'chip_remove' => 'Zrušit filtr složky',
        'contents_articles' => '{1} :count článek (včetně archivovaných)|[2,4] :count články (včetně archivovaných)|[5,*] :count článků (včetně archivovaných)',
        'contents_folders' => '{1} :count podsložku|[2,4] :count podsložky|[5,*] :count podsložek',
        'contents_join' => ':articles a :folders',
        'empty_heading' => 'Zatím tu nejsou žádné složky.',
        'empty_body' => 'Složky řadí články do stromu. Vytvořte první.',
        'notifications' => [
            'created' => 'Složka byla vytvořena',
            'renamed' => 'Složka byla přejmenována',
            'moved' => 'Složka byla přesunuta',
            'deleted' => 'Složka byla smazána',
            'missing' => 'Složka už neexistuje. Strom se načetl znovu.',
        ],
        'errors' => [
            'name_required' => 'Vyplňte název složky.',
            'name_taken' => 'Složka s tímto názvem už na stejné úrovni existuje.',
            'name_too_long' => 'Název složky může mít nejvýše :max znaků.',
            'create_depth' => 'Sem už podsložku přidat nejde: strom může mít nejvýše :max úrovní.',
            'move_title' => 'Složku se nepodařilo přesunout',
            'cycle' => 'Složku nelze přesunout do sebe ani do její vlastní podsložky.',
            'depth' => 'Složku nelze přesunout sem: strom by byl hlubší než :max úrovní. Složka s podsložkami se počítá i s nimi.',
            'delete_title' => 'Složku nelze smazat.',
            'not_empty' => 'Složka není prázdná: obsahuje :contents. Přesuňte obsah jinam a zkuste to znovu.',
        ],
    ],

    // D-04, D-05: knowledge tags, kept apart from the client tags.
    'tags' => [
        'label' => 'Štítky',
        'helper' => 'Štítky znalostí jsou oddělené od štítků klientů.',
        'filter_indicator' => 'Všechny štítky: :tags',
        'errors' => [
            'too_long' => 'Štítek může mít nejvýše :max znaků.',
            'too_many' => 'Článek může mít nejvýše :max štítků.',
        ],
    ],

    // D-06, D-07: the classification of an article and the Knowledge tab of a client and a project.
    'links' => [
        'section' => 'Zařazení',
        'folder' => 'Složka',
        'folder_placeholder' => 'Bez složky',
        'client' => 'Klient',
        'client_placeholder' => 'Bez klienta',
        'project' => 'Projekt',
        'project_placeholder' => 'Bez projektu',
        'project_needs_client' => 'Nejdřív vyberte klienta.',
        'errors' => [
            'folder_missing' => 'Vybraná složka už neexistuje.',
            'client_missing' => 'Vybraný klient už neexistuje.',
            'project_mismatch' => 'Vybraný projekt nepatří k vybranému klientovi.',
        ],
        'tab' => [
            'title' => 'Znalosti',
            'add' => 'Přidat článek',
            'empty_heading' => 'Zatím tu nejsou žádné články.',
            'empty_client' => 'K tomuto klientovi zatím není připojený žádný článek.',
            'empty_project' => 'K tomuto projektu zatím není připojený žádný článek.',
        ],
    ],

    'columns' => [
        'title' => 'Název',
        'version' => 'Verze',
        'edited_at' => 'Naposledy upraveno',
        'sensitive' => 'Citlivý',
        'sensitive_tooltip' => 'Citlivý článek',
        'folder' => 'Složka',
        'tags' => 'Štítky',
        'project' => 'Projekt',
    ],

    'filters' => [
        'show_archived' => 'Zobrazit archivované',
    ],

    'badges' => [
        'sensitive' => 'Citlivý',
        'archived' => 'Archivováno',
    ],

    'meta' => [
        'version' => 'Verze :version',
        'edited_at' => 'Naposledy upraveno :date',
    ],

    'actions' => [
        'create' => 'Nový článek',
        'create_submit' => 'Vytvořit článek',
        'save_submit' => 'Uložit změny',
        'cancel_create' => 'Zrušit vytvoření',
        'cancel_edit' => 'Zrušit úpravy',
        'edit' => 'Upravit článek',
        'archive' => 'Archivovat článek',
        'archive_heading' => 'Archivovat článek?',
        'archive_description' => 'Archivovaný článek zmizí ze seznamu, ale zůstane uložený i s historií. Půjde ho obnovit.',
        'restore' => 'Obnovit článek',
        'save_anyway' => 'Uložit článek i přesto',
        'load_current' => 'Načíst aktuální verzi',
    ],

    'empty' => [
        'list_heading' => 'Zatím tu nejsou žádné články',
        'list_description' => 'Napište první článek, třeba postup nebo poznámky k nastavení.',
        'archived_heading' => 'Žádné archivované články',
        'body' => 'Článek zatím nemá žádný text.',
        'preview' => 'Není co zobrazit. Napište text na kartě Psaní.',
        'folder_heading' => 'V této složce zatím nic není.',
        'folder_body' => 'Zařaďte sem článek v jeho úpravách nebo napište nový.',
        'unfiled_heading' => 'Žádné nezařazené články.',
        'unfiled_body' => 'Články bez složky se zobrazí tady.',
        'filtered_heading' => 'Žádný článek neodpovídá filtrům.',
        'filtered_body' => 'Zrušte filtr nebo vyberte jiné štítky.',
        'reset_filters' => 'Zrušit filtry',
    ],

    'notifications' => [
        'saved' => 'Článek byl uložen jako verze :version',
        'saved_sensitive' => 'Článek byl uložen jako verze :version a označen jako citlivý',
        'unchanged' => 'Nic se nezměnilo, nová verze nevznikla.',
        'sensitivity_changed' => 'Označení citlivosti bylo uloženo, nová verze nevznikla.',
        'archived' => 'Článek byl archivován',
        'restored' => 'Článek byl obnoven',
        'stale_title' => 'Článek mezitím někdo změnil',
        'stale_body' => 'Váš text zůstal v editoru, aby ho šlo zkopírovat. Načtěte aktuální verzi a změny sloučte ručně.',
        'write_failed_title' => 'Článek se nepodařilo uložit',
        'write_failed_body' => 'Váš text zůstal v editoru, aby ho šlo zkopírovat. Zkuste článek uložit znovu.',
        'archived_meanwhile_title' => 'Článek byl mezitím archivován',
        'archived_meanwhile_body' => 'Váš text zůstal v editoru, aby ho šlo zkopírovat. Článek nejprve obnovte a změny pak uložte znovu.',
        'classification_changed' => 'Zařazení článku bylo uloženo, nová verze nevznikla.',
        'stale_redacted_title' => 'Text článku byl mezitím změněn nebo redigován',
        'stale_redacted_body' => 'Uložení se neprovedlo, aby se do článku nevrátil redigovaný text. Znovu otevřete článek a zkontrolujte změny.',
    ],

    'guard' => [
        'blocking_heading' => 'Text obsahuje tajný údaj a nelze ho uložit',
        'blocking_body' => 'Odstraňte nebo nahraďte údaj na uvedených řádcích a uložte znovu.',
        'ambiguous_heading' => 'Text může obsahovat tajný údaj',
        'ambiguous_body' => 'Zkontrolujte uvedené řádky. Pokud je to v pořádku, uložte i přesto. Článek se pak označí jako citlivý.',
        'finding' => ':rule — řádek :line',
        'finding_without_line' => ':rule',
        'field_refused' => 'Text obsahuje možný tajný údaj (:findings). Odstraňte ho a uložte znovu.',

        // One label per case of App\Domain\Knowledge\Guard\SecretRule, keyed by its value.
        'rules' => [
            'pem_private_key' => 'Soukromý klíč (PEM)',
            'aws_access_key' => 'Přístupový klíč AWS',
            'stripe_secret' => 'Token Stripe',
            'stripe_test_key' => 'Testovací klíč Stripe',
            'github_token' => 'Token GitHub',
            'jwt' => 'Token JWT',
            'url_credentials' => 'Adresa s přihlašovacími údaji',
            'password_assignment' => 'Možné heslo (password=)',
            'high_entropy_string' => 'Dlouhý náhodný řetězec',
            'scan_failed' => 'Kontrolu tajných údajů nešlo dokončit',
        ],
    ],

    'errors' => [
        'title_required' => 'Vyplňte název článku.',
        'title_too_long' => 'Název může mít nejvýše :max znaků.',
        'body_too_long' => 'Text článku může mít nejvýše :max znaků.',
        'nul_character' => 'Text obsahuje neplatný znak (NUL). Odstraňte ho a uložte znovu.',
    ],

    'render' => [
        'callouts' => [
            'note' => 'Poznámka',
            'tip' => 'Tip',
            'important' => 'Důležité',
            'warning' => 'Varování',
            'caution' => 'Pozor',
        ],

        'code' => [
            'copy' => 'Kopírovat kód',
            'copied' => 'Zkopírováno',
            'copy_failed' => 'Kopírování se nezdařilo',
            'label' => 'Kód: :language',
            'label_plain' => 'Kód',
        ],

        'task' => [
            'done' => 'Hotovo:',
            'open' => 'Nehotovo:',
        ],

        // D-19: the fallback of an image that is foreign, unknown or deleted and has no alt text.
        'image' => [
            'missing' => 'Obrázek není k dispozici',
        ],
    ],

    // D-08, D-10: the history page (the Versions tab of the article).
    'versions' => [
        'navigation' => 'Verze',
        'title' => 'Verze článku „:title“',
        'version_label' => 'Verze :n',
        'columns' => [
            'version' => 'Verze',
            'author' => 'Autor',
            'created_at' => 'Vytvořeno',
            'markers' => 'Značky',
        ],
        'badges' => [
            'current' => 'Aktuální',
            'restored_from' => 'Obnoveno z verze :n',
            'redacted' => 'Redigováno',
        ],
        'actions' => [
            'view' => 'Zobrazit verzi',
            'compare_previous' => 'Porovnat s předchozí',
            'more' => 'Další akce',
            'back' => 'Zpět na verze',
            'view_current' => 'Zobrazit aktuální verzi',
        ],
        'meta' => 'Verze :n · :author · :date',
        'callouts' => [
            'old' => 'Toto je starší verze. Aktuální je verze :current.',
            'redacted_heading' => 'Tato verze byla redigována',
            'redacted_body' => 'Část textu, nebo celý text, byl nahrazen značkou [REDIGOVÁNO].',
            'archived' => 'Článek je archivovaný. Chcete-li verzi obnovit, nejdřív článek obnovte.',
        ],
    ],

    // D-09: the unified line diff of two versions.
    'diff' => [
        'title' => 'Rozdíl verzí',
        'from' => 'Z verze',
        'to' => 'Na verzi',
        'option' => 'Verze :n · :date',
        'summary' => 'Přidáno :added, odstraněno :removed řádků',
        'title_unchanged' => 'Název se nezměnil: :title',
        'caption' => 'Rozdíl mezi verzí :from a verzí :to',
        'column_old' => 'Řádek ve verzi :from',
        'column_new' => 'Řádek ve verzi :to',
        'column_marker' => 'Změna',
        'column_text' => 'Text',
        'added' => 'Přidáno:',
        'removed' => 'Odstraněno:',
        'collapsed' => 'Nezměněných řádků: :count',
        'truncated' => 'Rozdíl je příliš dlouhý, zobrazeno prvních :max řádků.',
        'identical' => 'Obě verze mají stejný text.',
        'same_version' => 'Vybrali jste stejnou verzi. Zvolte dvě různé verze.',
        'too_large' => 'Verze se liší příliš na to, aby šly porovnat po řádcích. Otevřete každou zvlášť.',
        'view_to' => 'Zobrazit verzi :n',
    ],

    // D-11: restoring a version as a new version.
    'restore' => [
        'action' => 'Obnovit tuto verzi',
        'heading' => 'Obnovit verzi :from?',
        'description' => 'Název a text se vrátí na stav verze :from a uloží se jako nová verze :next. Žádná verze se nesmaže.',
        'diff_caption' => 'Změny oproti aktuální verzi :current',
        'submit' => 'Obnovit jako novou verzi',
        'submit_anyway' => 'Obnovit i přesto',
        'cancel' => 'Zrušit',
        'identical' => 'Tato verze se shoduje s aktuálním textem. Nová verze nevznikne.',
        'blocking_heading' => 'Verzi nelze obnovit, obsahuje tajný údaj',
        'blocking_body' => 'Redigujte tajný údaj v této verzi a obnovte ji znovu.',
        'ambiguous_heading' => 'Obnovovaná verze může obsahovat tajný údaj',
        'ambiguous_body' => 'Zkontrolujte uvedené řádky. Pokud je to v pořádku, obnovte verzi i přesto. Článek se pak označí jako citlivý.',
        'redact_link' => 'Redigovat verzi',
        'notifications' => [
            'restored' => 'Verze :from byla obnovena jako verze :next',
            'restored_sensitive' => 'Verze :from byla obnovena jako verze :next a článek byl označen jako citlivý',
            'stale_title' => 'Článek mezitím někdo změnil',
            'stale_body' => 'Aktuální text článku se mezitím změnil. Zavřete okno, znovu otevřete obnovení a zkontrolujte změny.',
        ],
    ],

    // D-12, D-13: redacting a stored version.
    'redact' => [
        'action' => 'Redigovat verzi',
        'heading' => 'Redigovat verzi :n',
        'irreversible_heading' => 'Redigování nelze vrátit zpět',
        'irreversible_body' => 'Vybraný text se v uložené verzi nenávratně přepíše značkou [REDIGOVÁNO]. Zobrazení, rozdíl i obnovení této verze pak použijí upravený text.',
        'rotate_heading' => 'Skutečné řešení je tajný údaj změnit',
        'rotate_body' => 'Redigování odstraní jen kopii z Kokpitu. Únik vždy řešte změnou nebo zneplatněním údaje u jeho vydavatele (heslo, klíč, token).',
        'later_versions_keep' => 'Pozdější verze, které obsahují stejný text, si ho ponechají, dokud každou z nich neredigujete zvlášť.',
        'current_body' => 'Tato verze je aktuální: redigování se projeví i v aktuálním textu článku.',
        'source_label' => 'Text verze s čísly řádků',
        'source_truncated' => 'Zobrazeno prvních :max řádků. Další řádky lze vybrat podle jejich čísla.',
        'scope' => 'Rozsah',
        'scope_lines' => 'Jen vybrané řádky',
        'scope_whole' => 'Celý text verze',
        'scope_helper' => 'U soukromého klíče zvolte raději celý text verze. Název verze se nerediguje.',
        'lines' => 'Čísla řádků',
        'lines_helper' => 'Čísla oddělte čárkou, rozsah zapište pomlčkou, například 3, 7-9.',
        'reason' => 'Důvod redigování',
        'reason_helper' => 'Do protokolu změn se zapíše jen to, že důvod existuje, ne jeho text. Nepište do něj tajný údaj.',
        'submit' => 'Redigovat verzi',
        'cancel' => 'Zrušit',
        'errors' => [
            'lines_required' => 'Vyberte alespoň jeden řádek.',
            'lines_invalid' => 'Zapište čísla řádků, například 3, 7-9.',
            'line_missing' => 'Řádek :n ve verzi neexistuje.',
            'nothing_to_redact' => 'Vybrané řádky jsou prázdné nebo už redigované, není co redigovat.',
            'too_long' => 'Po nahrazení značkou by byl text verze delší než :max znaků. Zvolte celý text verze.',
            'reason_required' => 'Vyplňte důvod redigování.',
            'reason_too_long' => 'Důvod může mít nejvýše :max znaků.',
        ],
        'notifications' => [
            'redacted' => 'Verze :n byla redigována',
            'key_extended' => 'Výběr se rozšířil na celý soukromý klíč (řádky :from–:to).',
            'remaining_title' => 'Ve verzi může dál zůstat tajný údaj',
            'remaining_body' => 'Kontrola po redigování našla: :findings. Zvažte redigování celého textu verze.',
            'failed_title' => 'Verzi se nepodařilo redigovat',
            'failed_body' => 'Nic se nezměnilo. Zkuste to znovu.',
        ],
    ],

    // Phase 20 (IMG-01, IMG-02, D-05, D-19): the editor, the upload refusals, the secret notice, the save refusal,
    // the Obrázky manager and the delete modal. The wording is the UI-SPEC copywriting contract.
    'images' => [
        'editor' => [
            'insert' => 'Vložit obrázek',
            'uploading' => 'Nahrávám obrázek…',
            'done' => 'Obrázek byl vložen',
        ],

        'notice' => 'Obrázek může obsahovat tajné údaje a jeho obsah nejde automaticky zkontrolovat. Pokud ano, označte článek jako citlivý.',

        'errors' => [
            'title' => 'Obrázek nebyl nahrán',
            'not_an_image' => 'Soubor není podporovaný obrázek. Použijte PNG, JPEG, WebP nebo GIF.',
            'svg' => 'SVG se nenahrává, protože může obsahovat skripty. Použijte PNG, JPEG, WebP nebo GIF.',
            'too_large' => 'Soubor má více než 10 MB. Zmenšete ho a nahrajte znovu.',
            'too_many_pixels' => 'Obrázek má příliš mnoho pixelů. Zmenšete ho a nahrajte znovu.',
            'animated' => 'Animované GIFy se nepodporují. Nahrajte statický obrázek nebo jeden snímek.',
            'failed' => 'Obrázek se nepodařilo zpracovat. Zkuste to znovu.',
            'foreign_reference' => 'Text odkazuje na obrázek jiného článku. Obrázky nejde sdílet mezi články. Nahrajte ho do tohoto článku znovu.',
        ],

        'manager' => [
            'heading' => 'Obrázky',
            'columns' => [
                'preview' => 'Náhled',
                'file' => 'Soubor',
                'dimensions' => 'Rozměry',
                'size' => 'Velikost',
                'uploaded_at' => 'Nahráno',
                'usage' => 'Použití',
            ],
            'dimensions' => ':width × :height px',
            'usage' => [
                'current' => 'V aktuálním textu',
                'older' => 'Jen ve starších verzích',
                'unused' => 'Nepoužitý',
            ],
            'empty_heading' => 'Článek zatím nemá žádné obrázky',
            'empty_body' => 'Vložte obrázek v editoru tlačítkem, vložením ze schránky nebo přetažením.',
        ],

        'delete' => [
            'action' => 'Smazat navždy',
            'heading' => 'Smazat obrázek navždy?',
            'irreversible' => 'Obrázek se okamžitě odstraní z úložiště. Všechny odkazy na něj v aktuálním textu i ve všech verzích se pak zobrazí jen jako popisek. Smazání nelze vrátit zpět.',
            'rotate' => 'Smazání odstraní jen kopii z Kokpitu. Pokud obrázek obsahoval tajný údaj, změňte nebo zneplatněte ho i u jeho vydavatele (heslo, klíč, token).',
            'reason' => 'Důvod smazání',
            'reason_helper' => 'Do protokolu změn se zapíše jen to, že důvod existuje, ne jeho text. Nepište do něj tajný údaj.',
            'errors' => [
                'reason_required' => 'Vyplňte důvod smazání.',
                'reason_too_long' => 'Důvod může mít nejvýše :max znaků.',
            ],
            'submit' => 'Smazat obrázek navždy',
            'cancel' => 'Zrušit',
            'notifications' => [
                'deleted' => 'Obrázek byl smazán',
                'failed' => 'Obrázek se nepodařilo smazat. Nic se nezměnilo, zkuste to znovu.',
            ],
        ],
    ],

    // Phase 21 (NAV-01, INC-*, RETRO-*): the copy of the incident, retrospective and time-overview screens.
    // Every string of the phase lives here and in lang/cs/enums.php and lang/cs/kokpit.php (R-21-03-1 to R-21-03-3).
    'incidents' => [
        'navigation_label' => 'Incidenty',
        'model_label' => 'incident',
        'plural_model_label' => 'incidenty',

        'fields' => [
            'occurred_at' => 'Čas výskytu',
            'occurred_at_helper' => 'Místní čas ve zvoleném časovém pásmu.',
            'occurred_timezone' => 'Časové pásmo',
            'severity' => 'Závažnost',
            'status' => 'Stav',
            'affected_system' => 'Dotčený systém',
            'affected_system_helper' => 'Krátký název, například Fakturace nebo Web.',
        ],

        'sections' => [
            'details' => 'Údaje incidentu',
            'causes' => 'Příčiny',
            'timeline' => 'Časová osa',
            'actions' => 'Provedené kroky',
            'follow_ups' => 'Následné úkoly',
            'pages' => 'Podstránky',
            'description' => 'Popis',
        ],

        'columns' => [
            'number' => 'Číslo',
            'title' => 'Název',
            'occurred_at' => 'Výskyt',
            'severity' => 'Závažnost',
            'status' => 'Stav',
            'affected_system' => 'Systém',
        ],

        'filters' => [
            'severity' => 'Závažnost',
            'status' => 'Stav',
        ],

        'meta' => [
            'occurred' => ':time (:zone)',
        ],

        'actions' => [
            'create' => 'Nový incident',
            'edit_details' => 'Upravit údaje',
            'details_heading' => 'Údaje incidentu',
            'details_submit' => 'Uložit údaje',
        ],

        'notifications' => [
            'created' => 'Incident :number vytvořen',
            'details_saved' => 'Údaje incidentu uloženy',
            'details_unchanged' => 'Údaje se nezměnily',
        ],

        'empty' => [
            'list_heading' => 'Zatím žádný incident',
            'list_description' => 'Zapište první incident a jeho průběh.',
            'archived_heading' => 'Žádný archivovaný incident',
        ],

        'errors' => [
            'occurred_at_required' => 'Vyplňte čas výskytu.',
            'occurred_at_invalid' => 'Čas výskytu není platné datum a čas.',
            'timezone_unknown' => 'Zvolte časové pásmo ze seznamu.',
            'severity_invalid' => 'Zvolte závažnost ze seznamu.',
            'status_invalid' => 'Zvolte stav ze seznamu.',
            'affected_system_required' => 'Vyplňte dotčený systém.',
            'affected_system_too_long' => 'Dotčený systém může mít nejvýše :max znaků.',
            'folder_not_allowed' => 'Incident nejde zařadit do složky.',
            'archived' => 'Archivovaný incident nejde měnit. Nejdřív ho obnovte.',
        ],
    ],

    'incident_entries' => [
        'fields' => [
            'state' => 'Stav',
            'text' => 'Text',
            'occurred_at' => 'Čas',
            'taken_at' => 'Provedeno',
            'title' => 'Úkol',
            'details' => 'Podrobnosti',
            'due_date' => 'Termín',
            'status' => 'Stav',
            'task' => 'Úkol v Kokpitu',
            'affected_system' => 'Dotčený systém',
            'description' => 'Popis úkolu',
        ],

        'actions' => [
            'add_cause' => 'Přidat příčinu',
            'add_timeline' => 'Přidat záznam',
            'add_action' => 'Přidat krok',
            'add_follow_up' => 'Přidat následný úkol',
            'edit' => 'Upravit',
            'delete' => 'Smazat',
            'delete_heading' => 'Smazat záznam?',
            'delete_description' => 'Záznam se smaže a nejde vrátit. Historie incidentu si ponechá jen zmínku bez obsahu.',
        ],

        'empty' => [
            'causes' => 'Zatím žádná příčina',
            'timeline' => 'Zatím žádný záznam časové osy',
            'actions' => 'Zatím žádný provedený krok',
            'follow_ups' => 'Zatím žádný následný úkol',
        ],

        'filters' => [
            'overdue' => 'Po termínu',
        ],

        'notifications' => [
            'added' => 'Záznam přidán',
            'saved' => 'Záznam uložen',
            'unchanged' => 'Záznam se nezměnil',
            'deleted' => 'Záznam smazán',
            'failed' => 'Záznam se nepodařilo uložit. Nic se nezměnilo, zkuste to znovu.',
        ],

        'errors' => [
            'text_required' => 'Vyplňte text.',
            'text_too_long' => 'Text může mít nejvýše :max znaků.',
            'title_required' => 'Vyplňte název úkolu.',
            'title_too_long' => 'Název úkolu může mít nejvýše :max znaků.',
            'details_too_long' => 'Podrobnosti mohou mít nejvýše :max znaků.',
            'time_required' => 'Vyplňte čas.',
            'time_invalid' => 'Čas není platné datum a čas.',
            'due_date_invalid' => 'Termín není platné datum.',
            'state_invalid' => 'Zvolte stav ze seznamu.',
            'not_found' => 'Záznam už neexistuje. Obnovte stránku.',
        ],

        'guard' => [
            'blocking_heading' => 'Text obsahuje tajný údaj a nejde uložit',
            'ambiguous_heading' => 'Text může obsahovat tajný údaj',
            'ambiguous_body' => 'Zkontrolujte nálezy. Pokud text uložíte i tak, incident se označí jako citlivý.',
            'ambiguous_refused_body' => 'Úkol v projektu, který vidí klient, nejde s tímto nálezem vytvořit. Upravte text, nebo zvolte jiný projekt.',
            'finding' => ':field: :rule — řádek :line',
            'acknowledge' => 'Uložit i tak a označit incident jako citlivý',
        ],
    ],

    'follow_up_task' => [
        'action' => 'Vytvořit úkol',
        'heading' => 'Vytvořit úkol z následného úkolu',
        'description' => 'Název, popis a termín se zkopírují jednou. Pozdější změny úkolu se do incidentu nepropíšou.',
        'submit' => 'Vytvořit úkol',

        'fields' => [
            'project' => 'Projekt',
            'title' => 'Název úkolu',
            'description' => 'Popis úkolu',
            'due_date' => 'Termín',
        ],

        'project_missing' => 'Projekt incidentu nejde vybrat (je dokončený nebo archivovaný). Zvolte projekt.',
        'client_visible_warning' => 'Tento projekt vidí klient. Úkol uvidí i uživatelé klienta, proto do něj nepište interní podrobnosti incidentu.',
        'open_task' => 'Úkol :reference',
        'task_archived' => 'Úkol :reference je archivovaný',
        'task_missing' => 'Úkol už neexistuje',

        'notifications' => [
            'created' => 'Úkol :reference vytvořen',
            'already_linked' => 'Úkol už existuje: :reference',
        ],
    ],

    'incident_pages' => [
        'model_label' => 'podstránka incidentu',
        'plural_model_label' => 'podstránky incidentu',

        'actions' => [
            'create' => 'Přidat podstránku',
            'create_heading' => 'Nová podstránka',
            'create_submit' => 'Vytvořit podstránku',
        ],

        'fields' => [
            'type' => 'Typ',
            'title' => 'Název',
        ],

        'empty' => 'Zatím žádná podstránka',
        'breadcrumb_hub' => ':number · :title',

        'errors' => [
            'hub_archived' => 'K archivovanému incidentu nejde přidat podstránku.',
            'type_invalid' => 'Zvolte typ ze seznamu.',
        ],
    ],

    'retrospectives' => [
        'navigation_label' => 'Retrospektivy',
        'model_label' => 'retrospektiva',
        'plural_model_label' => 'retrospektivy',
        'default_title' => 'Retrospektiva :project',

        // The four fixed sections (D-17). Stored bodies hold these headings as typed here; the constants of
        // App\Domain\Knowledge\Support\RetrospectiveSections::HEADINGS are pinned to these strings by the language test.
        'sections' => [
            'description' => 'Popis a výstup',
            'went_well' => 'Co se povedlo',
            'learned' => 'Co jsme se naučili',
            'do_better' => 'Co udělat lépe',
        ],

        'columns' => [
            'project' => 'Projekt',
            'title' => 'Název',
            'edited_at' => 'Upraveno',
        ],

        'actions' => [
            'create' => 'Vytvořit retrospektivu',
            'open' => 'Otevřít retrospektivu',
            'open_live' => 'Otevřít živou retrospektivu',
        ],

        'notifications' => [
            'created' => 'Retrospektiva vytvořena',
            'opened' => 'Projekt už má retrospektivu, otevírám ji',
            'restore_refused_title' => 'Retrospektivu nejde obnovit',
            'restore_refused_body' => 'Projekt už má živou retrospektivu. Archivujte ji, než obnovíte tuto.',
        ],

        'empty' => [
            'list_heading' => 'Zatím žádná retrospektiva',
            'list_description' => 'Retrospektivu vytvoříte tlačítkem na stránce projektu.',
            'archived_heading' => 'Žádná archivovaná retrospektiva',
        ],

        'errors' => [
            'project_not_selectable' => 'U archivovaného projektu nebo klienta nejde retrospektivu vytvořit.',
            'heading_in_section' => 'Sekce nesmí obsahovat řádek s nadpisem některé sekce.',
            'unclosed_fence' => 'Sekce obsahuje neuzavřený blok kódu. Uzavřete ho.',
            'nul_character' => 'Text obsahuje neplatný znak (NUL). Odstraňte ho a uložte znovu.',
            'too_long' => 'Retrospektiva je příliš dlouhá; zkraťte některou sekci.',
        ],

        'guard' => [
            'finding' => ':rule — sekce „:section“, řádek :line',
        ],
    ],

    // RETRO-03, D-18: the time overview of a retrospective speaks only of time, never of a rate, a price or an amount.
    'overview' => [
        'heading' => 'Přehled času',
        'worked' => 'Odpracováno',
        'billed' => 'Vyfakturováno',
        'unbilled' => 'Nevyfakturováno',
        'non_billable' => 'Nefakturovatelné',
        'estimate' => 'Odhad',
        'no_estimate' => 'Bez odhadu',
        'difference' => 'Proti odhadu',
        'over' => 'o :time více',
        'under' => 'o :time méně',
        'on_estimate' => 'přesně podle odhadu',
        'computed_at' => 'Spočítáno :time (:age)',
        'running_note' => 'Běžící časovač se započítá do okamžiku výpočtu.',
        'refresh' => 'Přepočítat',
        'refreshed' => 'Přehled času přepočítán',
    ],

    // SRCH-01 to SRCH-04, D-13 to D-16: the knowledge search page. The kind, page type and section labels are not
    // repeated here: they come from `enums.article_kind`, `enums.incident_page_type` and `knowledge.incidents.sections`.
    'search' => [
        'navigation' => 'Hledání',
        'title' => 'Hledání ve znalostech',
        'query_label' => 'Hledaný text',
        'query_placeholder' => 'Článek, incident, cesta nebo příkaz',
        'submit' => 'Hledat v znalostech',
        'reset' => 'Zrušit hledání',

        'filters' => [
            'kind' => 'Druh',
            'tags' => 'Štítky',
            'folder' => 'Složka',
            'client' => 'Klient',
            'project' => 'Projekt',
        ],

        'placeholders' => [
            'kind' => 'Všechny druhy',
            'tags' => 'Všechny štítky',
            'folder' => 'Všechny složky',
            'client' => 'Všichni klienti',
            'project' => 'Všechny projekty',
        ],

        'folder_helper' => 'Včetně podsložek.',

        'help' => [
            'heading' => 'Jak hledat',
            'lines' => [
                'Na diakritice ani velikosti písmen nezáleží: „zlutoucky“ najde „žluťoučký“.',
                'Stačí začátek slova: „konfig“ najde „konfigurace“. Každé další slovo výsledky zúží.',
                'Cesty a příkazy se hledají od 3 znaků: „nginx“ najde i /etc/nginx/nginx.conf.',
                'Incident najdete podle čísla, například INC-0042.',
                'Archivované články se nehledají. Najdete je a obnovíte v seznamu.',
            ],
        ],

        'recent_heading' => 'Naposledy změněné znalosti',
        'filtered_heading' => 'Znalosti podle filtrů',
        'count' => '{1} Nalezen :count výsledek|[2,4] Nalezeny :count výsledky|[5,*] Nalezeno :count výsledků',
        'section_match' => 'Shoda v: :section',
        'no_folder' => 'Bez složky',
        'client_sr' => 'Klient',
        'project_sr' => 'Projekt',

        'notices' => [
            'short' => 'Krátký dotaz hledá jen začátky slov. Cesty a příkazy se hledají od 3 znaků.',
            'no_words' => 'Zadejte alespoň jedno slovo nebo číslo.',
        ],

        'errors' => [
            'too_long' => 'Hledaný text může mít nejvýše 200 znaků.',
        ],

        'empty' => [
            'heading' => 'Nic jsme nenašli',
            'body' => 'Zkuste kratší začátek slova, uberte některý filtr nebo hledejte podle čísla incidentu. Archivované články se nehledají.',
            'action' => 'Zrušit hledání',
        ],

        'library_empty' => [
            'heading' => 'Zatím tu nejsou žádné znalosti',
            'body' => 'Založte první článek v Obecných znalostech.',
            'action' => 'Nový článek',
        ],

        'error' => 'Hledání se nepodařilo. Zkuste to znovu; pokud problém trvá, zkontrolujte stav systému.',
    ],

    // SHARE-01 to SHARE-03, D-01 to D-05: the switch that shares a general article with its client, its badge and
    // column, the helper texts and the reasons a sharing ends by itself. No row names a change of kind (PD-23-1).
    'sharing' => [
        'share_action' => 'Sdílet s klientem',
        'share_heading' => 'Sdílet článek s klientem?',
        'share_description' => 'Partner klienta :client uvidí tento článek tak, jak je teď, i po každé další úpravě, bez dalšího schvalování. Zobrazí se mu i obrázky v článku.',
        'share_submit' => 'Sdílet článek',
        'shared' => 'Článek je sdílený s klientem',
        'share_failed_title' => 'Sdílení se nepodařilo zapnout',
        'share_failed_body' => 'Článek už nesplňuje podmínky sdílení: musí to být obecný článek propojený s klientem a nesmí být citlivý.',
        'stop_action' => 'Ukončit sdílení',
        'stop_heading' => 'Ukončit sdílení článku?',
        'stop_description' => 'Partner klienta :client článek přestane vidět. Sdílení můžete kdykoli zapnout znovu.',
        'stop_submit' => 'Ukončit sdílení',
        'stopped' => 'Sdílení článku bylo ukončeno',
        'badge' => 'Sdíleno s klientem',
        'column' => 'Sdíleno',
        'column_tooltip' => 'Sdíleno s klientem',
        'helper_sensitive' => 'Článek je sdílený s klientem. Označením jako citlivý se sdílení ukončí.',
        'helper_client' => 'Článek je sdílený s klientem. Změna nebo odebrání klienta sdílení ukončí.',
        'withdrawn_title' => 'Sdílení článku bylo ukončeno',
        'withdrawn_sensitive' => 'Článek je označený jako citlivý, citlivý článek nejde sdílet s klientem.',
        'withdrawn_client' => 'Článek už není propojený s tímto klientem. Sdílení se nepřenáší na jiného klienta.',
        // A write over MCP has no screen: the Admin gets a bell notification with one of the three reason lines.
        'withdrawn_mcp_title' => 'Zápis přes MCP ukončil sdílení článku',
        'withdrawn_mcp_content' => 'Název nebo text článku se změnil přes MCP. Zkontrolujte ho a pak ho případně sdílejte znovu.',
        'withdrawn_open' => 'Otevřít článek',
        'archive_description' => 'Archivovaný článek zmizí ze seznamu, ale zůstane uložený i s historií. Půjde ho obnovit. Klient ho po archivaci přestane vidět.',
        'restore_heading' => 'Obnovit článek?',
        'restore_description' => 'Článek byl sdílený s klientem. Po obnovení ho Partner klienta hned zase uvidí. Sdílení pak můžete ukončit na obrazovce článku.',
        // Sharing is allowed while the client or the project hides the article: the screens say why it is not seen yet.
        'hidden_reason' => [
            'client_archived' => 'klient je archivovaný',
            'project_archived' => 'propojený projekt je archivovaný',
            'project_hidden' => 'propojený projekt není viditelný pro klienta',
        ],
        'share_description_hidden' => 'Sdílení se zapne, ale Partner klienta :client článek zatím neuvidí: :reason. Jakmile tato překážka pomine, uvidí ho bez dalšího schvalování.',
        'badge_hidden' => 'Sdíleno s klientem, zatím ho nevidí: :reason',
        'restore_description_hidden' => 'Článek byl sdílený s klientem. Ani po obnovení ho Partner klienta zatím neuvidí: :reason. Sdílení můžete ukončit na obrazovce článku.',
        'version_restore_hidden' => 'Článek je sdílený s klientem, ale Partner ho zatím nevidí: :reason.',
    ],

    // AI-01, AI-02, D-16, D-17: the copy of an article as Markdown with a YAML header, for pasting into an AI tool. Since
    // the amendment of 2026-12-03 sensitive content is copied only after the Admin confirms the warning below.
    'export' => [
        'action' => 'Kopírovat jako Markdown pro AI',
        'heading' => 'Markdown pro AI',
        'description' => 'Text článku s metadaty v záhlaví ve formátu YAML, připravený k vložení do AI nástroje. Obrázky jsou v textu jen odkazy, jejich obsah se nekopíruje.',
        'label' => 'Markdown s metadaty',
        'copy' => 'Kopírovat',
        'copied' => 'Markdown je zkopírovaný do schránky',
        'close' => 'Zavřít',
        'refused_title' => 'Obsah je teď citlivý',
        'refused_body' => 'Obsah byl mezitím označen jako citlivý. Otevřete akci znovu a potvrďte upozornění.',
        'sensitive_heading' => 'Kopírovat citlivý obsah do AI nástroje?',
        'sensitive_warning' => 'Tento obsah je citlivý: je označený jako citlivý, nebo patří k citlivému incidentu. Může obsahovat přístupové údaje nebo jiné důvěrné informace. Po potvrzení se zobrazí celý text pro AI a jeho vložením do AI nástroje opustí Kokpit.',
        'sensitive_confirm' => 'Rozumím, zobrazit text',
        'sensitive_cancel' => 'Zrušit',
        'sensitive_preview_description' => 'Citlivý obsah s metadaty v záhlaví ve formátu YAML. Vložte ho jen do AI nástroje, kterému svěřujete důvěrné informace. Obrázky jsou v textu jen odkazy, jejich obsah se nekopíruje.',
    ],

    // SHARE-02, D-07, D-08, PD-23-13: the Partner screens (list, detail, empty and failed states). The empty article
    // body reuses `knowledge.empty.body`. No word here names a version, folder, tag, kind, author or sensitivity.
    'partner' => [
        'navigation' => 'Znalosti',
        'model_label' => 'Článek',
        'plural_model_label' => 'Znalosti',

        'columns' => [
            'title' => 'Název',
            'project' => 'Projekt',
            'edited_at' => 'Změněno',
        ],

        'empty_value' => '—',

        'filter' => [
            'title' => 'Název',
            'placeholder' => 'Část názvu',
        ],

        'meta' => [
            'changed' => 'Změněno :date',
            'project' => 'Projekt: :project',
        ],

        'empty' => [
            'heading' => 'Zatím tu nejsou žádné sdílené znalosti',
            'body' => 'Články, které pro vás správce zpřístupní, se objeví tady.',
        ],

        'empty_filtered' => [
            'heading' => 'Žádný článek neodpovídá filtru',
            'body' => 'Zkuste kratší část názvu.',
            'action' => 'Zrušit filtr',
        ],

        'load_failed' => [
            'heading' => 'Stránku se nepodařilo načíst',
            'body' => 'Na naší straně nastala chyba. Zkuste stránku načíst znovu. Pokud se to opakuje, dejte vědět správci.',
            'retry' => 'Zkusit znovu',
        ],
    ],

];
