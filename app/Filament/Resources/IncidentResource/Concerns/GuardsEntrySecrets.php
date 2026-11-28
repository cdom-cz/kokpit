<?php

declare(strict_types=1);

namespace App\Filament\Resources\IncidentResource\Concerns;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\IncidentEntryGuard;
use App\Domain\Knowledge\Exceptions\ArticleWriteFailed;
use App\Domain\Knowledge\Exceptions\IncidentEntryGuardRefused;
use App\Domain\Knowledge\Guard\Severity;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Support\IncidentTime;
use App\Filament\Resources\IncidentResource;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\View;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * The screen side of the entry secret guard for the four section managers of the incident hub (SEC-01; planning
 * decision PD-1; R-21-11-2, R-21-11-3), and the few accessors those managers share.
 *
 * A refused write leaves the dialog open with the typed text and stores what the callouts need: the field, the rule and
 * the line of every finding (never the matched text) and, only when an acknowledgment could pass the write, the sha256
 * of the field values that were refused. Both live in locked Livewire properties, so a browser cannot set them. The
 * acknowledgment of one call is granted only when the toggle is on and the field values of this call hash to the
 * refused ones; any other text is scanned again by the Action, which also rejects every Blocking finding whatever the
 * flag says.
 *
 * Every write of a manager goes through {@see self::changeEntry()}: the Admin check (the Livewire endpoint is public),
 * the guard, the field errors under the dialog fields and the notification. The Actions authorise again.
 *
 * A using class is a Filament relation manager whose owner record is an incident hub.
 */
trait GuardsEntrySecrets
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
     * The shared write path of the four managers: the Admin check, the guarded write, the field errors, the refusals
     * of the Actions and the notification of the outcome.
     *
     * @param  array<string, mixed>  $data  the dialog state ('acknowledge_secret' is read from it)
     * @param  array<string, string|null>  $fields  the guarded field values as typed
     * @param  string  $outcome  added, saved or deleted
     * @param  Closure(User, KnowledgeArticle, bool): mixed  $change  the call of the matching Action
     */
    protected function changeEntry(Action $action, array $data, array $fields, string $outcome, Closure $change): void
    {
        abort_unless(IncidentResource::canAccess(), 403);

        $actor = auth()->user();
        assert($actor instanceof User);

        $hub = $this->incident();
        $acknowledged = false;

        try {
            $result = $this->runEntryGuarded(
                static function (bool $acknowledge) use ($change, $actor, $hub, &$acknowledged): mixed {
                    $acknowledged = $acknowledge;

                    return $change($actor, $hub, $acknowledge);
                },
                $fields,
                $action,
                (bool) ($data['acknowledge_secret'] ?? false),
            );
        } catch (ValidationException $invalid) {
            $this->refuseEntry($action, $invalid);

            return;
        } catch (ModelNotFoundException) {
            $this->failEntry($action, trans()->string('knowledge.incidents.errors.archived'));

            return;
        } catch (ArticleWriteFailed $failed) {
            report($failed);

            $this->failEntry($action, trans()->string('knowledge.incident_entries.notifications.failed'));

            return;
        }

        if ($acknowledged) {
            // The hub is marked sensitive by an acknowledged finding; the page above re-reads its metadata block.
            $this->dispatch('incident-hub-changed');
        }

        $key = $outcome === 'saved' && $result instanceof Model && ! $result->wasChanged()
            ? 'unchanged'
            : $outcome;

        Notification::make()
            ->success()
            ->title(trans()->string('knowledge.incident_entries.notifications.'.$key))
            ->send();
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

    /**
     * The incident hub the section belongs to.
     */
    protected function incident(): KnowledgeArticle
    {
        $owner = $this->getOwnerRecord();
        assert($owner instanceof KnowledgeArticle);

        return $owner;
    }

    /**
     * The zone the incident was entered in; the times of its rows are shown and entered in it (D-03).
     */
    protected function incidentZone(): string
    {
        return $this->incident()->occurred_timezone ?? IncidentTime::DEFAULT_ZONE;
    }

    /**
     * An archived incident is read-only: no section action is shown (planning decision PD-4).
     */
    protected function incidentArchived(): bool
    {
        return $this->incident()->trashed();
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
            $callout->description(trans()->string('knowledge.incident_entries.guard.'.$body));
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

    /**
     * Shows each field error of an Action under the dialog field it names. A row that no longer exists has no field and
     * is a notification.
     */
    private function refuseEntry(Action $action, ValidationException $invalid): void
    {
        $messages = [];

        foreach ($invalid->errors() as $field => $errors) {
            if ($field === 'entry') {
                $this->failEntry($action, $errors[0] ?? trans()->string('knowledge.incident_entries.errors.not_found'));
            }

            $messages['mountedActions.0.data.'.$field] = $errors;
        }

        throw ValidationException::withMessages($messages);
    }

    /**
     * A refusal without a field: a danger notification and the dialog stays as it is.
     */
    private function failEntry(Action $action, string $message): void
    {
        Notification::make()
            ->danger()
            ->title($message)
            ->send();

        $action->halt();
    }
}
