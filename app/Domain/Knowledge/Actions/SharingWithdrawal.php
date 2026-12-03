<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Actions;

/**
 * Why a save ended the sharing of an article (D-04): the article became sensitive, its client link was removed or
 * changed, or its title or body was changed over MCP (review WR-03). There is no case for a change of kind: the kind is frozen by the database (the trigger
 * `knowledge_articles_kind_frozen`), so no save can ever change it (PD-23-1).
 *
 * The values are stored nowhere; the enum only carries the reason line the Admin is shown. The line names neither the
 * client nor the title.
 */
enum SharingWithdrawal: string
{
    case Sensitive = 'sensitive';
    case ClientChanged = 'client_changed';
    case ContentChangedOverMcp = 'content_changed_over_mcp';

    /**
     * The one reason line of the warning, in Czech (PD-23-9).
     */
    public function message(): string
    {
        return match ($this) {
            self::Sensitive => trans()->string('knowledge.sharing.withdrawn_sensitive'),
            self::ClientChanged => trans()->string('knowledge.sharing.withdrawn_client'),
            self::ContentChangedOverMcp => trans()->string('knowledge.sharing.withdrawn_mcp_content'),
        };
    }
}
