<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Actions;

use App\Domain\Knowledge\Enums\IncidentSeverity;
use App\Domain\Knowledge\Enums\IncidentStatus;
use App\Domain\Knowledge\Support\IncidentTime;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The validated metadata of one incident: when it happened, in which zone it was entered, how severe it is, its status
 * and the affected system (INC-01; D-03, D-04, D-05). Like {@see ArticleInput} it holds no Filament type, so a screen, an
 * API or a console command can build it.
 *
 * The instant is stored in UTC. The text form `Y-m-d H:i` or `Y-m-d H:i:s` is read as UTC, because the Filament picker
 * dehydrates into the application zone, which is UTC; a Carbon value is converted to UTC. The zone is the IANA
 * identifier the Admin entered the time in and is only used to show the instant again (IncidentTime). A wall-clock time
 * that does not exist in the zone, or exists twice, is the caller's resolution: this class never sees a wall-clock time.
 *
 * Every refusal is a ValidationException keyed to its field (`occurred_at`, `occurred_timezone`, `severity`,
 * `incident_status`, `affected_system`). A NUL byte in any text is refused, never stripped (the PostgreSQL driver
 * would cut the text off at the NUL without a message). The affected system is trimmed. Nothing is logged or stored here.
 */
final readonly class IncidentDetails
{
    public const int MAX_AFFECTED_SYSTEM_LENGTH = 200;

    private function __construct(
        public CarbonImmutable $occurredAt,
        public string $timezone,
        public IncidentSeverity $severity,
        public IncidentStatus $status,
        public string $affectedSystem,
    ) {}

    /**
     * @throws ValidationException a field error on one of the five fields
     */
    public static function from(mixed $occurredAt, mixed $timezone, mixed $severity, mixed $status, mixed $affectedSystem): self
    {
        $instant = self::instant($occurredAt);

        if (! is_string($timezone) || str_contains($timezone, "\0") || ! IncidentTime::isKnownZone($timezone)) {
            throw ValidationException::withMessages(['occurred_timezone' => __('knowledge.incidents.errors.timezone_unknown')]);
        }

        $severity = $severity instanceof IncidentSeverity ? $severity : (is_string($severity) ? IncidentSeverity::tryFrom($severity) : null);

        if ($severity === null) {
            throw ValidationException::withMessages(['severity' => __('knowledge.incidents.errors.severity_invalid')]);
        }

        $status = $status instanceof IncidentStatus ? $status : (is_string($status) ? IncidentStatus::tryFrom($status) : null);

        if ($status === null) {
            throw ValidationException::withMessages(['incident_status' => __('knowledge.incidents.errors.status_invalid')]);
        }

        // Checked on the raw text: trim() strips a NUL at either end, which would hide it instead of refusing it.
        if (is_string($affectedSystem) && str_contains($affectedSystem, "\0")) {
            throw ValidationException::withMessages(['affected_system' => __('knowledge.errors.nul_character')]);
        }

        $system = is_string($affectedSystem) ? trim($affectedSystem) : '';

        if ($system === '') {
            throw ValidationException::withMessages(['affected_system' => __('knowledge.incidents.errors.affected_system_required')]);
        }

        if (mb_strlen($system) > self::MAX_AFFECTED_SYSTEM_LENGTH) {
            throw ValidationException::withMessages(['affected_system' => __('knowledge.incidents.errors.affected_system_too_long', ['max' => self::MAX_AFFECTED_SYSTEM_LENGTH])]);
        }

        return new self($instant, $timezone, $severity, $status, $system);
    }

    /**
     * The five column values of the incident, enums as their stored values.
     *
     * @return array{occurred_at: CarbonImmutable, occurred_timezone: string, severity: string, incident_status: string, affected_system: string}
     */
    public function columns(): array
    {
        return [
            'occurred_at' => $this->occurredAt,
            'occurred_timezone' => $this->timezone,
            'severity' => $this->severity->value,
            'incident_status' => $this->status->value,
            'affected_system' => $this->affectedSystem,
        ];
    }

    /**
     * @throws ValidationException
     */
    private static function instant(mixed $value): CarbonImmutable
    {
        if ($value instanceof CarbonInterface) {
            return CarbonImmutable::instance($value)->utc();
        }

        if (! is_string($value) || trim($value) === '') {
            throw ValidationException::withMessages(['occurred_at' => __('knowledge.incidents.errors.occurred_at_required')]);
        }

        $text = trim($value);

        foreach (['Y-m-d H:i:s', 'Y-m-d H:i'] as $format) {
            try {
                // The leading `!` resets every field the format does not name, so no part comes from the clock.
                $parsed = CarbonImmutable::createFromFormat('!'.$format, $text, 'UTC');
            } catch (Throwable) {
                continue;
            }

            // PHP rolls 2026-02-31 over to March; only a value that formats back to the text is a real date.
            if ($parsed instanceof CarbonImmutable && $parsed->format($format) === $text) {
                return $parsed->utc();
            }
        }

        throw ValidationException::withMessages(['occurred_at' => __('knowledge.incidents.errors.occurred_at_invalid')]);
    }
}
