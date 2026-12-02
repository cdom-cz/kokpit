<?php

declare(strict_types=1);

/*
 * The laravel/mcp package settings. Kokpit's own MCP settings are in config/kokpit.php.
 */

// A comma separated environment value as a list without empty entries.
$list = static fn (string $value): array => array_values(array_filter(
    array_map(trim(...), explode(',', $value)),
    static fn (string $entry): bool => $entry !== '',
));

return [

    /*
    |--------------------------------------------------------------------------
    | Redirect Domains
    |--------------------------------------------------------------------------
    |
    | Where a client that registers itself may be sent back after the sign-in.
    | The localhost entry lets laravel/mcp accept any http loopback host and
    | port, which Claude Code uses; the two https entries are the callbacks of
    | Claude on the web and in the desktop app. An "*" would allow every domain
    | and is refused in production.
    |
    */

    'redirect_domains' => $list((string) env('MCP_REDIRECT_DOMAINS', 'http://localhost,https://claude.ai,https://claude.com')),

    /*
    |--------------------------------------------------------------------------
    | Allowed Custom Schemes
    |--------------------------------------------------------------------------
    |
    | Private-use URI schemes (RFC 8252) of desktop clients, for example cursor
    | or vscode. None by default: each one is switched on by the operator.
    |
    */

    'custom_schemes' => $list((string) env('MCP_CUSTOM_SCHEMES', '')),

    /*
    |--------------------------------------------------------------------------
    | Authorization Server
    |--------------------------------------------------------------------------
    |
    | The issuer identifier of the discovery documents; null means url('/'),
    | this instance itself.
    |
    */

    'authorization_server' => null,

    'tool_search' => [
        'max_tool_calls' => 10,
        'max_output_bytes' => 65_536,
    ],

    // Kokpit makes no outbound MCP calls.
    'clients' => [],

];
