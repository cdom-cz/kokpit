<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Actions;

use App\Domain\Knowledge\Exceptions\IncidentEntryGuardRefused;
use App\Domain\Knowledge\Guard\SecretFinding;
use App\Domain\Knowledge\Guard\SecretScanner;
use App\Domain\Knowledge\Guard\Severity;

/**
 * The secret guard for the texts of the rows of an incident, the same decision as for the article body (SEC-01;
 * planning decision PD-1, R-21-08-2). Each non-empty field is scanned by itself. A Blocking finding refuses the save
 * whatever the acknowledgment; an Ambiguous one refuses it unless this one call acknowledges it. The acknowledgment is
 * a per-call argument and is never stored.
 *
 * The class lives in Actions and not in the Guard namespace: the guard classes there may hold only the properties the
 * architecture test allows, and this one keeps the scanner. It holds no text, and a refusal carries rule and line only.
 */
final class IncidentEntryGuard
{
    public function __construct(private readonly SecretScanner $scanner) {}

    /**
     * @param  array<string, string|null>  $fields  field name => the text to scan; a null or empty field is skipped
     * @return list<string> the sorted unique rule keys of the Ambiguous findings this call acknowledges, empty when clean
     *
     * @throws IncidentEntryGuardRefused a Blocking finding whatever `$acknowledge` says, or an Ambiguous one without it
     */
    public function check(array $fields, bool $acknowledge): array
    {
        /** @var array<string, list<SecretFinding>> $found */
        $found = [];
        $blocking = false;
        $rules = [];

        foreach ($fields as $field => $text) {
            if ($text === null || $text === '') {
                continue;
            }

            foreach ($this->scanner->scan($text) as $finding) {
                $found[$field][] = $finding;

                if ($finding->severity() === Severity::Ambiguous) {
                    $rules[] = $finding->rule->value;
                } else {
                    $blocking = true;
                }
            }
        }

        if ($found === []) {
            return [];
        }

        if ($blocking || ! $acknowledge) {
            throw new IncidentEntryGuardRefused($found, self::hash($fields));
        }

        $rules = array_values(array_unique($rules));
        sort($rules);

        return $rules;
    }

    /**
     * The sha256 of the JSON of the field values in order. A screen binds an acknowledgment to the exact refused texts
     * with it, so a text changed after the refusal needs a new look (plan 21-11).
     *
     * @param  array<string, string|null>  $fields
     */
    public static function hash(array $fields): string
    {
        return hash('sha256', (string) json_encode(array_values($fields), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
