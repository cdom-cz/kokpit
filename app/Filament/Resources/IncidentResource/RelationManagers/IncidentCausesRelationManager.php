<?php

declare(strict_types=1);

namespace App\Filament\Resources\IncidentResource\RelationManagers;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\ChangeIncidentCauses;
use App\Domain\Knowledge\Enums\CauseState;
use App\Domain\Knowledge\Models\IncidentCause;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Shared\Auth\AccessRule;
use App\Domain\Shared\Auth\Audience;
use App\Filament\Concerns\EnforcesRelationManagerAccessRule;
use App\Filament\Resources\IncidentResource\Concerns\GuardsEntrySecrets;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The causes of an incident on its hub (INC-02; D-01, D-02, D-06): a state (hypothesis, confirmed, ruled out) and a text,
 * added, edited and deleted in place. The hub shows this manager in its own section, never as a tab. Every write is a call
 * of {@see ChangeIncidentCauses} through the guarded path of {@see GuardsEntrySecrets}; the manager never creates, updates
 * or deletes a row itself. Admin only, and read-only while the incident is archived (PD-4).
 */
#[AccessRule(Audience::AdminOnly, reason: 'The causes of an incident are part of its internal post-mortem; a Partner never sees them.')]
final class IncidentCausesRelationManager extends RelationManager
{
    use EnforcesRelationManagerAccessRule;
    use GuardsEntrySecrets;

    protected static string $relationship = 'causes';

    /**
     * A relation manager on a view page is read-only by default, which would hide the actions.
     */
    public function isReadOnly(): bool
    {
        return false;
    }

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('knowledge.incidents.sections.causes');
    }

    /**
     * The hub shows the title as the heading of its section, so the table carries none of its own.
     */
    protected function getTableHeading(): string
    {
        return '';
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort(static fn (Builder $query): Builder => $query->orderBy('created_at')->orderBy('id'))
            ->columns([
                TextColumn::make('state')
                    ->label(__('knowledge.incident_entries.fields.state'))
                    ->badge(),
                TextColumn::make('text')
                    ->label(__('knowledge.incident_entries.fields.text'))
                    ->wrap(),
            ])
            ->paginated(false)
            ->headerActions([$this->createAction()])
            ->recordActions([$this->editAction(), $this->deleteAction()])
            ->emptyStateHeading(__('knowledge.incident_entries.empty.causes'));
    }

    private function createAction(): Action
    {
        return Action::make('create')
            ->label(__('knowledge.incident_entries.actions.add_cause'))
            ->icon(Heroicon::OutlinedPlus)
            ->modalHeading(__('knowledge.incident_entries.actions.add_cause'))
            ->modalWidth(Width::TwoExtraLarge)
            ->hidden(fn (): bool => $this->incidentArchived())
            ->fillForm(function (): null {
                $this->clearEntryGuard();

                return null;
            })
            ->schema($this->formComponents())
            ->action(function (array $data, Action $action): void {
                $state = $data['state'] ?? null;
                $text = $data['text'] ?? null;

                $this->changeEntry(
                    $action,
                    $data,
                    ['text' => is_string($text) ? $text : null],
                    'added',
                    static fn (User $actor, KnowledgeArticle $hub, bool $acknowledge) => app(ChangeIncidentCauses::class)->add($actor, $hub, $state, $text, $acknowledge),
                );
            });
    }

    private function editAction(): Action
    {
        return Action::make('edit')
            ->label(__('knowledge.incident_entries.actions.edit'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->iconButton()
            ->modalHeading(__('knowledge.incident_entries.actions.edit'))
            ->modalWidth(Width::TwoExtraLarge)
            ->hidden(fn (): bool => $this->incidentArchived())
            ->fillForm(function (Model $record): array {
                assert($record instanceof IncidentCause);

                $this->clearEntryGuard();

                return ['state' => $record->state->value, 'text' => $record->text];
            })
            ->schema($this->formComponents())
            ->action(function (array $data, Action $action, Model $record): void {
                $state = $data['state'] ?? null;
                $text = $data['text'] ?? null;
                $id = $record->getKey();

                $this->changeEntry(
                    $action,
                    $data,
                    ['text' => is_string($text) ? $text : null],
                    'saved',
                    static fn (User $actor, KnowledgeArticle $hub, bool $acknowledge) => app(ChangeIncidentCauses::class)->update($actor, $hub, $id, $state, $text, $acknowledge),
                );
            });
    }

    private function deleteAction(): Action
    {
        return Action::make('delete')
            ->label(__('knowledge.incident_entries.actions.delete'))
            ->icon(Heroicon::OutlinedTrash)
            ->iconButton()
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(__('knowledge.incident_entries.actions.delete_heading'))
            ->modalDescription(__('knowledge.incident_entries.actions.delete_description'))
            ->hidden(fn (): bool => $this->incidentArchived())
            ->action(function (Action $action, Model $record): void {
                $id = $record->getKey();

                $this->changeEntry(
                    $action,
                    [],
                    [],
                    'deleted',
                    static fn (User $actor, KnowledgeArticle $hub, bool $acknowledge) => app(ChangeIncidentCauses::class)->remove($actor, $hub, $id),
                );
            });
    }

    /**
     * The dialog of an add and of an edit: the state, the text and the guard callouts with the acknowledgment toggle.
     *
     * @return array<Component>
     */
    private function formComponents(): array
    {
        return [
            ...$this->entryGuardComponents(),
            Select::make('state')
                ->label(__('knowledge.incident_entries.fields.state'))
                ->options(CauseState::class)
                ->default(CauseState::Hypothesis->value)
                ->native(false)
                ->required()
                ->validationMessages(['required' => __('knowledge.incident_entries.errors.state_invalid')]),
            Textarea::make('text')
                ->label(__('knowledge.incident_entries.fields.text'))
                ->rows(4)
                ->required()
                ->maxLength(IncidentCause::MAX_TEXT_LENGTH)
                ->autofocus()
                ->validationMessages([
                    'required' => __('knowledge.incident_entries.errors.text_required'),
                    'max' => __('knowledge.incident_entries.errors.text_too_long', ['max' => IncidentCause::MAX_TEXT_LENGTH]),
                ]),
        ];
    }
}
