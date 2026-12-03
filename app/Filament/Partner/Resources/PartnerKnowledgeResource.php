<?php

declare(strict_types=1);

namespace App\Filament\Partner\Resources;

use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Queries\ArticleImages;
use App\Domain\Knowledge\Support\KnowledgeMarkdown;
use App\Domain\Shared\Auth\AccessRule;
use App\Domain\Shared\Auth\AccessRules;
use App\Domain\Shared\Auth\Audience;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Database\AccentInsensitiveSearch;
use App\Domain\Shared\Database\CzechCollation;
use App\Filament\Concerns\EnforcesResourceAccessRule;
use App\Filament\Partner\Resources\PartnerKnowledgeResource\Pages\ListPartnerKnowledge;
use App\Filament\Partner\Resources\PartnerKnowledgeResource\Pages\ViewPartnerKnowledge;
use App\Providers\LocalisationServiceProvider;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ListRecords;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Enums\PaginationMode;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The read-only "Znalosti" list and detail of a Partner (Phase 23, SHARE-02, SHARE-03, D-07, D-08).
 *
 * The query is the scoped `KnowledgeArticle` model: only the shared general articles of the own client, linked to a
 * project only while the project is visible, exist for a Partner. `getEloquentQuery()` is deliberately not
 * overridden, so the scope is the whole rule (D-10); no screen filter or Blade condition decides visibility. The list
 * is flat (title, project, change date) with one title filter, the detail shows the rendered body through the one
 * renderer and the one image context of the Admin view. There is no create or edit page, no action, no bulk action,
 * no badge, no count and no global search.
 */
#[AccessRule(Audience::PartnerAllowed, reason: 'A Partner reads the own client\'s shared general articles read-only; no folder, tag, version or edit is shown.')]
final class PartnerKnowledgeResource extends Resource
{
    use EnforcesResourceAccessRule;

    protected static ?string $model = KnowledgeArticle::class;

    protected static ?string $slug = 'my-knowledge';

    protected static ?string $recordTitleAttribute = 'title';

    protected static bool $isGloballySearchable = false;

    protected static ?int $navigationSort = 40;

    /**
     * The declaration AND the policy AND a Partner with a client. This method replaces the trait's one with a
     * stricter check, so it repeats the trait's two conditions: the Admin must not get a second navigation entry (the
     * Admin knowledge resources serve the Admin).
     */
    public static function canAccess(): bool
    {
        return AccessRules::allows(self::class)
            && parent::canAccess()
            && app(PartnerContext::class)->partnerClientId() !== null;
    }

    public static function getNavigationLabel(): string
    {
        return __('knowledge.partner.navigation');
    }

    public static function getNavigationIcon(): Heroicon
    {
        return Heroicon::OutlinedBookOpen;
    }

    public static function getModelLabel(): string
    {
        return __('knowledge.partner.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('knowledge.partner.plural_model_label');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            // The body is large: the list never loads it. A record that is resolved for a URL or an action keeps the
            // whole row. Titles are not unique, so the id closes the order.
            ->modifyQueryUsing(static function (Builder $query, bool $isResolvingRecord): Builder {
                if ($isResolvingRecord) {
                    return $query;
                }

                $query
                    ->select(['knowledge_articles.id', 'knowledge_articles.title', 'knowledge_articles.edited_at', 'knowledge_articles.project_id'])
                    ->with('project:id,name')
                    ->orderByDesc('knowledge_articles.edited_at');

                // @phpstan-ignore argument.templateType (the Filament closure types the builder without its model)
                CzechCollation::orderBy($query, 'knowledge_articles.title');

                return $query->orderBy('knowledge_articles.id');
            })
            ->columns([
                TextColumn::make('title')
                    ->label(__('knowledge.partner.columns.title'))
                    ->weight(FontWeight::SemiBold)
                    ->wrap()
                    ->lineClamp(2)
                    ->tooltip(static fn (string $state): string => $state),
                TextColumn::make('project.name')
                    ->label(__('knowledge.partner.columns.project'))
                    ->placeholder(__('knowledge.partner.empty_value')),
                TextColumn::make('edited_at')
                    ->label(__('knowledge.partner.columns.edited_at'))
                    ->date(),
            ])
            ->filters([
                Filter::make('title')
                    ->schema([
                        TextInput::make('title')
                            ->label(__('knowledge.partner.filter.title'))
                            ->placeholder(__('knowledge.partner.filter.placeholder'))
                            ->maxLength(200),
                    ])
                    ->query(static function (Builder $query, array $data): Builder {
                        $term = $data['title'] ?? null;

                        // The helper escapes % and _, so a typed one is a plain character.
                        if (is_string($term) && filled($term)) {
                            AccentInsensitiveSearch::where($query, 'knowledge_articles.title', trim($term));
                        }

                        return $query;
                    }),
            ], layout: FiltersLayout::AboveContent)
            // Simple pagination (previous and next) shows no "Zobrazuji 1 až 25 z 30" overview: a Partner is told no count
            // of the shared articles (T-23-20), and the query needs no COUNT.
            ->paginated([10, 25, 50])
            ->paginationMode(PaginationMode::Simple)
            ->defaultPaginationPageOption(25)
            ->recordUrl(static fn (KnowledgeArticle $record): string => self::getUrl('view', ['record' => $record]))
            ->emptyStateHeading(static fn (HasTable $livewire): string => self::filtersByTitle($livewire)
                ? trans()->string('knowledge.partner.empty_filtered.heading')
                : trans()->string('knowledge.partner.empty.heading'))
            ->emptyStateDescription(static fn (HasTable $livewire): string => self::filtersByTitle($livewire)
                ? trans()->string('knowledge.partner.empty_filtered.body')
                : trans()->string('knowledge.partner.empty.body'))
            ->emptyStateActions([
                Action::make('clearTitleFilter')
                    ->label(__('knowledge.partner.empty_filtered.action'))
                    ->color('gray')
                    ->visible(static fn (HasTable $livewire): bool => self::filtersByTitle($livewire))
                    ->action(static function (ListRecords $livewire): void {
                        $livewire->resetTableFiltersForm();
                    }),
            ]);
    }

    /**
     * The read-only screen of one shared article: the meta line (change date, project only when there is one), then
     * the body rendered by the one renderer. Only View and Section components, so the page fills no form state.
     */
    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.knowledge.partner-meta')
                ->columnSpanFull()
                ->viewData(static fn (KnowledgeArticle $record): array => [
                    'changed' => $record->edited_at->setTimezone('Europe/Prague')->format(LocalisationServiceProvider::DATE_FORMAT),
                    // The scoped relation: a hidden project is not loaded, and the scope already refuses such an article.
                    'project' => $record->project?->name,
                ]),
            Section::make()
                ->columnSpanFull()
                ->schema([
                    View::make('filament.knowledge.prose')
                        ->viewData(static fn (KnowledgeArticle $record): array => [
                            // The article's own images only (D-11): an image of another article renders as its alt text.
                            'html' => app(KnowledgeMarkdown::class)->render(
                                (string) $record->body_md,
                                app(ArticleImages::class)->forBody((string) $record->body_md, (string) $record->getKey()),
                            ),
                            'emptyText' => __('knowledge.empty.body'),
                            'emptyActionUrl' => null,
                        ]),
                ]),
        ]);
    }

    /**
     * Whether the title filter holds a typed term (the empty state tells a filter without a match from no share).
     */
    private static function filtersByTitle(HasTable $livewire): bool
    {
        $term = data_get($livewire->getTableFilterState('title'), 'title');

        return is_string($term) && filled($term);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPartnerKnowledge::route('/'),
            'view' => ViewPartnerKnowledge::route('/{record}'),
        ];
    }
}
