<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Actions;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The input cleaning of the rows of an incident (INC-02; D-01): texts, instants and days. Every refusal is a
 * ValidationException keyed to the field the caller names, with the `knowledge.incident_entries.errors.*` message of
 * that field. A NUL byte is refused, never stripped (the PostgreSQL driver would cut the text off at the NUL without a
 * message). Nothing is logged or stored here and no refusal carries the refused value.
 */
final class IncidentEntryText
{
    /**
     * The error keys of a text field: the one for a missing value and the one for a value that is too long. A field
     * without a missing-value key (the optional details) falls back to the text one.
     *
     * @var array<string, array{0: string|null, 1: string}>
     */
    private const array MESSAGES = [
        'text' => ['text_required', 'text_too_long'],
        'title' => ['title_required', 'title_too_long'],
        'details' => [null, 'details_too_long'],
    ];

    /**
     * A trimmed text. A blank value is a field error when required and null otherwise.
     *
     * @param  int  $max  the longest text allowed, in characters
     * @return ($required is true ? string : string|null)
     *
     * @throws ValidationException a non-string, a NUL byte, a blank required value or a value over the limit
     */
    public static function clean(mixed $value, string $field, int $max, bool $required = true): ?string
    {
        [$requiredKey, $longKey] = self::MESSAGES[$field] ?? self::MESSAGES['text'];

        if ($value === null && ! $required) {
            return null;
        }

        if (! is_string($value)) {
            throw ValidationException::withMessages([$field => __('knowledge.incident_entries.errors.'.($requiredKey ?? 'text_required'))]);
        }

        // Checked on the raw text: trim() strips a NUL at either end, which would hide it instead of refusing it.
        if (str_contains($value, "\0")) {
            throw ValidationException::withMessages([$field => __('knowledge.errors.nul_character')]);
        }

        $text = trim($value);

        if ($text === '') {
            if (! $required) {
                return null;
            }

            throw ValidationException::withMessages([$field => __('knowledge.incident_entries.errors.'.($requiredKey ?? 'text_required'))]);
        }

        if (mb_strlen($text) > $max) {
            throw ValidationException::withMessages([$field => __('knowledge.incident_entries.errors.'.$longKey, ['max' => $max])]);
        }

        return $text;
    }

    /**
     * An instant in UTC. A Carbon value is converted to UTC; a text is read as `Y-m-d H:i` or `Y-m-d H:i:s` in UTC,
     * because the Filament picker dehydrates into the application zone, which is UTC.
     *
     * @return ($required is true ? CarbonImmutable : CarbonImmutable|null)
     *
     * @throws ValidationException a missing value when required, or one that is no real date and time
     */
    public static function time(mixed $value, string $field, bool $required): ?CarbonImmutable
    {
        if ($value instanceof CarbonInterface) {
            return CarbonImmutable::instance($value)->utc();
        }

        if ($value === null || (is_string($value) && trim($value) === '')) {
            if (! $required) {
                return null;
            }

            throw ValidationException::withMessages([$field => __('knowledge.incident_entries.errors.time_required')]);
        }

        if (is_string($value)) {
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
        }

        throw ValidationException::withMessages([$field => __('knowledge.incident_entries.errors.time_invalid')]);
    }

    /**
     * A calendar day as `Y-m-d`, or null for no value.
     *
     * @throws ValidationException a value that is no real day
     */
    public static function day(mixed $value, string $field): ?string
    {
        if ($value instanceof CarbonInterface) {
            return $value->format('Y-m-d');
        }

        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        if (is_string($value)) {
            $text = trim($value);

            try {
                $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $text, 'UTC');
            } catch (Throwable) {
                $parsed = null;
            }

            if ($parsed instanceof CarbonImmutable && $parsed->format('Y-m-d') === $text) {
                return $text;
            }
        }

        throw ValidationException::withMessages([$field => __('knowledge.incident_entries.errors.due_date_invalid')]);
    }
}
