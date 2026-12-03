<?php

declare(strict_types=1);

namespace App\Domain\Identity\Models;

use App\Domain\Shared\Auth\NotPartnerScoped;
use Carbon\CarbonInterface;
use Laravel\Passport\Client;

/**
 * Passport's OAuth client: one AI client that registered itself for the MCP endpoint.
 *
 * Registered through Passport::useClientModel() in McpOAuthServiceProvider, so never reference the base class. The
 * name and the redirect URIs are chosen by the client and are untrusted wherever they are shown.
 *
 * @property string $name
 * @property array<int, string> $redirect_uris
 * @property CarbonInterface|null $approved_at
 */
#[NotPartnerScoped(reason: 'OAuth client registration, Admin-only infrastructure, read before any MCP user exists')]
class OAuthClient extends Client
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['approved_at' => 'datetime'];
    }
}
