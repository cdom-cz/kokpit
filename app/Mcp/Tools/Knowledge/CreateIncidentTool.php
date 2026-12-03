<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Knowledge;

use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\ArticleKindColumns;
use App\Domain\Knowledge\Actions\IncidentDetails;
use App\Domain\Knowledge\Actions\SaveArticle;
use App\Domain\Knowledge\Enums\IncidentSeverity;
use App\Domain\Knowledge\Enums\IncidentStatus;
use App\Mcp\Support\ArticleWriteInput;
use App\Mcp\Support\IdempotentToolCall;
use App\Mcp\Support\IncidentRows;
use App\Mcp\Support\KokpitTool;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * create_incident (Phase 24, MCP-03, D-09, D-10, D-11, D-12, D-15, PD-24-9, PD-24-13): creates an incident hub with its
 * metadata and optional rows through {@see SaveArticle}, the one write path, and the row Actions of the panel (by way
 * of {@see IncidentRows}), so the INC number allocation, the secret guard of the body and of every row, the version row
 * and the metadata-only activity log apply unchanged.
 *
 * The hub and every row are one transaction: a refused row leaves no hub, no row, no activity row and no consumed
 * number. The hub takes a client, a project and tags but no folder (PD-24-9). The secret-guard acknowledgment is a constant false
 * and no argument maps to it (D-15). The optional idempotency_key makes a retried create safe (D-12, PD-24-7).
 */
#[Name('create_incident')]
#[Description('Create an incident with the next INC number, its metadata (when it happened as ISO-8601 with a UTC offset, the IANA time zone, severity, status, the affected system) and optional causes, timeline entries, actions and follow-ups. The body is Markdown. A text anywhere that looks like it contains a secret refuses the whole incident and nothing is saved. Read it back with get_article.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
final class CreateIncidentTool extends KokpitTool
{
    /**
     * The most rows of one list a single call may carry.
     */
    private const int MAX_ROWS = 50;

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
            ...ArticleWriteInput::schema($schema, false),
            'occurred_at' => $schema->string()
                ->description('When the incident happened, ISO-8601 with a UTC offset, for example 2026-03-01T09:30:00+01:00.')
                ->required(),
            'occurred_timezone' => $schema->string()
                ->description('The IANA time zone the time is shown in, for example Europe/Prague.')
                ->required(),
            'severity' => $schema->string()
                ->enum(array_column(IncidentSeverity::cases(), 'value'))
                ->description('The severity, sev1 (most severe) to sev4.')
                ->required(),
            'incident_status' => $schema->string()
                ->enum(array_column(IncidentStatus::cases(), 'value'))
                ->description('The status of the incident.')
                ->required(),
            'affected_system' => $schema->string()
                ->description('The affected system, 1 to 200 characters.')
                ->required(),
            'causes' => $schema->array()
                ->items($schema->object(IncidentRows::rowSchema($schema)))
                ->max(self::MAX_ROWS)
                ->description('Optional causes, each with state and text.'),
            'timeline' => $schema->array()
                ->items($schema->object(IncidentRows::rowSchema($schema)))
                ->max(self::MAX_ROWS)
                ->description('Optional timeline entries, each with occurred_at and text.'),
            'actions' => $schema->array()
                ->items($schema->object(IncidentRows::rowSchema($schema)))
                ->max(self::MAX_ROWS)
                ->description('Optional actions taken, each with text and optionally taken_at.'),
            'follow_ups' => $schema->array()
                ->items($schema->object(IncidentRows::rowSchema($schema)))
                ->max(self::MAX_ROWS)
                ->description('Optional follow-ups, each with title, due_date and optionally details and status.'),
            'idempotency_key' => $schema->string()
                ->min(1)
                ->max(255)
                ->description('Optional. Repeat the same key with the same arguments to retry safely: the first result is returned and no second incident is created. 1 to 255 visible ASCII characters, no spaces.'),
        ];
    }

    protected function run(Request $request, User $actor): ResponseFactory
    {
        $validated = $request->validate([
            ...ArticleWriteInput::rules(false),
            ...self::rowListRules(),
            'occurred_at' => ['required', 'string', 'date_format:Y-m-d\TH:i:sP'],
            'occurred_timezone' => ['required', 'string'],
            'severity' => ['required', 'string'],
            'incident_status' => ['required', 'string'],
            'affected_system' => ['required', 'string'],
            'idempotency_key' => ['nullable', 'string'],
        ]);

        // The metadata is refused here, before anything is written or a number is allocated.
        $details = IncidentDetails::from(
            CarbonImmutable::parse($validated['occurred_at'])->utc(),
            $validated['occurred_timezone'],
            $validated['severity'],
            $validated['incident_status'],
            $validated['affected_system'],
        );

        $data = app(IdempotentToolCall::class)->run($actor, 'create_incident', $validated, static function () use ($actor, $validated, $details): array {
            // The hub and every row are one change: a refused row rolls the hub, the rows and the number back.
            return DB::transaction(static function () use ($actor, $validated, $details): array {
                $result = app(SaveArticle::class)->createOfKind(
                    $actor,
                    ArticleKindColumns::incident($details),
                    ArticleWriteInput::forCreate($validated, false),
                    acknowledge: false,
                );

                $hub = $result->article;
                $rows = app(IncidentRows::class);
                $counts = [];

                foreach (IncidentRows::LISTS as $list) {
                    $count = 0;

                    foreach (self::rowsOf($validated, $list) as $index => $row) {
                        try {
                            $rows->add($actor, $hub, $list, $row);
                        } catch (ValidationException $e) {
                            throw IncidentRows::rekey($e, $list.'.'.$index);
                        }

                        $count++;
                    }

                    $counts[$list] = $count;
                }

                $hub->refresh();

                return [
                    'article_id' => $hub->getKey(),
                    'kind' => 'incident',
                    'incident' => $hub->incidentReference(),
                    'version' => $hub->version_no,
                    'redaction_no' => $hub->redaction_no,
                    'sensitive' => $hub->sensitive,
                    'rows' => $counts,
                ];
            });
        });

        return $this->result($data);
    }

    /**
     * The rules of the four row lists: each a list of at most 50 rows with the rules of its row fields.
     *
     * @return array<string, list<string>>
     */
    private static function rowListRules(): array
    {
        $rules = [];

        foreach (IncidentRows::LISTS as $list) {
            $rules[$list] = ['nullable', 'array', 'max:'.self::MAX_ROWS];
            $rules[$list.'.*'] = ['array'];
            $rules = [...$rules, ...IncidentRows::rowRules($list, $list.'.*', false)];
        }

        return $rules;
    }

    /**
     * The validated rows of one list, in the order the client sent them.
     *
     * @param  array<string, mixed>  $validated
     * @return list<array<string, mixed>>
     */
    private static function rowsOf(array $validated, string $list): array
    {
        $given = $validated[$list] ?? [];
        $rows = [];

        foreach (is_array($given) ? $given : [] as $row) {
            if (is_array($row)) {
                /** @var array<string, mixed> $row */
                $rows[] = $row;
            }
        }

        return $rows;
    }
}
