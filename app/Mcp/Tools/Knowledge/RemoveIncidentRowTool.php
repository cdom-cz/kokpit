<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Knowledge;

use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Mcp\Support\IncidentRows;
use App\Mcp\Support\KokpitTool;
use App\Mcp\Support\ToolErrors;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * remove_incident_row (Phase 24, MCP-03, D-09, D-14, PD-24-13, PD-24-15; owner decision of 2026-12-02): removes one cause,
 * timeline entry, action or follow-up of a visible incident hub through the audited removal of the panel (by way of
 * {@see IncidentRows}): the hub is locked, a row of another incident is refused and one activity row without any row text
 * is written. The removal is final: rows have no history. The task a follow-up was turned into is kept.
 *
 * Live sensitive content named as the hub is answered with the fixed sensitive text and anything else that does not
 * resolve with not found ({@see ToolErrors::hiddenArticle()}, owner decision of 2026-12-03); a row id that is no row of
 * the hub stays not found.
 */
#[Name('remove_incident_row')]
#[Description('Remove one row of an incident (a cause, a timeline entry, an action or a follow-up). The removal is final: rows have no history and cannot be restored. A task made from a follow-up is kept.')]
#[IsReadOnly(false)]
#[IsDestructive(true)]
final class RemoveIncidentRowTool extends KokpitTool
{
    public static function requiredAbility(): ApiAbility
    {
        return ApiAbility::KnowledgeWrite;
    }

    public static function isWrite(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'hub_id' => $schema->string()
                ->format('uuid')
                ->description('The UUID of the incident, as returned by create_incident or get_article.')
                ->required(),
            'list' => $schema->string()
                ->enum(IncidentRows::LISTS)
                ->description('Which list the row belongs to: causes, timeline, actions or follow_ups.')
                ->required(),
            'row_id' => $schema->string()
                ->format('uuid')
                ->description('The UUID of the row, as returned by get_article in incident_rows.')
                ->required(),
        ];
    }

    protected function run(Request $request, User $actor): Response|ResponseFactory
    {
        $validated = $request->validate([
            'hub_id' => ['required', 'string'],
            'list' => ['required', 'string', 'in:'.implode(',', IncidentRows::LISTS)],
            'row_id' => ['required', 'string'],
        ]);

        $hub = IncidentRows::visibleHub($validated['hub_id']);

        if (! $hub instanceof KnowledgeArticle) {
            return ToolErrors::hiddenArticle($validated['hub_id']);
        }

        $list = (string) $validated['list'];
        $rowId = (string) $validated['row_id'];

        app(IncidentRows::class)->remove($actor, $hub, $list, $rowId);

        return $this->result([
            'hub_id' => $hub->getKey(),
            'list' => $list,
            'row_id' => $rowId,
            'removed' => true,
        ]);
    }
}
