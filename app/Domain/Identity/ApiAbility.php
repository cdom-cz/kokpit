<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use Filament\Support\Contracts\HasLabel;

/**
 * The abilities of the REST API and of the MCP tools.
 *
 * The first five cases are the abilities a REST API token can carry: the backed value is the ability string stored on
 * the token and named in the `abilities:` route middleware, so a route and a token can never drift apart.
 *
 * The last four cases are the MCP tool areas (Phase 24, D-22, D-28): each MCP tool declares exactly one of them (see
 * App\Mcp\Support\KokpitTool). They are granted together to an approved OAuth connection through the scope mcp:use
 * and are never issued on a token; a token created before that keeps its stored strings, which open nothing.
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
     * The abilities a REST API token can be issued with, in declaration order.
     *
     * @return list<self>
     */
    public static function rest(): array
    {
        return [self::TimeRead, self::TimeWrite, self::FinanceRead, self::FinanceWrite, self::ContactsRead];
    }

    /**
     * The tool areas of the one `/mcp` endpoint, in declaration order; an approved OAuth connection holds all of them.
     *
     * @return list<self>
     */
    public static function mcp(): array
    {
        return [self::KnowledgeRead, self::KnowledgeWrite, self::CrmRead, self::CrmWrite];
    }
}
