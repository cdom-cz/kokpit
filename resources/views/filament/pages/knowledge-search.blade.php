@php
    use App\Domain\Knowledge\Enums\ArticleKind;
    use App\Domain\Knowledge\Queries\SearchHit;
    use App\Filament\Pages\KnowledgeSearchPage;
    use Filament\Support\Icons\Heroicon;
@endphp

<x-filament-panels::page>
    <x-filament::section>
        <form role="search" wire:submit="search" style="display: flex; flex-wrap: wrap; align-items: flex-end; gap: 1rem;">
            <div style="flex: 1 1 20rem; min-width: 0;">
                {{ $this->form }}
            </div>

            <x-filament::button type="submit" wire:target="search">
                {{ __('knowledge.search.submit') }}
            </x-filament::button>
        </form>
    </x-filament::section>

    @if ($notice === 'short')
        <x-filament::callout
            color="info"
            icon="heroicon-o-information-circle"
            :description="__('knowledge.search.notices.short')"
        />
    @elseif ($notice === 'no_words')
        <x-filament::callout
            color="info"
            icon="heroicon-o-information-circle"
            :description="__('knowledge.search.notices.no_words')"
        />
    @endif

    @if ($results !== null)
        <x-filament::section wire:loading.class="opacity-60" wire:target="search, gotoPage, previousPage, nextPage">
            @if ($results->total() > 0)
                <p
                    aria-live="polite"
                    style="margin: 0 0 1rem; font-size: 0.75rem; font-variant-numeric: tabular-nums;"
                >
                    {{ trans_choice('knowledge.search.count', $results->total(), ['count' => $results->total()]) }}
                </p>

                <ul class="kokpit-search-list" style="list-style: none; margin: 0; padding: 0;">
                    @foreach ($results->items() as $hit)
                        @php
                            /** @var SearchHit $hit */
                            $article = $hit->article;
                        @endphp

                        @include('filament.knowledge.search-result', ['row' => [
                            'hit' => $hit,
                            'url' => KnowledgeSearchPage::resultUrl($article),
                            'kindLabel' => $article->kind->getLabel(),
                            'kindColor' => match ($article->kind) {
                                ArticleKind::General => 'gray',
                                ArticleKind::Retrospective => 'info',
                                default => 'warning',
                            },
                        ]])
                    @endforeach
                </ul>

                @if ($results->hasPages())
                    <div style="margin-top: 1rem;">
                        <x-filament::pagination :paginator="$results" />
                    </div>
                @endif
            @else
                <x-filament::empty-state
                    :heading="__('knowledge.search.empty.heading')"
                    :description="__('knowledge.search.empty.body')"
                    :icon="Heroicon::OutlinedMagnifyingGlass"
                />
            @endif
        </x-filament::section>
    @endif
</x-filament-panels::page>
