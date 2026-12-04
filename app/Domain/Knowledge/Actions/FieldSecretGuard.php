<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Actions;

use App\Domain\Knowledge\Guard\SecretScanner;
use Illuminate\Validation\ValidationException;

/**
 * The secret guard for short single-purpose texts that nothing can mark sensitive or whose screen offers no
 * acknowledgment (quick task 261204-7sg; planning decisions PD-A and PD-B): the affected system of a new incident, the
 * names of knowledge folders and the names of new knowledge tags. Any finding refuses, Blocking or Ambiguous.
 *
 * A finding is a field error that names the rule and the line only. The class takes no acknowledgment, stores nothing,
 * logs nothing and never puts any part of the text into the message.
 *
 * The class lives in Actions and not in the Guard namespace, for the reason of {@see IncidentEntryGuard}: it keeps the
 * scanner.
 */
final class FieldSecretGuard
{
    public function __construct(private readonly SecretScanner $scanner) {}

    /**
     * @param  list<string|null>  $texts  each is scanned by itself; a null or empty text is skipped
     *
     * @throws ValidationException a field error on `$field` when any text holds any finding
     */
    public function assertClean(string $field, array $texts): void
    {
        $lines = [];

        foreach ($texts as $text) {
            if ($text === null || $text === '') {
                continue;
            }

            foreach ($this->scanner->scan($text) as $finding) {
                $rule = __('knowledge.guard.rules.'.$finding->rule->value);

                $lines[] = $finding->line > 0
                    ? __('knowledge.guard.finding', ['rule' => $rule, 'line' => $finding->line])
                    : __('knowledge.guard.finding_without_line', ['rule' => $rule]);
            }
        }

        if ($lines !== []) {
            throw ValidationException::withMessages([
                $field => __('knowledge.guard.field_refused', ['findings' => implode(', ', $lines)]),
            ]);
        }
    }
}
