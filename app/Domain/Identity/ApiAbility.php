<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use Filament\Support\Contracts\HasLabel;

/**
 * The abilities an API token can carry.
 *
 * The backed value is the ability string stored on the token and named in the
 * `abilities:` route middleware, so a route and a token can never drift apart.
 *
 * The last four cases are the MCP abilities (Phase 24, D-02, D-22, D-28): one `/mcp` endpoint, and each MCP tool
 * declares exactly one of them (see App\Mcp\Support\KokpitTool).
 */
enum ApiAbility: string implements HasLabel
{
    case TimeRead = 'time:read';
    case TimeWrite = 'time:write';
    case FinanceRead = 'finance:read';
    case FinanceWrite = 'finance:write';
    case ContactsRead = 'contacts:read';
    case KnowledgeRead = 'knowledge:read';
    case KnowledgeWrite = 'knowledge:write';
    case CrmRead = 'crm:read';
    case CrmWrite = 'crm:write';

    /**
     * The Czech label shown on the token screen, one place for the list badges and the create options.
     */
    public function getLabel(): string
    {
        return __('kokpit.api_tokens.abilities.'.str_replace(':', '_', $this->value));
    }

    /**
     * Every ability string, in declaration order.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $ability): string => $ability->value, self::cases());
    }

    /**
     * The abilities of the one `/mcp` endpoint, in declaration order. A test keeps this list equal to the ability
     * gate of routes/ai.php.
     *
     * @return list<self>
     */
    public static function mcp(): array
    {
        return [self::KnowledgeRead, self::KnowledgeWrite, self::CrmRead, self::CrmWrite];
    }
}
