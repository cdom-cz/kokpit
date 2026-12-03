<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Domain\Knowledge\Actions\SharingHiddenReason;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Guard\Severity;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Queries\ArticleImages;
use App\Domain\Knowledge\Support\KnowledgeMarkdown;
use App\Domain\Shared\Auth\AccessRule;
use App\Domain\Shared\Auth\Audience;
use App\Filament\Concerns\EnforcesResourceAccessRule;
use App\Filament\Concerns\InKnowledgeGroup;
use App\Filament\RelationManagers\KnowledgeArticleHistoryRelationManager;
use App\Filament\RelationManagers\KnowledgeArticleImagesRelationManager;
use App\Filament\Resources\KnowledgeArticleResource\Concerns\ArticleScreens;
use App\Filament\Resources\KnowledgeArticleResource\Concerns\ImageUploadForm;
use App\Filament\Resources\KnowledgeArticleResource\Pages\CompareArticleVersions;
use App\Filament\Resources\KnowledgeArticleResource\Pages\CreateKnowledgeArticle;
use App\Filament\Resources\KnowledgeArticleResource\Pages\EditKnowledgeArticle;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ListArticleVersions;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ListKnowledgeArticles;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ViewArticleVersion;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ViewKnowledgeArticle;
use App\Providers\LocalisationServiceProvider;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Pages\Page;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\HtmlString;
use Livewire\Component as LivewireComponent;

/**
 * The Admin screens of the general knowledge articles: the list with the archived switch and the view screen that
 * renders the body through the one renderer (KB-02, KB-03, D-06, D-13).
 *
 * This resource lists only articles of the kind General; incidents and retrospectives get their own resources in a
 * later phase. Archiving is a soft delete, so an archived article stays reachable on its view URL. There is no
 * force-delete, no bulk action and no table search here.
 */
#[AccessRule(Audience::AdminOnly, reason: 'Knowledge articles are internal notes of the Admin; a Partner reads only the shared ones, through the Partner knowledge list.')]
final class KnowledgeArticleResource extends Resource
{
    use ArticleScreens;
    use EnforcesResourceAccessRule;
    use InKnowledgeGroup;

    protected static ?string $model = KnowledgeArticle::class;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?int $navigationSort = 10;

    public static function getNavigationLabel(): string
    {
        return __('knowledge.articles.navigation_label');
    }

    public static function getNavigationIcon(): Heroicon
    {
        return Heroicon::OutlinedBookOpen;
    }

    public static function getModelLabel(): string
    {
        return __('knowledge.articles.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('knowledge.articles.plural_model_label');
    }

    /**
     * Archived articles stay reachable: the archived switch decides what the list shows. Only the general kind
     * belongs to this resource.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class])
            ->where('kind', ArticleKind::General->value);
    }

    /**
     * An archived article opens by its URL.
     */
    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class])
            ->where('kind', ArticleKind::General->value);
    }

    /**
     * The form of the create screen and of the edit screen: the title, the tabs Psaní and Náhled and the
     * sensitive toggle, in one column (KB-01, D-06, D-07).
     *
     * The body is the only field the preview reads. It is not live: typing sends no request and the text travels
     * with the next call, which is the tab switch, a save or the save-anyway button.
     */
    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                // The secret-guard feedback of a refused save, danger first (D-01, D-03). Each callout shows only the
                // rule and the line of its findings, never the matched text.
                self::guardCallout(Severity::Blocking, 'danger', Heroicon::OutlinedShieldExclamation, 'blocking'),
                self::guardCallout(Severity::Ambiguous, 'warning', Heroicon::OutlinedExclamationTriangle, 'ambiguous'),
                TextInput::make('title')
                    ->label(__('knowledge.fields.title'))
                    ->required()
                    ->maxLength(KnowledgeArticle::MAX_TITLE_LENGTH)
                    ->validationMessages(['required' => __('knowledge.errors.title_required')])
                    ->autofocus(static fn (LivewireComponent $livewire): bool => $livewire instanceof CreateKnowledgeArticle),
                self::editorTabs([self::editorField('body', __('knowledge.fields.body'))]),
                // Shown while the tab roundtrip runs: an inactive tab renders nothing, so the indicator sits outside it.
                Html::make(static fn (): HtmlString => self::previewLoadingIndicator()),
                self::classificationSection(true),
                // An image is not covered by the secret scan: after the first stored upload the Admin is told so, right
                // above the sensitive toggle that is the answer to it (D-05). A rendered component, so a later morph keeps
                // it; there is no action in it.
                Callout::make(__('knowledge.images.notice'))
                    ->color('warning')
                    ->icon(Heroicon::OutlinedExclamationTriangle)
                    ->extraAttributes(['role' => 'status', 'data-kokpit-image-notice' => ''])
                    ->visible(static fn (LivewireComponent $livewire): bool => $livewire instanceof ImageUploadForm && $livewire->showsImageNotice()),
                Toggle::make('sensitive')
                    ->label(__('knowledge.fields.sensitive'))
                    // A shared article is withdrawn by a save that marks it sensitive (D-04): said only while shared.
                    ->helperText(static fn (?KnowledgeArticle $record): string => $record?->client_visible === true
                        ? trans()->string('knowledge.fields.sensitive_helper').' '.trans()->string('knowledge.sharing.helper_sensitive')
                        : trans()->string('knowledge.fields.sensitive_helper')),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            // The body is large and private: the list never loads it. The archived switch is applied here and not in
            // the filter, because a filter callback runs only while the filter is on, and the default is the other way.
            ->modifyQueryUsing(static function (Builder $query, HasTable $livewire, bool $isResolvingRecord): Builder {
                $query->select(['id', 'kind', 'title', 'version_no', 'edited_at', 'sensitive', 'client_visible', 'deleted_at']);

                $showArchived = (bool) data_get($livewire->getTableFilterState('show_archived'), 'isActive', false);

                return $showArchived || $isResolvingRecord ? $query : $query->whereNull('deleted_at');
            })
            ->columns([
                TextColumn::make('title')
                    ->label(__('knowledge.columns.title'))
                    ->weight(FontWeight::SemiBold)
                    ->lineClamp(1)
                    ->tooltip(static fn (string $state): string => $state)
                    ->color(static fn (KnowledgeArticle $record): ?string => $record->trashed() ? 'gray' : null),
                TextColumn::make('archived')
                    ->label('')
                    ->state(static fn (KnowledgeArticle $record): ?string => $record->trashed() ? trans()->string('knowledge.badges.archived') : null)
                    ->badge()
                    ->color('gray'),
                TextColumn::make('version_no')
                    ->label(__('knowledge.columns.version'))
                    ->alignEnd(),
                TextColumn::make('edited_at')
                    ->label(__('knowledge.columns.edited_at'))
                    ->dateTime()
                    ->sortable(),
                IconColumn::make('sensitive')
                    ->label(__('knowledge.columns.sensitive'))
                    ->boolean()
                    ->trueIcon(Heroicon::OutlinedLockClosed)
                    ->trueColor('warning')
                    ->falseIcon(false)
                    ->tooltip(static fn (bool $state): ?string => $state ? trans()->string('knowledge.columns.sensitive_tooltip') : null),
                IconColumn::make('client_visible')
                    ->label(__('knowledge.sharing.column'))
                    ->boolean()
                    ->trueIcon(Heroicon::OutlinedShare)
                    ->trueColor('success')
                    ->falseIcon(false)
                    ->tooltip(static fn (?bool $state): ?string => $state === true ? trans()->string('knowledge.sharing.column_tooltip') : null),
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
                ? trans()->string('knowledge.empty.archived_heading')
                : trans()->string('knowledge.empty.list_heading'))
            ->emptyStateActions([
                CreateAction::make()
                    ->label(__('knowledge.actions.create'))
                    ->icon(Heroicon::OutlinedPlus)
                    ->visible(static fn (HasTable $livewire): bool => ! (bool) data_get($livewire->getTableFilterState('show_archived'), 'isActive', false)),
            ])
            ->emptyStateDescription(static fn (HasTable $livewire): ?string => data_get($livewire->getTableFilterState('show_archived'), 'isActive', false)
                ? null
                : trans()->string('knowledge.empty.list_description'));
    }

    /**
     * The read-only screen of one article: the meta line, then the body rendered by the one renderer.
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
                    'shared' => $record->client_visible,
                    'sharedHiddenReason' => $record->client_visible ? SharingHiddenReason::of($record)?->label() : null,
                    ...self::classificationMeta($record),
                ]),
            Section::make()
                ->columnSpanFull()
                ->schema([
                    View::make('filament.knowledge.prose')
                        ->viewData(static fn (KnowledgeArticle $record): array => [
                            // The article's own images only (D-13): a pending image of the Admin does not show here.
                            'html' => app(KnowledgeMarkdown::class)->render(
                                (string) $record->body_md,
                                app(ArticleImages::class)->forBody((string) $record->body_md, (string) $record->getKey()),
                            ),
                            'emptyText' => __('knowledge.empty.body'),
                            // An empty body invites the Admin to write one; an archived article has no edit screen.
                            'emptyActionUrl' => $record->trashed() ? null : self::getUrl('edit', ['record' => $record]),
                            'emptyActionLabel' => __('knowledge.actions.edit'),
                        ]),
                ]),
        ]);
    }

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
            'index' => ListKnowledgeArticles::route('/'),
            'create' => CreateKnowledgeArticle::route('/create'),
            'view' => ViewKnowledgeArticle::route('/{record}'),
            'edit' => EditKnowledgeArticle::route('/{record}/edit'),
            // The static compare path is registered before the parameter path, and ViewArticleVersion answers 404 for
            // a version that is not all digits, so the order is not the only guard (R-19-06-1).
            'versions' => ListArticleVersions::route('/{record}/versions'),
            'compare' => CompareArticleVersions::route('/{record}/versions/compare'),
            'version' => ViewArticleVersion::route('/{record}/versions/{version}'),
        ];
    }

    /**
     * The sub-navigation of every screen of one article: Zobrazit, Upravit and Verze (VER-02, D-08). An archived
     * article has no edit screen (its URL answers 404), so Upravit is left out for it.
     *
     * @return array<NavigationItem|NavigationGroup>
     */
    public static function getRecordSubNavigation(Page $page): array
    {
        $record = $page->getSubNavigationParameters()['record'] ?? null;
        $archived = $record instanceof KnowledgeArticle && $record->trashed();

        return $page->generateNavigationItems(array_values(array_filter([
            ViewKnowledgeArticle::class,
            $archived ? null : EditKnowledgeArticle::class,
            ListArticleVersions::class,
        ])));
    }
}
