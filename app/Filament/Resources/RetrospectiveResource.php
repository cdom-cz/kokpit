<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\RefreshRetrospectiveOverview;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Exceptions\InvalidRetrospectiveSection;
use App\Domain\Knowledge\Guard\Severity;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\RetrospectiveTimeOverview;
use App\Domain\Knowledge\Queries\ArticleImages;
use App\Domain\Knowledge\Support\KnowledgeMarkdown;
use App\Domain\Knowledge\Support\RetrospectiveSections;
use App\Domain\Shared\Auth\AccessRule;
use App\Domain\Shared\Auth\Audience;
use App\Domain\TimeTracking\Support\DurationFormat;
use App\Filament\Concerns\EnforcesResourceAccessRule;
use App\Filament\Concerns\InKnowledgeGroup;
use App\Filament\RelationManagers\KnowledgeArticleHistoryRelationManager;
use App\Filament\RelationManagers\KnowledgeArticleImagesRelationManager;
use App\Filament\Resources\KnowledgeArticleResource\Concerns\ArticleScreens;
use App\Filament\Resources\KnowledgeArticleResource\Concerns\ImageUploadForm;
use App\Filament\Resources\RetrospectiveResource\Pages\CompareRetrospectiveVersions;
use App\Filament\Resources\RetrospectiveResource\Pages\EditRetrospective;
use App\Filament\Resources\RetrospectiveResource\Pages\ListRetrospectives;
use App\Filament\Resources\RetrospectiveResource\Pages\ListRetrospectiveVersions;
use App\Filament\Resources\RetrospectiveResource\Pages\ViewRetrospective;
use App\Filament\Resources\RetrospectiveResource\Pages\ViewRetrospectiveVersion;
use App\Providers\LocalisationServiceProvider;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\HtmlString;
use Livewire\Component as LivewireComponent;

/**
 * The Admin screens of the retrospectives (RETRO-01, RETRO-03, RETRO-04, NAV-01; D-15 to D-19): the list of the
 * retrospectives of all projects, the view screen with the composed body and the time overview, and the version screens
 * of the reused article pages.
 *
 * A retrospective is one row of the knowledge table (kind `retrospective`). It is created only by the button of the
 * project detail, so this resource has no create screen; its edit screen has four editors, one per fixed section, over
 * the one stored body (D-17). The time overview is a stored snapshot kept outside the body
 * and the versions; it shows durations only and the Refresh action recomputes it. A Partner never sees any of it.
 */
#[AccessRule(Audience::AdminOnly, reason: 'Retrospectives and their time overview are internal to the Admin; a Partner never sees one.')]
final class RetrospectiveResource extends Resource
{
    use ArticleScreens;
    use EnforcesResourceAccessRule;
    use InKnowledgeGroup;

    protected static ?string $model = KnowledgeArticle::class;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?int $navigationSort = 30;

    public static function getNavigationLabel(): string
    {
        return __('knowledge.retrospectives.navigation_label');
    }

    public static function getNavigationIcon(): Heroicon
    {
        return Heroicon::OutlinedClipboardDocumentCheck;
    }

    public static function getModelLabel(): string
    {
        return __('knowledge.retrospectives.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('knowledge.retrospectives.plural_model_label');
    }

    /**
     * A retrospective is made by the button of the project detail only (D-16).
     */
    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * Archived retrospectives stay reachable: the archived switch decides what the list shows. Only the kind
     * Retrospective belongs to this resource, so a general article, an incident or a sub-page id under a retrospective
     * URL answers 404.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class])
            ->where('kind', ArticleKind::Retrospective->value);
    }

    /**
     * An archived retrospective opens by its URL.
     */
    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class])
            ->where('kind', ArticleKind::Retrospective->value);
    }

    /**
     * The form of the edit screen: the title, the tabs Psaní and Náhled around the four section editors and the sensitive
     * toggle (RETRO-02, D-17). There is no classification section: the client and the project of a retrospective are
     * fixed by its creation. The four editors are the general editor field, so each one carries the same data attributes
     * and the same image flow; the texts travel to the preview and to the save through the keys `section_<key>`.
     */
    public static function form(Schema $schema): Schema
    {
        $editors = [];

        foreach (RetrospectiveSections::KEYS as $key) {
            $editors[] = self::editorField('section_'.$key, trans()->string('knowledge.retrospectives.sections.'.$key));
        }

        return $schema
            ->columns(1)
            ->components([
                // The secret-guard feedback of a refused save, danger first (D-01, D-03).
                self::guardCallout(Severity::Blocking, 'danger', Heroicon::OutlinedShieldExclamation, 'blocking'),
                self::guardCallout(Severity::Ambiguous, 'warning', Heroicon::OutlinedExclamationTriangle, 'ambiguous'),
                TextInput::make('title')
                    ->label(__('knowledge.fields.title'))
                    ->required()
                    ->maxLength(KnowledgeArticle::MAX_TITLE_LENGTH)
                    ->validationMessages(['required' => __('knowledge.errors.title_required')]),
                Tabs::make()
                    ->key('editor')
                    ->livewireProperty('activeTab')
                    ->tabs([
                        'write' => Tab::make(__('knowledge.tabs.write'))
                            ->schema($editors),
                        'preview' => Tab::make(__('knowledge.tabs.preview'))
                            ->schema([
                                Html::make(static fn (Get $get, ?Model $record): HtmlString => self::sectionsPreview(
                                    [
                                        'section_description' => $get('section_description'),
                                        'section_went_well' => $get('section_went_well'),
                                        'section_learned' => $get('section_learned'),
                                        'section_do_better' => $get('section_do_better'),
                                    ],
                                    $record instanceof Model ? (string) $record->getKey() : null,
                                )),
                            ]),
                    ]),
                // Shown while the tab roundtrip runs: an inactive tab renders nothing, so the indicator sits outside it.
                Html::make(static fn (): HtmlString => self::previewLoadingIndicator()),
                // An image is not covered by the secret scan (D-05); the notice appears after the first stored upload.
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

    /**
     * The four section texts of a form state, by section key: a missing or non-text value is an empty text.
     *
     * @param  array<array-key, mixed>  $state  the form state with the keys `section_<key>`
     * @return array<string, string>
     */
    public static function sectionTexts(array $state): array
    {
        $texts = [];

        foreach (RetrospectiveSections::KEYS as $key) {
            $value = $state['section_'.$key] ?? null;
            $texts[$key] = is_string($value) ? $value : '';
        }

        return $texts;
    }

    /**
     * Whether the four texts together are over the body limit, counted on the raw texts. The composed body is longer by
     * the headings, which the save checks on its own; this check is cheap and runs before anything is parsed (T-18-52).
     *
     * @param  array<string, string>  $texts
     */
    public static function sectionsTooLong(array $texts): bool
    {
        return array_sum(array_map(mb_strlen(...), $texts)) > KnowledgeArticle::MAX_BODY_LENGTH;
    }

    /**
     * The key of the longest section, which the "too long" refusal is shown under.
     *
     * @param  array<string, string>  $texts
     */
    public static function longestSection(array $texts): string
    {
        $longest = RetrospectiveSections::KEYS[0];

        foreach (RetrospectiveSections::KEYS as $key) {
            if (mb_strlen($texts[$key] ?? '') > mb_strlen($texts[$longest] ?? '')) {
                $longest = $key;
            }
        }

        return $longest;
    }

    /**
     * The refusal text for a section the composition refused.
     */
    public static function sectionRefusal(InvalidRetrospectiveSection $invalid): string
    {
        return trans()->string('knowledge.retrospectives.errors.'.match ($invalid->reason) {
            InvalidRetrospectiveSection::REASON_FENCE => 'unclosed_fence',
            InvalidRetrospectiveSection::REASON_NUL => 'nul_character',
            default => 'heading_in_section',
        });
    }

    /**
     * The preview of the four unsaved texts: the composed body rendered like the view screen. A section the composition
     * refuses shows the refusal of that section instead of a preview, and an oversized text shows the "too long" notice.
     *
     * @param  array<string, mixed>  $state
     */
    public static function sectionsPreview(array $state, ?string $articleId): HtmlString
    {
        $texts = self::sectionTexts($state);

        if (self::sectionsTooLong($texts)) {
            return self::previewRefusal(trans()->string('knowledge.retrospectives.errors.too_long'));
        }

        try {
            $body = RetrospectiveSections::compose($texts);
        } catch (InvalidRetrospectiveSection $invalid) {
            return self::previewRefusal(
                trans()->string('knowledge.retrospectives.sections.'.$invalid->section).': '.self::sectionRefusal($invalid),
            );
        }

        return self::previewHtml($body, $articleId);
    }

    private static function previewRefusal(string $message): HtmlString
    {
        return new HtmlString('<p role="alert" style="color:var(--danger-600);">'.e($message).'</p>');
    }

    public static function table(Table $table): Table
    {
        return $table
            // The body is large and private: the list never loads it. The archived switch is applied here and not in
            // the filter, because a filter callback runs only while the filter is on, and the default is the other way.
            ->modifyQueryUsing(
                /**
                 * @param  Builder<KnowledgeArticle>  $query
                 * @return Builder<KnowledgeArticle>
                 */
                static function (Builder $query, HasTable $livewire, bool $isResolvingRecord): Builder {
                    $query
                        ->select(['id', 'kind', 'title', 'edited_at', 'project_id', 'deleted_at'])
                        // An archived project stays named in the list of its retrospective.
                        ->with(['project' => static fn ($project) => $project->withoutGlobalScope(SoftDeletingScope::class)]);

                    $showArchived = (bool) data_get($livewire->getTableFilterState('show_archived'), 'isActive', false);

                    return $showArchived || $isResolvingRecord ? $query : $query->whereNull('deleted_at');
                },
            )
            ->columns([
                TextColumn::make('project')
                    ->label(__('knowledge.retrospectives.columns.project'))
                    ->state(static fn (KnowledgeArticle $record): ?string => $record->project === null
                        ? null
                        : $record->project->key.' · '.$record->project->name)
                    ->weight(FontWeight::SemiBold)
                    ->lineClamp(1),
                TextColumn::make('title')
                    ->label(__('knowledge.retrospectives.columns.title'))
                    ->lineClamp(1)
                    ->tooltip(static fn (string $state): string => $state)
                    ->color(static fn (KnowledgeArticle $record): ?string => $record->trashed() ? 'gray' : null),
                TextColumn::make('edited_at')
                    ->label(__('knowledge.retrospectives.columns.edited_at'))
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('archived')
                    ->label('')
                    ->state(static fn (KnowledgeArticle $record): ?string => $record->trashed() ? trans()->string('knowledge.badges.archived') : null)
                    ->badge()
                    ->color('gray'),
            ])
            ->filters([
                Filter::make('show_archived')
                    ->label(__('knowledge.filters.show_archived'))
                    ->toggle(),
            ])
            ->recordActions([
                self::editAction(EditAction::make())->iconButton(),
                self::archiveAction()->iconButton(),
                self::restoreAction()->iconButton(),
            ])
            ->recordUrl(static fn (KnowledgeArticle $record): string => self::getUrl('view', ['record' => $record]))
            ->defaultSort('edited_at', 'desc')
            ->emptyStateHeading(static fn (HasTable $livewire): string => data_get($livewire->getTableFilterState('show_archived'), 'isActive', false)
                ? trans()->string('knowledge.retrospectives.empty.archived_heading')
                : trans()->string('knowledge.retrospectives.empty.list_heading'))
            ->emptyStateDescription(static fn (HasTable $livewire): ?string => data_get($livewire->getTableFilterState('show_archived'), 'isActive', false)
                ? null
                : trans()->string('knowledge.retrospectives.empty.list_description'));
    }

    /**
     * The read-only screen of one retrospective: the meta line, the time overview with its Refresh action, then the
     * composed body rendered by the one renderer. The overview is not part of the body (D-18).
     */
    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.knowledge.article-meta')
                ->columnSpanFull()
                ->viewData(static fn (KnowledgeArticle $record): array => [
                    'version' => $record->version_no,
                    'editedAt' => $record->edited_at->setTimezone('Europe/Prague')->format(LocalisationServiceProvider::DATE_TIME_FORMAT),
                    'sensitive' => $record->sensitive,
                    'archived' => $record->trashed(),
                    ...self::classificationMeta($record),
                ]),
            Section::make(__('knowledge.overview.heading'))
                ->key('overview')
                ->columnSpanFull()
                ->headerActions([self::refreshOverviewAction()])
                ->schema([
                    View::make('filament.knowledge.retrospective-overview')
                        ->viewData(static fn (KnowledgeArticle $record): array => self::overviewData($record)),
                ]),
            Section::make()
                ->columnSpanFull()
                ->schema([
                    View::make('filament.knowledge.prose')
                        ->viewData(static fn (KnowledgeArticle $record): array => [
                            // The retrospective's own images only (D-13): a pending image of the Admin does not show here.
                            'html' => app(KnowledgeMarkdown::class)->render(
                                (string) $record->body_md,
                                app(ArticleImages::class)->forBody((string) $record->body_md, (string) $record->getKey()),
                            ),
                            'emptyText' => __('knowledge.empty.body'),
                            // An empty body invites the Admin to write one; an archived retrospective has no edit screen.
                            'emptyActionUrl' => $record->trashed() ? null : self::getUrl('edit', ['record' => $record]),
                            'emptyActionLabel' => __('knowledge.actions.edit'),
                        ]),
                ]),
        ]);
    }

    /**
     * The figures of the overview block as the view shows them: durations as H:MM, the difference to the estimate in
     * words, the computation time in Prague time and its age. No rate, price or amount is formed here (D-18). An
     * overview that does not exist yet is `exists => false` (the view screen writes it on the first open).
     *
     * @return array<string, mixed>
     */
    public static function overviewData(KnowledgeArticle $record): array
    {
        $overview = RetrospectiveTimeOverview::query()->where('retrospective_id', $record->getKey())->first();

        if ($overview === null) {
            return ['exists' => false];
        }

        $estimate = $overview->estimate_seconds;
        $difference = null;

        if ($estimate !== null) {
            $seconds = $overview->worked_seconds - $estimate;
            // Whole minutes, as every duration is shown: a few seconds apart is "on the estimate".
            $time = DurationFormat::hoursMinutes(intdiv(abs($seconds), 60) * 60);

            $difference = match (true) {
                intdiv(abs($seconds), 60) === 0 => trans()->string('knowledge.overview.on_estimate'),
                $seconds > 0 => trans()->string('knowledge.overview.over', ['time' => $time]),
                default => trans()->string('knowledge.overview.under', ['time' => $time]),
            };
        }

        $computedAt = $overview->computed_at;

        return [
            'exists' => true,
            'worked' => DurationFormat::hoursMinutes($overview->worked_seconds),
            'billed' => DurationFormat::hoursMinutes($overview->billed_seconds),
            'unbilled' => DurationFormat::hoursMinutes($overview->unbilled_seconds),
            'nonBillable' => DurationFormat::hoursMinutes($overview->non_billable_seconds),
            'estimate' => $estimate === null ? null : DurationFormat::hoursMinutes($estimate),
            'difference' => $difference,
            'computed' => trans()->string('knowledge.overview.computed_at', [
                'time' => $computedAt->setTimezone('Europe/Prague')->format(LocalisationServiceProvider::DATE_TIME_FORMAT),
                'age' => $computedAt->diffForHumans(),
            ]),
        ];
    }

    /**
     * "Přepočítat" in the header of the overview section (D-18, R-21-12-5): recomputes the snapshot, writes no version
     * and is hidden for an archived retrospective. The Livewire endpoint is public: the Admin check is repeated in the
     * body, and the Action authorises again.
     */
    public static function refreshOverviewAction(): Action
    {
        return Action::make('refreshOverview')
            ->label(__('knowledge.overview.refresh'))
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('gray')
            ->visible(static function (LivewireComponent $livewire): bool {
                $record = $livewire instanceof ViewRetrospective ? $livewire->getRecord() : null;

                return $record instanceof KnowledgeArticle && ! $record->trashed();
            })
            ->action(static function (LivewireComponent $livewire): void {
                abort_unless(RetrospectiveResource::canAccess(), 403);

                $record = $livewire instanceof ViewRetrospective ? $livewire->getRecord() : null;
                assert($record instanceof KnowledgeArticle);

                $actor = auth()->user();
                assert($actor instanceof User);

                app(RefreshRetrospectiveOverview::class)->handle($actor, $record);

                Notification::make()
                    ->success()
                    ->title(trans()->string('knowledge.overview.refreshed'))
                    ->send();
            });
    }

    /**
     * History and images are the tabs below the view screen.
     */
    public static function getRelations(): array
    {
        return [
            KnowledgeArticleHistoryRelationManager::class,
            KnowledgeArticleImagesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRetrospectives::route('/'),
            'view' => ViewRetrospective::route('/{record}'),
            'edit' => EditRetrospective::route('/{record}/edit'),
            // The static compare path is registered before the parameter path, and the version page answers 404 for a
            // version that is not all digits, so the order is not the only guard (R-19-06-1).
            'versions' => ListRetrospectiveVersions::route('/{record}/versions'),
            'compare' => CompareRetrospectiveVersions::route('/{record}/versions/compare'),
            'version' => ViewRetrospectiveVersion::route('/{record}/versions/{version}'),
        ];
    }

    /**
     * The sub-navigation of every screen of one retrospective: Zobrazit, Upravit and Verze. An archived retrospective has
     * no edit screen (its URL answers 404), so Upravit is left out for it.
     *
     * @return array<NavigationItem|NavigationGroup>
     */
    public static function getRecordSubNavigation(Page $page): array
    {
        $record = $page->getSubNavigationParameters()['record'] ?? null;
        $archived = $record instanceof KnowledgeArticle && $record->trashed();

        return $page->generateNavigationItems(array_values(array_filter([
            ViewRetrospective::class,
            $archived ? null : EditRetrospective::class,
            ListRetrospectiveVersions::class,
        ])));
    }
}
