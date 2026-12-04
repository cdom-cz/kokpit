<?php

declare(strict_types=1);

namespace App\Filament\Resources\IncidentResource\Concerns;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Exceptions\ArticleWriteFailed;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Support\IncidentTime;
use App\Filament\Resources\IncidentResource;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/**
 * The guard UI of {@see EntryGuardCallouts} plus the write path of the four section managers of the incident hub
 * (SEC-01; planning decision PD-1; R-21-11-2, R-21-11-3), and the few accessors those managers share.
 *
 * Every write of a manager goes through {@see self::changeEntry()}: the Admin check (the Livewire endpoint is public),
 * the guard, the field errors under the dialog fields and the notification. The Actions authorise again.
 *
 * A using class is a Filament relation manager whose owner record is an incident hub.
 */
trait GuardsEntrySecrets
{
    use EntryGuardCallouts;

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
