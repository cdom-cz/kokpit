<?php

declare(strict_types=1);

/*
 * Strings of the MCP layer (/mcp). Only the answers that reach a person live here, the tool errors; the tool and
 * parameter descriptions are English because the AI client reads them (D-05, D-20). No text names a value.
 */

return [

    'errors' => [
        'ability_missing' => 'Token nemá oprávnění pro tento nástroj.',
        'invalid_input' => 'Neplatné vstupní údaje: :errors',
        'write_failed' => 'Zápis se nepodařil. Zkuste to znovu.',
        'failed' => 'Nástroj selhal. Zkuste to znovu.',
        'article_too_large' => 'Článek je pro přenos přes MCP příliš velký. Otevřete ho v panelu.',
        'idempotency_key_invalid' => 'Klíč idempotency_key musí mít 1 až 255 viditelných znaků bez mezer.',
        'idempotency_key_reused' => 'Tento klíč idempotency_key už byl použit pro jiné volání.',
        'idempotency_in_progress' => 'Volání s tímto klíčem idempotency_key se právě zpracovává. Zkuste to za chvíli znovu.',
        'rate_limited' => 'Příliš mnoho požadavků. Zkuste to znovu později.',
        'secret_guard' => 'Text obsahuje možný tajný údaj, nic se neuložilo (:findings). Přes MCP nelze nález potvrdit: údaj odstraňte, nebo článek uložte v panelu Kokpitu.',
        'stale' => 'Článek mezitím někdo změnil, aktuální verze je :version. Načtěte ho znovu nástrojem get_article a změnu zopakujte.',
        'stale_redaction' => 'Text článku byl mezitím redigován. Načtěte ho znovu nástrojem get_article a změnu zopakujte.',
        'retrospective_section' => 'Sekci :section nelze uložit: :reason.',
        'retrospective_reasons' => [
            'heading' => 'obsahuje řádek nadpisu druhé úrovně',
            'fence' => 'obsahuje neuzavřený blok kódu',
            'nul' => 'obsahuje znak NUL',
        ],
        'classification_not_allowed' => 'Podstránka incidentu ani retrospektiva nemá složku, klienta, projekt ani štítky.',
        'retrospective_body_not_allowed' => 'Retrospektiva se upravuje po sekcích (sections), ne celým textem.',
        'sections_only_retrospective' => 'Sekce má jen retrospektiva.',
        'incident_fields_not_allowed' => 'Údaje incidentu lze měnit jen u incidentu.',
        'task_description_stale' => 'Popis úkolu mezitím někdo změnil. Načtěte úkol znovu nástrojem get_task a změnu zopakujte.',
        'task_description_based_on_required' => 'Ke změně popisu pošlete description_based_on z odpovědi nástroje get_task.',
        'tag_name_invalid' => 'Název štítku musí mít 1 až 40 znaků a nesmí obsahovat znak NUL.',
    ],

];
