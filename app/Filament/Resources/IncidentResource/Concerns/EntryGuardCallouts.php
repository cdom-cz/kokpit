<?php

declare(strict_types=1);

namespace App\Filament\Resources\IncidentResource\Concerns;

use App\Domain\Knowledge\Actions\IncidentEntryGuard;
use App\Domain\Knowledge\Exceptions\IncidentEntryGuardRefused;
use App\Domain\Knowledge\Guard\Severity;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\View;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Locked;

/**
 * The guard UI of the entry secret guard, usable by any Livewire component with Filament actions (SEC-01; planning
 * decision PD-1; R-21-11-2, R-21-11-3): the details dialog of the incident hub uses it directly, the section managers
 * through {@see GuardsEntrySecrets}.
 *
 * A refused write leaves the dialog open with the typed text and stores what the callouts need: the field, the rule and
 * the line of every finding (never the matched text) and, only when an acknowledgment could pass the write, the sha256
 * of the field values that were refused. Both live in locked Livewire properties, so a browser cannot set them. The
 * acknowledgment of one call is granted only when the toggle is on and the field values of this call hash to the
 * refused ones; any other text is scanned again by the Action, which also rejects every Blocking finding whatever the
 * flag says.
 */
trait EntryGuardCallouts
{
    /**
     * The findings of the last refused write: field, rule key, line and severity key; never any matched text.
     *
     * @var list<array{field: string, rule: string, line: int, severity: string}>
     */
    #[Locked]
    public array $entryGuardFindings = [];

    /**
     * The sha256 of the field values of an acknowledgeable refusal, or null.
     */
    #[Locked]
    public ?string $refusedEntryHash = null;

    /**
     * Runs a write and turns a refusal of the entry guard into the callouts: the findings are stored and the action is
     * halted, so the dialog stays open with the typed text.
     *
     * The acknowledgment is passed to `$save` as its argument. It is true only when it was requested and the field
     * values hash to the stored refused hash.
     *
     * @template TReturn
     *
     * @param  Closure(bool): TReturn  $save
     * @param  array<string, string|null>  $fields  the guarded field values as typed, in the order the hash uses
     * @return TReturn|null
     */
    protected function runEntryGuarded(Closure $save, array $fields, Action $action, bool $acknowledgeRequested): mixed
    {
        $hash = IncidentEntryGuard::hash($fields);
        $acknowledge = $acknowledgeRequested
            && $this->refusedEntryHash !== null
            && hash_equals($this->refusedEntryHash, $hash);

        try {
            $result = $save($acknowledge);
        } catch (IncidentEntryGuardRefused $refused) {
            $this->rememberEntryRefusal($refused, $hash);

            $action->halt();

            return null;
        }

        $this->clearEntryGuard();

        return $result;
    }

    /**
     * The callouts and the toggle of a dialog that carries guarded texts: the danger callout for a Blocking finding,
     * the warning callout for an Ambiguous one with the one-time acknowledgment toggle under it. Each callout lists the
     * field, the rule and the line of its findings, never the matched text.
     *
     * @return list<Callout|Toggle>
     */
    protected function entryGuardComponents(): array
    {
        return [
            $this->entryGuardCallout(Severity::Blocking, 'danger', Heroicon::OutlinedShieldExclamation, 'blocking_heading', null),
            $this->entryGuardCallout(Severity::Ambiguous, 'warning', Heroicon::OutlinedExclamationTriangle, 'ambiguous_heading', 'ambiguous_body'),
            Toggle::make('acknowledge_secret')
                ->label(trans()->string('knowledge.incident_entries.guard.acknowledge'))
                ->default(false)
                ->visible(fn (): bool => $this->refusedEntryHash !== null),
        ];
    }

    /**
     * Opening a dialog starts without a refusal of an earlier one.
     */
    protected function clearEntryGuard(): void
    {
        $this->entryGuardFindings = [];
        $this->refusedEntryHash = null;
    }

    private function rememberEntryRefusal(IncidentEntryGuardRefused $refused, string $hash): void
    {
        $findings = [];

        foreach ($refused->findings as $field => $list) {
            foreach ($list as $finding) {
                $findings[] = [
                    'field' => $field,
                    'rule' => $finding->rule->value,
                    'line' => $finding->line,
                    'severity' => $finding->severity()->value,
                ];
            }
        }

        $this->entryGuardFindings = $findings;
        $this->refusedEntryHash = $refused->isAcknowledgeable() ? $hash : null;
    }

    private function entryGuardCallout(Severity $severity, string $color, Heroicon $icon, string $heading, ?string $body): Callout
    {
        $callout = Callout::make(trans()->string('knowledge.incident_entries.guard.'.$heading))
            ->color($color)
            ->icon($icon)
            ->extraAttributes(['role' => 'alert', 'data-kokpit-entry-guard' => $severity->value])
            ->footer([
                View::make('filament.knowledge.guard-findings')
                    ->viewData(fn (): array => ['lines' => $this->entryGuardLines($severity)]),
            ])
            ->visible(fn (): bool => $this->hasEntryFindings($severity));

        if ($body !== null) {
            // Without a hash and without a Blocking finding the write refused an acknowledgment altogether, so the text
            // must not offer one.
            $callout->description(fn (): string => trans()->string('knowledge.incident_entries.guard.'.(
                $this->refusedEntryHash === null && ! $this->hasEntryFindings(Severity::Blocking) ? 'ambiguous_refused_body' : $body
            )));
        }

        return $callout;
    }

    private function hasEntryFindings(Severity $severity): bool
    {
        foreach ($this->entryGuardFindings as $finding) {
            if ($finding['severity'] === $severity->value) {
                return true;
            }
        }

        return false;
    }

    /**
     * One line per finding of the severity: the field label, the rule label and the line.
     *
     * @return list<string>
     */
    private function entryGuardLines(Severity $severity): array
    {
        $lines = [];

        foreach ($this->entryGuardFindings as $finding) {
            if ($finding['severity'] !== $severity->value) {
                continue;
            }

            $rule = trans()->string('knowledge.guard.rules.'.$finding['rule']);

            $lines[] = $finding['line'] > 0
                ? trans()->string('knowledge.incident_entries.guard.finding', [
                    'field' => trans()->string('knowledge.incident_entries.fields.'.$finding['field']),
                    'rule' => $rule,
                    'line' => $finding['line'],
                ])
                : trans()->string('knowledge.guard.finding_without_line', ['rule' => $rule]);
        }

        return $lines;
    }
}
