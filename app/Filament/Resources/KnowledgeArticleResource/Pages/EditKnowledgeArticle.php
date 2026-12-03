<?php

declare(strict_types=1);

namespace App\Filament\Resources\KnowledgeArticleResource\Pages;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\ArticleClassification;
use App\Domain\Knowledge\Actions\ArticleInput;
use App\Domain\Knowledge\Actions\SaveArticle;
use App\Domain\Knowledge\Actions\SaveOutcome;
use App\Domain\Knowledge\Actions\SaveResult;
use App\Domain\Knowledge\Exceptions\ArticleWriteFailed;
use App\Domain\Knowledge\Exceptions\StaleArticle;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Shared\Tags\TagType;
use App\Filament\Concerns\RethrowsDomainValidation;
use App\Filament\Resources\KnowledgeArticleResource;
use App\Filament\Resources\KnowledgeArticleResource\Concerns\GuardsSecrets;
use App\Filament\Resources\KnowledgeArticleResource\Concerns\HandlesImageUploads;
use App\Filament\Resources\KnowledgeArticleResource\Concerns\ImageUploadForm;
use App\Filament\Resources\KnowledgeArticleResource\Concerns\RefusesFailedSaves;
use App\Filament\Resources\KnowledgeArticleResource\Concerns\SecretGuardForm;
use App\Filament\Support\SharingWithdrawalNotification;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Attributes\Locked;

/**
 * The edit screen of a general knowledge article (KB-02): the same form as the create screen, saved only through
 * {@see SaveArticle::update()} with the version the screen was opened with.
 *
 * `$loadedVersion`, `$loadedRedactionNo` and `$loadedSensitive` are locked and set once, in `mount()`. They are never refreshed, not even
 * after a refused save, so pressing "Uložit změny" again after a stale refusal is refused again and a flag set by
 * another save in the meantime is never cleared by a toggle that was already off when the screen opened (D-04 fail
 * closed, D-09). A stale save writes nothing, keeps every typed character and offers the current article in a new
 * tab; there is no overwrite and no merge. A save of an article that another tab archived meanwhile is refused with a
 * warning and a link, the same way. A save the database refuses writes nothing, keeps the typed text and says so
 * in a persistent notice ({@see RefusesFailedSaves}). A save without changes, or with a change of the sensitive flag alone,
 * writes no version and says so (D-10, VER-01). The secret guard behaves as on the create screen (SEC-01 to SEC-03).
 */
class EditKnowledgeArticle extends EditRecord implements ImageUploadForm, SecretGuardForm
{
    use GuardsSecrets;
    use HandlesImageUploads;
    use RefusesFailedSaves;
    use RethrowsDomainValidation;

    protected static string $resource = KnowledgeArticleResource::class;

    /**
     * The tab of the editor, written by the tab buttons; every opening of a tab is one server roundtrip that carries
     * the unsaved editor text.
     */
    public string $activeTab = 'write';

    /**
     * The version number the article had when this screen was opened. Locked and written only in `mount()`.
     */
    #[Locked]
    public int $loadedVersion;

    /**
     * The redaction number the article had when this screen was opened. Locked and written only in `mount()`: a
     * redaction of the current version after that makes every save of this screen refuse, so the redacted text
     * can never be put back from here (D-13).
     */
    #[Locked]
    public int $loadedRedactionNo;

    /**
     * Whether the sensitive toggle showed the flag on when this screen was opened. Locked and written only in
     * `mount()`: the manual clear of the flag is derived from it, never from the record read on a later request.
     */
    #[Locked]
    public bool $loadedSensitive;

    /**
     * What the last save did; the notification reads it in the same request.
     */
    private ?SaveResult $saveResult = null;

    /**
     * A Partner is refused with 403 before the record is looked up, and an archived article is read-only: it answers
     * 404 on this URL until it is restored.
     */
    public function mount(int|string $record): void
    {
        abort_unless(static::getResource()::canAccess(), 403);

        parent::mount($record);

        $article = $this->getRecord();
        assert($article instanceof KnowledgeArticle);

        abort_if($article->trashed(), 404);

        $this->loadedVersion = $article->version_no;
        $this->loadedRedactionNo = $article->redaction_no;
        $this->loadedSensitive = $article->sensitive;
    }

    /**
     * The editor shows the stored text, not the stored column names.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $article = $this->getRecord();
        assert($article instanceof KnowledgeArticle);

        return $this->articleFormData($article);
    }

    /**
     * The form state of the opened article: a title, a body, the toggle and the classification. A resource that reuses
     * this page for another kind of article overrides this hook (and {@see self::articleInput()}) and nothing else.
     *
     * @return array<string, mixed>
     */
    protected function articleFormData(KnowledgeArticle $article): array
    {
        return [
            'title' => $article->title,
            'body' => $article->body_md,
            'sensitive' => $article->sensitive,
            'folder_id' => $article->folder_id,
            'client_id' => $article->client_id,
            'project_id' => $article->project_id,
            'tags' => $article->tagsWithType(TagType::Knowledge->value)->pluck('name')->map(static fn (mixed $name): string => (string) $name)->values()->all(),
        ];
    }

    /**
     * The input the save path receives for the submitted form state: the title, the body, the sensitive flag, the
     * manual clear of the flag (only when the toggle showed it on at opening and the Admin turned it off, D-04) and the
     * classification. It only builds the value; the save itself still runs through {@see SaveArticle::update()} with the
     * locked version and redaction number, so the stale and guard checks cannot be skipped from here.
     *
     * @param  array<string, mixed>  $data
     */
    protected function articleInput(array $data): ArticleInput
    {
        $sensitive = (bool) ($data['sensitive'] ?? false);

        return ArticleInput::from(
            $data['title'] ?? null,
            $data['body'] ?? null,
            $sensitive,
            clearSensitive: $this->loadedSensitive && ! $sensitive,
            classification: ArticleClassification::from($data['folder_id'] ?? null, $data['client_id'] ?? null, $data['project_id'] ?? null, $data['tags'] ?? []),
        );
    }

    #[Unexposed]
    public function getSubheading(): string
    {
        return trans()->string('knowledge.meta.version', ['version' => $this->loadedVersion]);
    }

    /**
     * The history table stays on the view screen.
     *
     * @return array<never>
     */
    #[Unexposed]
    public function getRelationManagers(): array
    {
        return [];
    }

    /**
     * The browser's own leave warning while the form holds unsaved changes (D-08), scoped to the two article form
     * pages: the panel-wide setting stays off.
     */
    protected function hasUnsavedDataChangesAlert(): bool
    {
        return true;
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            static::getResource()::archiveAction()
                ->successRedirectUrl(fn (): string => static::getResource()::getUrl('view', ['record' => $this->getRecord()])),
        ];
    }

    /**
     * Saves through the one write path with the version this screen was opened with. The manual clear of the
     * sensitive flag is sent only when the toggle showed the flag on at opening and the Admin turned it off (D-04).
     *
     * This is the one place that handles a concurrent archive: hydration of an open screen resolves an archived
     * record (the restore of the locked record and the resource's route-binding query both ignore the soft-delete
     * scope, and the Admin policy allows it), so the only not-found is the scoped re-read inside
     * {@see SaveArticle::update()}. It becomes a warning notice with a link to the article (R-18-12-6).
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        assert($record instanceof KnowledgeArticle);

        $actor = auth()->user();
        assert($actor instanceof User);

        try {
            // The input is built inside the closure, so a field error of the classification lands under its field.
            $result = $this->runGuarded(fn (): SaveResult => $this->withFormErrors(
                fn (): SaveResult => app(SaveArticle::class)->update(
                    $actor,
                    $record,
                    $this->articleInput($data),
                    $this->loadedVersion,
                    $this->loadedRedactionNo,
                    acknowledge: $this->acknowledgeThisSave,
                ),
            ));
        } catch (StaleArticle $stale) {
            // Nothing was written. The form stays as typed, and the starting version and redaction number stay as
            // they were, so the next press of the save button is refused again (D-09, D-13). A redaction of the
            // current version is a danger notice: the typed text may be the very text that was redacted.
            $redacted = $stale->redactionChanged;

            $notice = Notification::make();

            if ($redacted) {
                $notice->danger();
            } else {
                $notice->warning();
            }

            $notice
                ->persistent()
                ->title(trans()->string($redacted ? 'knowledge.notifications.stale_redacted_title' : 'knowledge.notifications.stale_title'))
                ->body(trans()->string($redacted ? 'knowledge.notifications.stale_redacted_body' : 'knowledge.notifications.stale_body'))
                ->actions([
                    Action::make('load_current')
                        ->label(trans()->string('knowledge.actions.load_current'))
                        ->url(static::getResource()::getUrl('view', ['record' => $record]), shouldOpenInNewTab: true),
                ])
                ->send();

            throw new Halt;
        } catch (ModelNotFoundException) {
            // Another tab archived the article after this screen was opened. Nothing was written, the typed text
            // stays, and the starting version stays as it was, so the next press is refused the same way (KB-08).
            Notification::make()
                ->warning()
                ->persistent()
                ->title(trans()->string('knowledge.notifications.archived_meanwhile_title'))
                ->body(trans()->string('knowledge.notifications.archived_meanwhile_body'))
                ->actions([
                    Action::make('load_current')
                        ->label(trans()->string('knowledge.actions.load_current'))
                        ->url(static::getResource()::getUrl('view', ['record' => $record]), shouldOpenInNewTab: true),
                ])
                ->send();

            throw new Halt;
        } catch (ArticleWriteFailed $failed) {
            // The database refused the write: nothing was stored, the typed text stays (D-09).
            $this->refuseWriteFailure($failed);
        }

        $this->saveResult = $result;

        // D-04: a save that ended the sharing tells the Admin once and why, next to the usual save notification.
        SharingWithdrawalNotification::send($result->withdrawn);

        return $result->article;
    }

    protected function getSavedNotification(): ?Notification
    {
        $result = $this->saveResult;

        if ($result === null) {
            return null;
        }

        return match ($result->outcome) {
            SaveOutcome::Unchanged => Notification::make()->info()->title(trans()->string('knowledge.notifications.unchanged')),
            SaveOutcome::SensitivityChanged => Notification::make()->info()->title(trans()->string('knowledge.notifications.sensitivity_changed')),
            SaveOutcome::ClassificationChanged => Notification::make()->success()->title(trans()->string('knowledge.notifications.classification_changed')),
            default => Notification::make()->success()->title(trans()->string(
                'knowledge.notifications.'.($result->markedSensitive ? 'saved_sensitive' : 'saved'),
                ['version' => $result->article->version_no],
            )),
        };
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label(__('knowledge.actions.save_submit'));
    }

    protected function getCancelFormAction(): Action
    {
        return Action::make('cancel')
            ->label(__('knowledge.actions.cancel_edit'))
            ->url(static::getResource()::getUrl('view', ['record' => $this->getRecord()]))
            ->color('gray');
    }

    /**
     * The save-anyway button follows the save button; it is offered only for an Ambiguous-only refusal (D-03).
     *
     * @return array<Action>
     */
    protected function getFormActions(): array
    {
        return [
            $this->getSaveFormAction(),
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
        $this->save();
    }
}
