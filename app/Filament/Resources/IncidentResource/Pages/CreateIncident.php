<?php

declare(strict_types=1);

namespace App\Filament\Resources\IncidentResource\Pages;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\ArticleClassification;
use App\Domain\Knowledge\Actions\ArticleInput;
use App\Domain\Knowledge\Actions\ArticleKindColumns;
use App\Domain\Knowledge\Actions\IncidentDetails;
use App\Domain\Knowledge\Actions\SaveArticle;
use App\Domain\Knowledge\Actions\SaveResult;
use App\Domain\Knowledge\Exceptions\ArticleWriteFailed;
use App\Filament\Concerns\RethrowsDomainValidation;
use App\Filament\Resources\IncidentResource;
use App\Filament\Resources\KnowledgeArticleResource\Concerns\GuardsSecrets;
use App\Filament\Resources\KnowledgeArticleResource\Concerns\HandlesImageUploads;
use App\Filament\Resources\KnowledgeArticleResource\Concerns\ImageUploadForm;
use App\Filament\Resources\KnowledgeArticleResource\Concerns\RefusesFailedSaves;
use App\Filament\Resources\KnowledgeArticleResource\Concerns\SecretGuardForm;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

/**
 * The create screen of an incident (INC-01): the details (time with its zone, severity, status, affected system), the
 * title, the Markdown description with the write and preview tabs and the classification without a folder. The page never
 * writes the model; the one write path is {@see SaveArticle::createOfKind()} with the incident columns, and the number
 * INC-NNNN comes from there (D-07). The Admin lands on the hub of the new incident. The secret guard and a failed write
 * behave as on the create screen of a general article.
 */
final class CreateIncident extends CreateRecord implements ImageUploadForm, SecretGuardForm
{
    use GuardsSecrets;
    use HandlesImageUploads;
    use RefusesFailedSaves;
    use RethrowsDomainValidation;

    protected static string $resource = IncidentResource::class;

    /**
     * There is no "create and create another": after a save the Admin reads the incident.
     */
    protected static bool $canCreateAnother = false;

    /**
     * The tab of the editor, written by the tab buttons; every opening of a tab is one server roundtrip that carries the
     * unsaved editor text.
     */
    public string $activeTab = 'write';

    /**
     * What the last save did; the notification reads it in the same request.
     */
    private ?SaveResult $saveResult = null;

    /**
     * A Partner is refused with 403 before the form is built.
     */
    public function mount(): void
    {
        abort_unless(IncidentResource::canAccess(), 403);

        parent::mount();
    }

    public function getTitle(): string
    {
        return __('knowledge.incidents.actions.create');
    }

    /**
     * The create form carries the details section on top of the edit form.
     */
    public function form(Schema $schema): Schema
    {
        return IncidentResource::createForm($schema);
    }

    /**
     * The browser's own leave warning while the form holds unsaved changes (D-08).
     */
    protected function hasUnsavedDataChangesAlert(): bool
    {
        return true;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $actor = auth()->user();
        assert($actor instanceof User);

        try {
            $result = $this->runGuarded(fn (): SaveResult => $this->withFormErrors(
                fn (): SaveResult => app(SaveArticle::class)->createOfKind(
                    $actor,
                    // The details and the classification are built inside the closure, so a field error of either lands
                    // under its field.
                    ArticleKindColumns::incident(IncidentDetails::from(
                        $data['occurred_at'] ?? null,
                        $data['occurred_timezone'] ?? null,
                        $data['severity'] ?? null,
                        $data['incident_status'] ?? null,
                        $data['affected_system'] ?? null,
                    )),
                    ArticleInput::from(
                        $data['title'] ?? null,
                        $data['body'] ?? null,
                        $data['sensitive'] ?? false,
                        classification: ArticleClassification::from(null, $data['client_id'] ?? null, $data['project_id'] ?? null, $data['tags'] ?? []),
                    ),
                    acknowledge: $this->acknowledgeThisSave,
                ),
            ));
        } catch (ArticleWriteFailed $failed) {
            // The database refused the write: nothing was created, the typed text stays (D-09).
            $this->refuseWriteFailure($failed);
        }

        $this->saveResult = $result;

        return $result->article;
    }

    protected function getCreatedNotification(): Notification
    {
        $article = $this->saveResult?->article;

        return Notification::make()
            ->success()
            ->title(trans()->string('knowledge.incidents.notifications.created', ['number' => (string) $article?->incidentReference()]))
            ->body($this->saveResult?->markedSensitive === true ? trans()->string('knowledge.notifications.saved_sensitive', ['version' => 1]) : null);
    }

    protected function getRedirectUrl(): string
    {
        return IncidentResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label(__('knowledge.incidents.actions.create'));
    }

    protected function getCancelFormAction(): Action
    {
        return Action::make('cancel')
            ->label(__('knowledge.actions.cancel_create'))
            ->url(IncidentResource::getUrl('index'))
            ->color('gray');
    }

    /**
     * The save-anyway button follows the create button; it is offered only for an Ambiguous-only refusal (D-03).
     *
     * @return array<Action>
     */
    protected function getFormActions(): array
    {
        return [
            $this->getCreateFormAction(),
            Action::make('saveAnyway')
                ->label(__('knowledge.actions.save_anyway'))
                ->color('warning')
                ->visible(fn (): bool => $this->canSaveAnyway())
                ->action('saveAnyway'),
            $this->getCancelFormAction(),
        ];
    }

    protected function submitGuardedForm(): void
    {
        $this->create();
    }
}
