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
    ],

];
