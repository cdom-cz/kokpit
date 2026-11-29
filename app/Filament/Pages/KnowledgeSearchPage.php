<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Queries\KnowledgeSearch;
use App\Domain\Knowledge\Queries\SearchQuery;
use App\Domain\Shared\Auth\AccessRule;
use App\Domain\Shared\Auth\Audience;
use App\Filament\Concerns\EnforcesPageAccessRule;
use App\Filament\Concerns\InKnowledgeGroup;
use App\Filament\Resources\IncidentPageResource;
use App\Filament\Resources\IncidentResource;
use App\Filament\Resources\KnowledgeArticleResource;
use App\Filament\Resources\RetrospectiveResource;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/**
 * The knowledge search "Hledání" (SRCH-01, SRCH-02; D-11, D-12, D-13, D-16): the last item of the Knowledge menu group,
 * a page of its own that is not part of the panel header search.
 *
 * Admin only: a Partner is refused at boot, before anything is read, and on every Livewire update, and the page is
 * declared in the Partner matrix. The search runs on submit only; the applied text lives in the URL as `q` and the page
 * number as `page`, so a reload or a second tab shows the same results. `q` is untyped on purpose, like the filters of
 * the time report: a forged array reaches the parser, which treats it as the empty query, instead of a type error. The
 * text box edits a draft in `$data`; the submit validates it, parses it and only then moves it to `q`.
 *
 * The results are recomputed on every render and never kept in a public property: everything public travels to the
 * browser and can be tampered with.
 *
 * @property-read Schema $form
 */
#[AccessRule(Audience::AdminOnly, reason: 'Knowledge search reads internal articles, incidents, sub-pages and retrospectives, which are closed to Partners.')]
final class KnowledgeSearchPage extends Page
{
    use EnforcesPageAccessRule;
    use InKnowledgeGroup;
    use WithPagination;

    protected static ?string $slug = 'knowledge-search';

    protected static ?int $navigationSort = 40;

    protected string $view = 'filament.pages.knowledge-search';

    /**
     * The applied query text: what the results are for.
     */
    #[Url]
    public mixed $q = '';

    /**
     * The draft of the search form.
     *
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('knowledge.search.navigation');
    }

    public static function getNavigationIcon(): Heroicon
    {
        return Heroicon::OutlinedMagnifyingGlass;
    }

    public function getTitle(): string
    {
        return __('knowledge.search.title');
    }

    /**
     * Where a result opens: the view screen of its own resource (D-12). A sub-page opens its own view screen, not the
     * one of its hub.
     */
    public static function resultUrl(KnowledgeArticle $article): string
    {
        $parameters = ['record' => $article];

        return match ($article->kind) {
            ArticleKind::General => KnowledgeArticleResource::getUrl('view', $parameters),
            ArticleKind::Incident => IncidentResource::getUrl('view', $parameters),
            ArticleKind::IncidentPage => IncidentPageResource::getUrl('view', $parameters),
            ArticleKind::Retrospective => RetrospectiveResource::getUrl('view', $parameters),
        };
    }

    /**
     * The URL text is parsed again here, so a forged value is cleaned before the form shows it.
     */
    public function mount(): void
    {
        $text = SearchQuery::parse($this->q)->text;

        $this->q = $text;
        $this->form->fill(['q' => $text]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                TextInput::make('q')
                    ->label(__('knowledge.search.query_label'))
                    ->placeholder(__('knowledge.search.query_placeholder'))
                    ->type('search')
                    ->prefixIcon(Heroicon::OutlinedMagnifyingGlass)
                    ->maxLength(SearchQuery::MAX_LENGTH)
                    ->validationMessages(['max' => __('knowledge.search.errors.too_long')]),
            ]);
    }

    /**
     * Applies the draft: validates it, moves the parsed text to the URL state and goes back to the first page. Nothing
     * else searches (D-13).
     */
    public function search(): void
    {
        $state = $this->form->getState();

        $this->q = SearchQuery::parse($state['q'] ?? '')->text;
        $this->data['q'] = $this->q;

        $this->resetPage();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $query = SearchQuery::parse($this->q);
        $page = $this->getPage();

        return [
            'query' => $query,
            'notice' => $this->notice($query),
            'results' => $query->isEmpty()
                ? null
                : KnowledgeSearch::forViewer()->search($query, is_numeric($page) ? (int) $page : 1),
        ];
    }

    /**
     * The notice under the search card: `short` when every word is under 3 characters (only word prefixes are
     * searched, the results still list, D-07), `no_words` when only punctuation was typed (no result list), else none.
     */
    private function notice(SearchQuery $query): ?string
    {
        return match (true) {
            $query->isShort() => 'short',
            $query->isUnusable() => 'no_words',
            default => null,
        };
    }
}
