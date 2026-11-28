<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Domain\Knowledge\Actions\IncidentDetails;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Enums\IncidentSeverity;
use App\Domain\Knowledge\Enums\IncidentStatus;
use App\Domain\Knowledge\Guard\Severity;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Queries\ArticleImages;
use App\Domain\Knowledge\Support\IncidentTime;
use App\Domain\Knowledge\Support\KnowledgeMarkdown;
use App\Domain\Shared\Auth\AccessRule;
use App\Domain\Shared\Auth\Audience;
use App\Filament\Concerns\EnforcesResourceAccessRule;
use App\Filament\Concerns\InKnowledgeGroup;
use App\Filament\RelationManagers\KnowledgeArticleHistoryRelationManager;
use App\Filament\RelationManagers\KnowledgeArticleImagesRelationManager;
use App\Filament\Resources\IncidentResource\Pages\CompareIncidentVersions;
use App\Filament\Resources\IncidentResource\Pages\CreateIncident;
use App\Filament\Resources\IncidentResource\Pages\EditIncident;
use App\Filament\Resources\IncidentResource\Pages\ListIncidents;
use App\Filament\Resources\IncidentResource\Pages\ListIncidentVersions;
use App\Filament\Resources\IncidentResource\Pages\ViewIncident;
use App\Filament\Resources\IncidentResource\Pages\ViewIncidentVersion;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentActionsRelationManager;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentCausesRelationManager;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentFollowUpsRelationManager;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentTimelineRelationManager;
use App\Filament\Resources\KnowledgeArticleResource\Concerns\ArticleScreens;
use App\Filament\Resources\KnowledgeArticleResource\Concerns\ImageUploadForm;
use App\Providers\LocalisationServiceProvider;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\Page;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\HtmlString;
use Livewire\Component as LivewireComponent;

/**
 * The Admin screens of the incidents: the list with the severity, status and archived filters, the create screen with
 * the zone-aware time entry, the hub that shows the metadata block above the description, and the edit and version
 * screens of the description (INC-01, INC-04; D-02 to D-07).
 *
 * The incident is one row of the knowledge table (kind `incident`), so the edit, versions, version and compare pages are
 * the article pages reused under this resource. Only the title, the body and the classification are versioned (D-02);
 * the metadata is entered on the create screen and changed through its own details action (never through the versioned
 * save), and an incident has no folder (PD-4). A Partner never sees an incident (D-19, INC-06).
 */
#[AccessRule(Audience::AdminOnly, reason: 'Incidents are internal post-mortems of the Admin; no client view exists in v1.1.')]
final class IncidentResource extends Resource
{
    use ArticleScreens;
    use EnforcesResourceAccessRule;
    use InKnowledgeGroup;

    protected static ?string $model = KnowledgeArticle::class;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?int $navigationSort = 20;

    public static function getNavigationLabel(): string
    {
        return __('knowledge.incidents.navigation_label');
    }

    public static function getNavigationIcon(): Heroicon
    {
        return Heroicon::OutlinedExclamationTriangle;
    }

    public static function getModelLabel(): string
    {
        return __('knowledge.incidents.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('knowledge.incidents.plural_model_label');
    }

    /**
     * Archived incidents stay reachable: the archived switch decides what the list shows. Only the kind Incident belongs
     * to this resource, so a general article or a sub-page id under an incident URL answers 404 (T-21-16).
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class])
            ->where('kind', ArticleKind::Incident->value);
    }

    /**
     * An archived incident opens by its URL.
     */
    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class])
            ->where('kind', ArticleKind::Incident->value);
    }

    /**
     * The five metadata fields of an incident, in the order of the create screen (D-03, D-04, D-05). The details modal
     * of the hub reuses them.
     *
     * The time is entered as the wall-clock time of the chosen zone: the picker reads and writes its state in that zone
     * and its state cast converts to the application zone (UTC) when the form is dehydrated, so the submitted value is
     * the UTC instant that IncidentDetails reads. An unknown zone falls back to the default zone for the picker only;
     * the save refuses it with a field error under the zone select.
     *
     * @return array<Component>
     */
    public static function metadataFields(): array
    {
        return [
            Select::make('occurred_timezone')
                ->label(__('knowledge.incidents.fields.occurred_timezone'))
                ->options(static fn (): array => IncidentTime::zoneOptions())
                ->default(IncidentTime::DEFAULT_ZONE)
                ->searchable()
                ->native(false)
                ->required()
                ->live(),
            DateTimePicker::make('occurred_at')
                ->label(__('knowledge.incidents.fields.occurred_at'))
                ->helperText(__('knowledge.incidents.fields.occurred_at_helper'))
                ->seconds(false)
                ->required()
                ->timezone(static function (Get $get): string {
                    $zone = $get('occurred_timezone');

                    return is_string($zone) && IncidentTime::isKnownZone($zone) ? $zone : IncidentTime::DEFAULT_ZONE;
                }),
            Select::make('severity')
                ->label(__('knowledge.incidents.fields.severity'))
                ->options(IncidentSeverity::class)
                ->native(false)
                ->required(),
            Select::make('incident_status')
                ->label(__('knowledge.incidents.fields.status'))
                ->options(IncidentStatus::class)
                ->default(IncidentStatus::Open->value)
                ->native(false)
                ->required(),
            TextInput::make('affected_system')
                ->label(__('knowledge.incidents.fields.affected_system'))
                ->helperText(__('knowledge.incidents.fields.affected_system_helper'))
                ->required()
                ->maxLength(IncidentDetails::MAX_AFFECTED_SYSTEM_LENGTH),
        ];
    }

    /**
     * The form of the edit screen: the title, the description with its tabs, the classification without a folder and the
     * sensitive toggle. The metadata is not part of it, so an edit never writes a version for a metadata change alone.
     */
    public static function form(Schema $schema): Schema
    {
        return static::incidentForm($schema, false);
    }

    /**
     * The form of the create screen: the same fields with the details section on top.
     */
    public static function createForm(Schema $schema): Schema
    {
        return static::incidentForm($schema, true);
    }

    private static function incidentForm(Schema $schema, bool $withDetails): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                // The secret-guard feedback of a refused save, danger first (D-01, D-03). Each callout shows only the
                // rule and the line of its findings, never the matched text.
                static::guardCallout(Severity::Blocking, 'danger', Heroicon::OutlinedShieldExclamation, 'blocking'),
                static::guardCallout(Severity::Ambiguous, 'warning', Heroicon::OutlinedExclamationTriangle, 'ambiguous'),
                ...($withDetails
                    ? [
                        Section::make(__('knowledge.incidents.sections.details'))
                            ->columns(['md' => 2])
                            ->schema(static::metadataFields()),
                    ]
                    : []),
                TextInput::make('title')
                    ->label(__('knowledge.fields.title'))
                    ->required()
                    ->maxLength(KnowledgeArticle::MAX_TITLE_LENGTH)
                    ->validationMessages(['required' => __('knowledge.errors.title_required')])
                    ->autofocus(static fn (LivewireComponent $livewire): bool => $livewire instanceof CreateRecord),
                static::editorTabs([static::editorField('body', __('knowledge.incidents.fields.description'))]),
                // Shown while the tab roundtrip runs: an inactive tab renders nothing, so the indicator sits outside it.
                Html::make(static fn (): HtmlString => static::previewLoadingIndicator()),
                static::classificationSection(withFolder: false),
                // An image is not covered by the secret scan: after the first stored upload the Admin is told so, right
                // above the sensitive toggle that is the answer to it (D-05).
                Callout::make(__('knowledge.images.notice'))
                    ->color('warning')
                    ->icon(Heroicon::OutlinedExclamationTriangle)
                    ->extraAttributes(['role' => 'status', 'data-kokpit-image-notice' => ''])
                    ->visible(static fn (LivewireComponent $livewire): bool => $livewire instanceof ImageUploadForm && $livewire->showsImageNotice()),
                Toggle::make('sensitive')
                    ->label(__('knowledge.fields.sensitive'))
                    ->helperText(__('knowledge.fields.sensitive_helper')),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            // The body is large and private: the list never loads it. The archived switch is applied here and not in
            // the filter, because a filter callback runs only while the filter is on, and the default is the other way.
            ->modifyQueryUsing(static function (Builder $query, HasTable $livewire, bool $isResolvingRecord): Builder {
                $query->select([
                    'id',
                    'kind',
                    'title',
                    'incident_number',
                    'occurred_at',
                    'occurred_timezone',
                    'severity',
                    'incident_status',
                    'affected_system',
                    'deleted_at',
                ]);

                $showArchived = (bool) data_get($livewire->getTableFilterState('show_archived'), 'isActive', false);

                return $showArchived || $isResolvingRecord ? $query : $query->whereNull('deleted_at');
            })
            ->columns([
                TextColumn::make('incident_number')
                    ->label(__('knowledge.incidents.columns.number'))
                    ->state(static fn (KnowledgeArticle $record): ?string => $record->incidentReference())
                    ->weight(FontWeight::SemiBold)
                    ->sortable(),
                TextColumn::make('title')
                    ->label(__('knowledge.incidents.columns.title'))
                    ->weight(FontWeight::SemiBold)
                    ->lineClamp(1)
                    ->tooltip(static fn (string $state): string => $state)
                    ->color(static fn (KnowledgeArticle $record): ?string => $record->trashed() ? 'gray' : null),
                TextColumn::make('occurred_at')
                    ->label(__('knowledge.incidents.columns.occurred_at'))
                    ->state(static fn (KnowledgeArticle $record): ?string => $record->occurred_at === null || $record->occurred_timezone === null
                        ? null
                        : IncidentTime::format($record->occurred_at, $record->occurred_timezone))
                    ->sortable(),
                TextColumn::make('severity')
                    ->label(__('knowledge.incidents.columns.severity'))
                    ->badge()
                    ->sortable(),
                TextColumn::make('incident_status')
                    ->label(__('knowledge.incidents.columns.status'))
                    ->badge()
                    ->sortable(),
                TextColumn::make('affected_system')
                    ->label(__('knowledge.incidents.columns.affected_system'))
                    ->lineClamp(1)
                    ->tooltip(static fn (?string $state): ?string => $state),
                TextColumn::make('archived')
                    ->label('')
                    ->state(static fn (KnowledgeArticle $record): ?string => $record->trashed() ? trans()->string('knowledge.badges.archived') : null)
                    ->badge()
                    ->color('gray'),
            ])
            ->filters([
                SelectFilter::make('severity')
                    ->label(__('knowledge.incidents.filters.severity'))
                    ->options(IncidentSeverity::class),
                SelectFilter::make('incident_status')
                    ->label(__('knowledge.incidents.filters.status'))
                    ->options(IncidentStatus::class),
                Filter::make('show_archived')
                    ->label(__('knowledge.filters.show_archived'))
                    ->toggle(),
            ])
            ->recordActions([
                static::editAction(EditAction::make())->iconButton(),
                static::archiveAction()->iconButton(),
                static::restoreAction()->iconButton(),
            ])
            ->recordUrl(static fn (KnowledgeArticle $record): string => static::getUrl('view', ['record' => $record]))
            ->defaultSort('occurred_at', 'desc')
            ->emptyStateHeading(static fn (HasTable $livewire): string => data_get($livewire->getTableFilterState('show_archived'), 'isActive', false)
                ? trans()->string('knowledge.incidents.empty.archived_heading')
                : trans()->string('knowledge.incidents.empty.list_heading'))
            ->emptyStateActions([
                CreateAction::make()
                    ->label(__('knowledge.incidents.actions.create'))
                    ->icon(Heroicon::OutlinedPlus)
                    ->url(static fn (): string => static::getUrl('create'))
                    ->visible(static fn (HasTable $livewire): bool => ! (bool) data_get($livewire->getTableFilterState('show_archived'), 'isActive', false)),
            ])
            ->emptyStateDescription(static fn (HasTable $livewire): ?string => data_get($livewire->getTableFilterState('show_archived'), 'isActive', false)
                ? null
                : trans()->string('knowledge.incidents.empty.list_description'));
    }

    /**
     * The hub of one incident as one schema: the metadata block, then the description rendered by the one renderer. The
     * hub page itself composes the same two builders around its four section managers (D-06).
     */
    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            ...static::metadataComponents(),
            ...static::descriptionComponents(),
        ]);
    }

    /**
     * The metadata block on top of the hub.
     *
     * @return array<Component>
     */
    public static function metadataComponents(): array
    {
        return [
            View::make('filament.knowledge.incident-meta')
                ->columnSpanFull()
                ->viewData(static fn (KnowledgeArticle $record): array => [
                    'reference' => $record->incidentReference(),
                    'severityLabel' => $record->severity?->getLabel(),
                    'severityColor' => $record->severity?->getColor(),
                    'statusLabel' => $record->incident_status?->getLabel(),
                    'statusColor' => $record->incident_status?->getColor(),
                    'occurred' => $record->occurred_at === null || $record->occurred_timezone === null
                        ? null
                        : IncidentTime::format($record->occurred_at, $record->occurred_timezone),
                    'affectedSystem' => $record->affected_system,
                    'version' => $record->version_no,
                    'editedAt' => $record->edited_at->setTimezone('Europe/Prague')->format(LocalisationServiceProvider::DATE_TIME_FORMAT),
                    'sensitive' => $record->sensitive,
                    'archived' => $record->trashed(),
                    ...static::classificationMeta($record),
                ]),
        ];
    }

    /**
     * The description section of the hub, below the four post-mortem sections.
     *
     * @return array<Component>
     */
    public static function descriptionComponents(): array
    {
        return [
            Section::make(__('knowledge.incidents.sections.description'))
                ->columnSpanFull()
                ->schema([
                    View::make('filament.knowledge.prose')
                        ->viewData(static fn (KnowledgeArticle $record): array => [
                            // The incident's own images only (D-13): a pending image of the Admin does not show here.
                            'html' => app(KnowledgeMarkdown::class)->render(
                                (string) $record->body_md,
                                app(ArticleImages::class)->forBody((string) $record->body_md, (string) $record->getKey()),
                            ),
                            'emptyText' => __('knowledge.empty.body'),
                            // An empty body invites the Admin to write one; an archived incident has no edit screen.
                            'emptyActionUrl' => $record->trashed() ? null : static::getUrl('edit', ['record' => $record]),
                            'emptyActionLabel' => __('knowledge.actions.edit'),
                        ]),
                ]),
        ];
    }

    /**
     * History and images are the tabs below the hub; the four section managers are embedded in the hub itself, so the
     * hub page lists only the first two as tabs (ViewIncident::getRelationManagers). They are listed here so the panel
     * registry and the access audits see every component.
     */
    public static function getRelations(): array
    {
        return [
            KnowledgeArticleHistoryRelationManager::class,
            KnowledgeArticleImagesRelationManager::class,
            IncidentCausesRelationManager::class,
            IncidentTimelineRelationManager::class,
            IncidentActionsRelationManager::class,
            IncidentFollowUpsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListIncidents::route('/'),
            'create' => CreateIncident::route('/create'),
            'view' => ViewIncident::route('/{record}'),
            'edit' => EditIncident::route('/{record}/edit'),
            // The static compare path is registered before the parameter path, and the version page answers 404 for a
            // version that is not all digits, so the order is not the only guard (R-19-06-1).
            'versions' => ListIncidentVersions::route('/{record}/versions'),
            'compare' => CompareIncidentVersions::route('/{record}/versions/compare'),
            'version' => ViewIncidentVersion::route('/{record}/versions/{version}'),
        ];
    }

    /**
     * The sub-navigation of every screen of one incident: Zobrazit, Upravit and Verze. An archived incident has no edit
     * screen (its URL answers 404), so Upravit is left out for it.
     *
     * @return array<NavigationItem|NavigationGroup>
     */
    public static function getRecordSubNavigation(Page $page): array
    {
        $record = $page->getSubNavigationParameters()['record'] ?? null;
        $archived = $record instanceof KnowledgeArticle && $record->trashed();

        return $page->generateNavigationItems(array_values(array_filter([
            ViewIncident::class,
            $archived ? null : EditIncident::class,
            ListIncidentVersions::class,
        ])));
    }
}
