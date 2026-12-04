<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Exceptions;

use App\Domain\Knowledge\Guard\SecretFinding;
use App\Domain\Knowledge\Guard\Severity;
use RuntimeException;

/**
 * The secret guard refused the text of a row of an incident (SEC-01, planning decision PD-1). It carries the findings
 * by field (rule and line, never the matched text) and the sha256 of the refused field values, so a screen can bind an
 * acknowledgment to exactly those texts. The message is fixed and names no rule, line, field or text, and the class
 * holds no value of any field.
 */
final class IncidentEntryGuardRefused extends RuntimeException
{
    /**
     * @param  array<string, list<SecretFinding>>  $findings  field name => its findings
     */
    public function __construct(
        public readonly array $findings,
        public readonly string $textHash,
        private readonly bool $allowsAcknowledgment = true,
    ) {
        parent::__construct('The secret guard refused the incident entry.');
    }

    /**
     * Whether an acknowledgment can pass the save: the write allows one at all, there is at least one finding and no
     * Blocking one (D-01).
     */
    public function isAcknowledgeable(): bool
    {
        if (! $this->allowsAcknowledgment) {
            return false;
        }

        $any = false;

        foreach ($this->findings as $list) {
            foreach ($list as $finding) {
                if ($finding->severity() === Severity::Blocking) {
                    return false;
                }

                $any = true;
            }
        }

        return $any;
    }
}
