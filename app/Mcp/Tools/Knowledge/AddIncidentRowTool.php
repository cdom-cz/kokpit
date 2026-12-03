<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Knowledge;

use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Mcp\Support\IdempotentToolCall;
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
 * add_incident_row (Phase 24, MCP-03, D-09, D-12, D-14, D-15, PD-24-13): adds a cause, a timeline entry, an action or a
 * follow-up to a visible incident hub through the row Action of the panel (by way of {@see IncidentRows}), so the hub
 * lock, the secret guard of the row text and the metadata-only activity row apply unchanged.
 *
 * The hub resolves through the MCP visibility base and must be an incident hub. Live sensitive content named as the hub
 * is answered with the fixed sensitive text; an archived, unknown or malformed id, and the id of any other visible
 * article, with not found ({@see ToolErrors::hiddenArticle()}, owner decision of 2026-12-03). The acknowledgment of the secret guard is a constant
 * false (D-15). The optional idempotency_key makes a retried add safe (D-12).
 */
#[Name('add_incident_row')]
#[Description('Add one row to an incident: a cause (state, text), a timeline entry (occurred_at, text), an action (text, optional taken_at) or a follow-up (title, due_date, optional details and status). Times are ISO-8601 with a UTC offset. A text that looks like it contains a secret is refused. Read the rows with get_article.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
final class AddIncidentRowTool extends KokpitTool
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
            ...IncidentRows::rowSchema($schema),
            'idempotency_key' => $schema->string()
                ->min(1)
                ->max(255)
                ->description('Optional. Repeat the same key with the same arguments to retry safely: the first result is returned and no second row is added. 1 to 255 visible ASCII characters, no spaces.'),
        ];
    }

    protected function run(Request $request, User $actor): Response|ResponseFactory
    {
        $list = $request->get('list');

        $validated = $request->validate([
            'hub_id' => ['required', 'string'],
            'list' => ['required', 'string', 'in:'.implode(',', IncidentRows::LISTS)],
            'idempotency_key' => ['nullable', 'string'],
            ...(is_string($list) && in_array($list, IncidentRows::LISTS, true) ? IncidentRows::rowRules($list, '', false) : []),
        ]);

        $hub = IncidentRows::visibleHub($validated['hub_id']);

        if (! $hub instanceof KnowledgeArticle) {
            return ToolErrors::hiddenArticle($validated['hub_id']);
        }

        $list = (string) $validated['list'];
        $fields = array_diff_key($validated, array_flip(['hub_id', 'list', 'idempotency_key']));

        $data = app(IdempotentToolCall::class)->run($actor, 'add_incident_row', $validated, static function () use ($actor, $hub, $list, $fields): array {
            $row = app(IncidentRows::class)->add($actor, $hub, $list, $fields);

            return [
                'hub_id' => $hub->getKey(),
                'list' => $list,
                'row' => IncidentRows::render($row->refresh()),
            ];
        });

        return $this->result($data);
    }
}
