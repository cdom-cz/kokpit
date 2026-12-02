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
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Mcp\Support\ArticleWriteInput;
use App\Mcp\Support\IdempotentToolCall;
use App\Mcp\Support\KokpitTool;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * create_incident (Phase 24, MCP-03, D-09, D-10, D-11, D-12, D-15, PD-24-9, PD-24-13): creates an incident hub with its
 * metadata through {@see SaveArticle}, the one write path, so the INC number allocation, the secret guard,
 * the version row and the metadata-only activity log apply unchanged.
 *
 * The hub takes a client, a project and tags but no folder (PD-24-9). The secret-guard acknowledgment is a constant false
 * and no argument maps to it (D-15). The optional idempotency_key makes a retried create safe (D-12, PD-24-7).
 */
#[Name('create_incident')]
#[Description('Create an incident with the next INC number and its metadata: when it happened (ISO-8601 with a UTC offset), the IANA time zone, severity, status and the affected system. The body is Markdown. A text that looks like it contains a secret refuses the whole incident. Read it back with get_article.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
final class CreateIncidentTool extends KokpitTool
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
            $article = DB::transaction(static function () use ($actor, $validated, $details): KnowledgeArticle {
                $result = app(SaveArticle::class)->createOfKind(
                    $actor,
                    ArticleKindColumns::incident($details),
                    ArticleWriteInput::forCreate($validated, false),
                    acknowledge: false,
                );

                return $result->article->refresh();
            });

            return [
                'article_id' => $article->getKey(),
                'kind' => 'incident',
                'incident' => $article->incidentReference(),
                'version' => $article->version_no,
                'redaction_no' => $article->redaction_no,
                'sensitive' => $article->sensitive,
            ];
        });

        return $this->result($data);
    }
}
