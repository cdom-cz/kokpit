<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Guard\Severity;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Queries\ArticleImages;
use App\Domain\Knowledge\Support\KnowledgeMarkdown;
use App\Domain\Shared\Auth\AccessRule;
use App\Domain\Shared\Auth\Audience;
use App\Filament\Concerns\EnforcesResourceAccessRule;
use App\Filament\RelationManagers\KnowledgeArticleHistoryRelationManager;
use App\Filament\RelationManagers\KnowledgeArticleImagesRelationManager;
use App\Filament\Resources\IncidentPageResource\Pages\CompareIncidentPageVersions;
use App\Filament\Resources\IncidentPageResource\Pages\EditIncidentPage;
use App\Filament\Resources\IncidentPageResource\Pages\ListIncidentPageVersions;
use App\Filament\Resources\IncidentPageResource\Pages\ViewIncidentPage;
use App\Filament\Resources\IncidentPageResource\Pages\ViewIncidentPageVersion;
use App\Filament\Resources\KnowledgeArticleResource\Concerns\ArticleScreens;
use App\Filament\Resources\KnowledgeArticleResource\Concerns\ImageUploadForm;
use App\Providers\LocalisationServiceProvider;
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
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\HtmlString;
use Livewire\Component as LivewireComponent;

/**
 * The screens of the sub-pages of an incident (INC-03, INC-06; D-08 to D-11, D-19; PD-4): a view, an edit and the three
 * version screens, all of them the reused article pages, each with a breadcrumb back to the hub of its incident.
 *
 * A sub-page is one row of the knowledge table (kind `incident_page`) that belongs to an incident hub. This resource has
 * no index page and no create page on purpose: a sub-page is added from its hub (the `addPage` action of the hub), listed
 * only there, and appears in no list and no navigation entry (D-11). With no index page the resource registers no
 * navigation item, and the route walk and the panel inventory open its view page on the canary row instead.
 *
 * A sub-page carries no client, project, folder or tags (the database refuses them), so the form has no classification
 * section. An archived sub-page keeps its own archive and restore and is not cascaded from its hub (PD-4). A Partner
 * never sees one (D-19, INC-06).
 */
#[AccessRule(Audience::AdminOnly, reason: 'Sub-pages of an incident are internal to the Admin.')]
final class IncidentPageResource extends Resource
{
    use ArticleScreens;
    use EnforcesResourceAccessRule;

    protected static ?string $model = KnowledgeArticle::class;

    protected static ?string $recordTitleAttribute = 'title';

    public static function getModelLabel(): string
    {
        return __('knowledge.incident_pages.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('knowledge.incident_pages.plural_model_label');
    }

    /**
     * A sub-page is added from its hub only (D-08).
     */
    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * Archived sub-pages stay reachable. Only the kind IncidentPage belongs to this resource, so a general article or an
     * incident id under a sub-page URL answers 404 (T-21-47).
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class])
            ->where('kind', ArticleKind::IncidentPage->value);
    }

    /**
     * An archived sub-page opens by its URL.
     */
    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class])
            ->where('kind', ArticleKind::IncidentPage->value);
    }

    /**
     * The form of the edit screen: the title, the body with its tabs and the sensitive toggle, and no classification.
     */
    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                // The secret-guard feedback of a refused save, danger first. Each callout shows only the rule and the
                // line of its findings, never the matched text.
                self::guardCallout(Severity::Blocking, 'danger', Heroicon::OutlinedShieldExclamation, 'blocking'),
                self::guardCallout(Severity::Ambiguous, 'warning', Heroicon::OutlinedExclamationTriangle, 'ambiguous'),
                TextInput::make('title')
                    ->label(__('knowledge.fields.title'))
                    ->required()
                    ->maxLength(KnowledgeArticle::MAX_TITLE_LENGTH)
                    ->validationMessages(['required' => __('knowledge.errors.title_required')]),
                self::editorTabs([self::editorField('body', __('knowledge.fields.body'))]),
                // Shown while the tab roundtrip runs: an inactive tab renders nothing, so the indicator sits outside it.
                Html::make(static fn (): HtmlString => self::previewLoadingIndicator()),
                // An image is not covered by the secret scan: after the first stored upload the Admin is told so, right
                // above the sensitive toggle that is the answer to it.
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
     * The read-only screen of one sub-page: the meta line with the page type, then the body rendered by the one renderer.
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
                    'pageTypeLabel' => $record->page_type?->getLabel(),
                ]),
            Section::make()
                ->columnSpanFull()
                ->schema([
                    View::make('filament.knowledge.prose')
                        ->viewData(static fn (KnowledgeArticle $record): array => [
                            // The page's own images only: a pending image of the Admin does not show here.
                            'html' => app(KnowledgeMarkdown::class)->render(
                                (string) $record->body_md,
                                app(ArticleImages::class)->forBody((string) $record->body_md, (string) $record->getKey()),
                            ),
                            'emptyText' => __('knowledge.empty.body'),
                            // An empty body invites the Admin to write one; an archived page has no edit screen.
                            'emptyActionUrl' => $record->trashed() ? null : self::getUrl('edit', ['record' => $record]),
                            'emptyActionLabel' => __('knowledge.actions.edit'),
                        ]),
                ]),
        ]);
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

    /**
     * No `index` and no `create` page: a sub-page is listed on its hub only, so the resource has no menu entry and no
     * list (D-11). The static compare path is registered before the parameter path, and the version page answers 404 for
     * a version that is not all digits, so the order is not the only guard (R-19-06-1).
     */
    public static function getPages(): array
    {
        return [
            'view' => ViewIncidentPage::route('/{record}'),
            'edit' => EditIncidentPage::route('/{record}/edit'),
            'versions' => ListIncidentPageVersions::route('/{record}/versions'),
            'compare' => CompareIncidentPageVersions::route('/{record}/versions/compare'),
            'version' => ViewIncidentPageVersion::route('/{record}/versions/{version}'),
        ];
    }

    /**
     * The sub-navigation of every screen of one sub-page: Zobrazit, Upravit and Verze. An archived page has no edit
     * screen (its URL answers 404), so Upravit is left out for it.
     *
     * @return array<NavigationItem|NavigationGroup>
     */
    public static function getRecordSubNavigation(Page $page): array
    {
        $record = $page->getSubNavigationParameters()['record'] ?? null;
        $archived = $record instanceof KnowledgeArticle && $record->trashed();

        return $page->generateNavigationItems(array_values(array_filter([
            ViewIncidentPage::class,
            $archived ? null : EditIncidentPage::class,
            ListIncidentPageVersions::class,
        ])));
    }
}
