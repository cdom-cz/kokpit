<?php

declare(strict_types=1);

namespace App\Mcp\Support;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\ChangeIncidentActions;
use App\Domain\Knowledge\Actions\ChangeIncidentCauses;
use App\Domain\Knowledge\Actions\ChangeIncidentFollowUps;
use App\Domain\Knowledge\Actions\ChangeIncidentTimeline;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Enums\CauseState;
use App\Domain\Knowledge\Enums\FollowUpStatus;
use App\Domain\Knowledge\Models\IncidentAction;
use App\Domain\Knowledge\Models\IncidentCause;
use App\Domain\Knowledge\Models\IncidentFollowUp;
use App\Domain\Knowledge\Models\IncidentTimelineEntry;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * The one MCP adapter of the four row Actions of an incident hub (Phase 24, MCP-02, MCP-03, D-07, D-09, D-15, D-22,
 * PD-24-13, PD-24-19): causes, timeline entries, actions taken and follow-ups.
 *
 * It is the only MCP code that calls {@see ChangeIncidentCauses}, {@see ChangeIncidentTimeline},
 * {@see ChangeIncidentActions} and {@see ChangeIncidentFollowUps}, so the hub lock, the per-row secret guard and the
 * metadata-only activity row of the panel apply unchanged. The secret-guard acknowledgment is a constant false: an
 * unambiguous and an ambiguous finding both refuse the change and no argument can confirm one (D-15).
 *
 * The stored row of an update or a removal is always read through the hub's own relation, so a row of another hub is not
 * found. A change keeps the fields it omits: an update reads and merges them under the hub row lock (WR-03), and a hub
 * hidden since its resolution is refused: as sensitive content when it turned sensitive, as not found otherwise. A read never returns the task a follow-up was turned into (D-22).
 */
final class IncidentRows
{
    /**
     * The four row lists of an incident hub, as the tools name them.
     */
    public const array LISTS = ['causes', 'timeline', 'actions', 'follow_ups'];

    /**
     * The format of every instant in a rule and in an answer: ISO-8601 with an offset, so an answer can be sent back.
     */
    private const string TIME_FORMAT = 'Y-m-d\TH:i:sP';

    /**
     * The optional fields of one row, for the AI client; every description is English and names the lists that use it.
     *
     * @return array<string, mixed>
     */
    public static function rowSchema(JsonSchema $schema): array
    {
        return [
            'state' => $schema->string()
                ->enum(array_column(CauseState::cases(), 'value'))
                ->description('Causes only (required there): hypothesis, confirmed or ruled_out.'),
            'text' => $schema->string()
                ->description('Causes, timeline and actions (required there): the text of the row, at most 2000 characters. A text that looks like a secret is refused.'),
            'occurred_at' => $schema->string()
                ->description('Timeline only (required there): when it happened, ISO-8601 with a UTC offset, for example 2026-03-01T09:30:00+01:00.'),
            'taken_at' => $schema->string()
                ->description('Actions only, optional: when the action was taken, ISO-8601 with a UTC offset.'),
            'title' => $schema->string()
                ->description('Follow-ups only (required there): the title, at most 255 characters. A text that looks like a secret is refused.'),
            'details' => $schema->string()
                ->description('Follow-ups only, optional: the details, at most 5000 characters. A text that looks like a secret is refused.'),
            'due_date' => $schema->string()
                ->description('Follow-ups only (required there): the due day as YYYY-MM-DD.'),
            'status' => $schema->string()
                ->enum(array_column(FollowUpStatus::cases(), 'value'))
                ->description('Follow-ups only, optional: open (the default), done or cancelled.'),
        ];
    }

    /**
     * The validation rules of one row of a list. The keys are the fields under the prefix (an empty prefix for a row
     * given as the arguments of a tool, `causes.*` for the rows of create_incident). With `$partial` every field is
     * optional, for a change that keeps what it omits.
     *
     * @return array<string, list<string>>
     */
    public static function rowRules(string $list, string $prefix, bool $partial): array
    {
        $required = $partial ? ['sometimes', 'required'] : ['required'];
        $optional = $partial ? ['sometimes', 'nullable'] : ['nullable'];
        $time = 'date_format:'.self::TIME_FORMAT;

        $fields = match ($list) {
            'causes' => [
                'state' => [...$required, 'string', 'in:'.implode(',', array_column(CauseState::cases(), 'value'))],
                'text' => [...$required, 'string'],
            ],
            'timeline' => [
                'occurred_at' => [...$required, 'string', $time],
                'text' => [...$required, 'string'],
            ],
            'actions' => [
                'text' => [...$required, 'string'],
                'taken_at' => [...$optional, 'string', $time],
            ],
            'follow_ups' => [
                'title' => [...$required, 'string'],
                'details' => [...$optional, 'string'],
                'due_date' => [...$required, 'string', 'date_format:Y-m-d'],
                'status' => [...$optional, 'string', 'in:'.implode(',', array_column(FollowUpStatus::cases(), 'value'))],
            ],
            default => throw new InvalidArgumentException('Unknown incident row list.'),
        };

        $rules = [];

        foreach ($fields as $field => $fieldRules) {
            $rules[$prefix === '' ? $field : $prefix.'.'.$field] = $fieldRules;
        }

        return $rules;
    }

    /**
     * Adds one row to the hub through the Action of its list.
     *
     * @param  array<string, mixed>  $row  the validated fields of the row
     */
    public function add(User $actor, KnowledgeArticle $hub, string $list, array $row): Model
    {
        return match ($list) {
            'causes' => app(ChangeIncidentCauses::class)->add($actor, $hub, $row['state'] ?? null, $row['text'] ?? null, false),
            'timeline' => app(ChangeIncidentTimeline::class)->add($actor, $hub, self::instant($row['occurred_at'] ?? null), $row['text'] ?? null, false),
            'actions' => app(ChangeIncidentActions::class)->add($actor, $hub, $row['text'] ?? null, self::instant($row['taken_at'] ?? null), false),
            'follow_ups' => app(ChangeIncidentFollowUps::class)->add($actor, $hub, $row['title'] ?? null, $row['details'] ?? null, $row['due_date'] ?? null, $row['status'] ?? null, false),
            default => throw new InvalidArgumentException('Unknown incident row list.'),
        };
    }

    /**
     * Changes one row of the hub. A field that is not given keeps its stored value; a nullable field given as null is
     * cleared.
     *
     * The stored row is read and the omitted fields are merged inside one transaction that holds the hub row lock the row
     * Actions take (hub first, then the row, the order of every panel change), so two parallel changes of different
     * fields of one row both survive (WR-03). The hub is locked through {@see ArticleReader::base()}: a hub that turned
     * sensitive or archived after the tool resolved it is refused and nothing is written or returned (D-14 as amended
     * 2026-12-03).
     *
     * @param  array<string, mixed>  $given  the validated fields that were sent
     *
     * @throws SensitiveContentRefused a hub that turned sensitive
     * @throws ModelNotFoundException a hub that was archived, a row id that is no row of this hub, or no UUID
     */
    public function update(User $actor, KnowledgeArticle $hub, string $list, string $rowId, array $given): Model
    {
        return DB::transaction(function () use ($actor, $hub, $list, $rowId, $given): Model {
            $locked = ArticleReader::base()
                ->where('knowledge_articles.kind', ArticleKind::Incident->value)
                ->whereKey($hub->getKey())
                ->lockForUpdate()
                ->first();

            if (! $locked instanceof KnowledgeArticle) {
                throw (new ArticleReader)->sensitive($hub->getKey()) ? new SensitiveContentRefused : new ModelNotFoundException;
            }

            $stored = $this->stored($locked, $list, $rowId);

            return match (true) {
                $stored instanceof IncidentCause => app(ChangeIncidentCauses::class)->update(
                    $actor,
                    $locked,
                    $rowId,
                    $given['state'] ?? $stored->state,
                    $given['text'] ?? $stored->text,
                    false,
                ),
                $stored instanceof IncidentTimelineEntry => app(ChangeIncidentTimeline::class)->update(
                    $actor,
                    $locked,
                    $rowId,
                    array_key_exists('occurred_at', $given) ? self::instant($given['occurred_at']) : $stored->occurred_at,
                    $given['text'] ?? $stored->text,
                    false,
                ),
                $stored instanceof IncidentAction => app(ChangeIncidentActions::class)->update(
                    $actor,
                    $locked,
                    $rowId,
                    $given['text'] ?? $stored->text,
                    array_key_exists('taken_at', $given) ? self::instant($given['taken_at']) : $stored->taken_at,
                    false,
                ),
                $stored instanceof IncidentFollowUp => app(ChangeIncidentFollowUps::class)->update(
                    $actor,
                    $locked,
                    $rowId,
                    $given['title'] ?? $stored->title,
                    array_key_exists('details', $given) ? $given['details'] : $stored->details,
                    $given['due_date'] ?? $stored->due_date,
                    $given['status'] ?? $stored->status,
                    false,
                ),
                default => throw new InvalidArgumentException('Unknown incident row list.'),
            };
        });
    }

    /**
     * Removes one row of the hub, finally: rows have no versions. The audited removal of the panel.
     *
     * @throws ModelNotFoundException a row id that is no row of this hub, or no UUID
     */
    public function remove(User $actor, KnowledgeArticle $hub, string $list, string $rowId): void
    {
        $this->stored($hub, $list, $rowId);

        switch ($list) {
            case 'causes':
                app(ChangeIncidentCauses::class)->remove($actor, $hub, $rowId);

                break;
            case 'timeline':
                app(ChangeIncidentTimeline::class)->remove($actor, $hub, $rowId);

                break;
            case 'actions':
                app(ChangeIncidentActions::class)->remove($actor, $hub, $rowId);

                break;
            case 'follow_ups':
                app(ChangeIncidentFollowUps::class)->remove($actor, $hub, $rowId);

                break;
            default:
                throw new InvalidArgumentException('Unknown incident row list.');
        }
    }

    /**
     * The rows of the hub with their ids and values, in the order of the panel. Never the task of a follow-up (D-22).
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public static function read(KnowledgeArticle $hub): array
    {
        $rows = ['causes' => [], 'timeline' => [], 'actions' => [], 'follow_ups' => []];

        foreach ($hub->causes()->orderBy('created_at')->orderBy('id')->get() as $cause) {
            $rows['causes'][] = self::render($cause);
        }

        foreach ($hub->timelineEntries()->orderBy('occurred_at')->orderBy('id')->get() as $entry) {
            $rows['timeline'][] = self::render($entry);
        }

        foreach ($hub->actionsTaken()->orderBy('taken_at')->orderBy('created_at')->orderBy('id')->get() as $action) {
            $rows['actions'][] = self::render($action);
        }

        $followUps = $hub->followUps()
            ->orderByRaw("case when status = 'open' then 0 else 1 end")
            ->orderBy('due_date')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        foreach ($followUps as $followUp) {
            $rows['follow_ups'][] = self::render($followUp);
        }

        return $rows;
    }

    /**
     * The incident hub the MCP server may see, or null for an unknown, malformed, archived or sensitive hub, for the id
     * of an article that is no incident hub, and for a sub-page (D-14, PD-24-6, PD-24-15). The tool picks the text of
     * the refusal with {@see ToolErrors::hiddenArticle()}.
     */
    public static function visibleHub(mixed $id): ?KnowledgeArticle
    {
        $hub = (new ArticleReader)->visible($id);

        return $hub instanceof KnowledgeArticle && $hub->kind === ArticleKind::Incident ? $hub : null;
    }

    /**
     * One row as the tools show it: the id and the values, never a linked task.
     *
     * @return array<string, mixed>
     */
    public static function render(Model $row): array
    {
        return match (true) {
            $row instanceof IncidentCause => [
                'id' => (string) $row->getKey(),
                'state' => $row->state->value,
                'text' => $row->text,
            ],
            $row instanceof IncidentTimelineEntry => [
                'id' => (string) $row->getKey(),
                'occurred_at' => $row->occurred_at->utc()->format(self::TIME_FORMAT),
                'text' => $row->text,
            ],
            $row instanceof IncidentAction => [
                'id' => (string) $row->getKey(),
                'text' => $row->text,
                'taken_at' => $row->taken_at?->utc()->format(self::TIME_FORMAT),
            ],
            $row instanceof IncidentFollowUp => [
                'id' => (string) $row->getKey(),
                'title' => $row->title,
                'details' => $row->details,
                'due_date' => $row->due_date?->format('Y-m-d'),
                'status' => $row->status->value,
            ],
            default => throw new InvalidArgumentException('Not an incident row.'),
        };
    }

    /**
     * The field errors of a row with the list and the index in front of every key (`causes.1.state`), so the client can
     * tell which row of a create_incident call was refused.
     */
    public static function rekey(ValidationException $e, string $prefix): ValidationException
    {
        $messages = [];

        foreach ($e->errors() as $field => $errors) {
            $messages[$prefix.'.'.$field] = $errors;
        }

        return ValidationException::withMessages($messages);
    }

    /**
     * The stored row of the list that belongs to the hub; a row of another hub, an unknown id and a value that is no UUID
     * are all not found, and a value that is no UUID never reaches the database.
     *
     * @throws ModelNotFoundException
     */
    private function stored(KnowledgeArticle $hub, string $list, string $rowId): Model
    {
        if (! Str::isUuid($rowId)) {
            throw new ModelNotFoundException;
        }

        $id = strtolower($rowId);

        return match ($list) {
            'causes' => $hub->causes()->whereKey($id)->firstOrFail(),
            'timeline' => $hub->timelineEntries()->whereKey($id)->firstOrFail(),
            'actions' => $hub->actionsTaken()->whereKey($id)->firstOrFail(),
            'follow_ups' => $hub->followUps()->whereKey($id)->firstOrFail(),
            default => throw new InvalidArgumentException('Unknown incident row list.'),
        };
    }

    /**
     * The instant of a validated ISO-8601 text with an offset, in UTC; null for no value.
     */
    private static function instant(mixed $value): ?CarbonImmutable
    {
        return is_string($value) ? CarbonImmutable::parse($value)->utc() : null;
    }
}
