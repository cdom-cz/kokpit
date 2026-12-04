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
 * update_incident_row (Phase 24, MCP-03, D-09, D-14, D-15, PD-24-13, PD-24-15): changes one cause, timeline entry, action
 * or follow-up of a visible incident hub through the row Action of the panel (by way of {@see IncidentRows}).
 *
 * Live sensitive content named as the hub is answered with the fixed sensitive text and anything else that does not
 * resolve with not found ({@see ToolErrors::hiddenArticle()}, owner decision of 2026-12-03); a row id that is no row of
 * the hub stays not found.
 *
 * A field that is omitted keeps its stored value. The stored row is read through the hub's own relation, so the row of
 * another incident is not found. The task a follow-up was turned into is never touched or returned. No idempotency key
 * is needed: a repeated change leaves the same state. The acknowledgment of the secret guard is a constant false (D-15).
 */
#[Name('update_incident_row')]
#[Description('Change one row of an incident (a cause, a timeline entry, an action or a follow-up). Send only the fields to change, the others keep their stored values; details and taken_at may be sent as null to clear them. Times are ISO-8601 with a UTC offset. A text that looks like it contains a secret is refused.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
final class UpdateIncidentRowTool extends KokpitTool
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
            ...IncidentRows::rowSchema($schema),
        ];
    }

    protected function run(Request $request, User $actor): Response|ResponseFactory
    {
        $list = $request->get('list');

        $validated = $request->validate([
            'hub_id' => ['required', 'string'],
            'list' => ['required', 'string', 'in:'.implode(',', IncidentRows::LISTS)],
            'row_id' => ['required', 'string'],
            ...(is_string($list) && in_array($list, IncidentRows::LISTS, true) ? IncidentRows::rowRules($list, '', true) : []),
        ]);

        $hub = IncidentRows::visibleHub($validated['hub_id']);

        if (! $hub instanceof KnowledgeArticle) {
            return ToolErrors::hiddenArticle($validated['hub_id']);
        }

        $list = (string) $validated['list'];
        $given = array_diff_key($validated, array_flip(['hub_id', 'list', 'row_id']));

        $row = app(IncidentRows::class)->update($actor, $hub, $list, (string) $validated['row_id'], $given);

        return $this->result([
            'hub_id' => $hub->getKey(),
            'list' => $list,
            'row' => IncidentRows::render($row->refresh()),
        ]);
    }
}
