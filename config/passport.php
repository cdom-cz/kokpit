<?php

declare(strict_types=1);

/*
 * Laravel Passport, the OAuth 2.1 authorization server of the one MCP endpoint /mcp. The REST API under /api/v1 does
 * not use it (see config/sanctum.php). Passport's own routes and migrations are not used: routes/ai.php registers the
 * few routes needed, and database/migrations holds the tables in the project conventions.
 */

return [

    /*
    |--------------------------------------------------------------------------
    | Passport Guard
    |--------------------------------------------------------------------------
    |
    | The guard whose signed-in user approves a client on the consent screen:
    | the web session of the panel.
    |
    */

    'guard' => 'web',

    'middleware' => [],

    /*
    |--------------------------------------------------------------------------
    | Signing Keys
    |--------------------------------------------------------------------------
    |
    | Production sets both as secrets (App\Support\ProductionConfigGuard refuses
    | to boot without them): several containers must sign and verify with one
    | key pair. Local development and the tests leave them unset and use the
    | git-ignored files storage/oauth-private.key and storage/oauth-public.key.
    | A literal backslash-n in a value becomes a newline. Never commit a key.
    |
    */

    'private_key' => env('PASSPORT_PRIVATE_KEY'),

    'public_key' => env('PASSPORT_PUBLIC_KEY'),

];
