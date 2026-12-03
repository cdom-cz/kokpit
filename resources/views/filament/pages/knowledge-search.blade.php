{{-- The knowledge search page (SRCH-01 to SRCH-04; D-13, D-14, D-15). The search card holds the query, the five filters
     and, while a query or a filter is set, the reset control. The body is exactly one of the states of UI-SPEC: `initial`
     (help and the recently changed knowledge), `filtered` (filters without a query, by change date), `results` (a query)
     and, for any of them without a row, the empty state. `unusable` (only punctuation was typed) shows the notice and
     no list. A failed search leaves the list area empty. Everything printed is escaped. --}}
@php
    use App\Filament\Resources\KnowledgeArticleResource;
    use Filament\Support\Icons\Heroicon;
@endphp

<x-filament-panels::page>
    <x-filament::section>
        <form role="search" wire:submit="search" style="display: flex; flex-direction: column; gap: 1rem;">
            <div style="display: flex; flex-wrap: wrap; align-items: flex-end; gap: 1rem;">
                <div style="flex: 1 1 20rem; min-width: 0;">
                    {{ $this->form }}
                </div>

                <x-filament::button type="submit" :loading-indicator="false" wire:target="search" wire:loading.attr="disabled">
                    <x-filament::loading-indicator wire:loading wire:target="search" class="kokpit-search-spinner" style="width: 1.25rem; height: 1.25rem;" />
                    {{ __('knowledge.search.submit') }}
                </x-filament::button>
            </div>

            {{ $this->filtersForm }}

            @if ($hasCriteria)
                <div>
                    <x-filament::link tag="button" type="button" color="gray" wire:click="resetSearch">
                        {{ __('knowledge.search.reset') }}
                    </x-filament::link>
                </div>
            @endif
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

    @if ($state === 'initial')
        <x-filament::callout
            color="info"
            icon="heroicon-o-information-circle"
            :heading="__('knowledge.search.help.heading')"
        >
            <x-slot name="footer">
                <ul class="kokpit-search-help" style="margin: 0; padding-left: 1.25rem; list-style: disc;">
                    @foreach (__('knowledge.search.help.lines') as $line)
                        <li>{{ $line }}</li>
                    @endforeach
                </ul>
            </x-slot>
        </x-filament::callout>
    @endif

    @if ($state !== 'unusable')
        <x-filament::section
            wire:loading.class="opacity-60"
            wire:loading.attr="aria-busy"
            wire:target="search, resetSearch, gotoPage, previousPage, nextPage"
        >
            @if ($failed)
                {{-- The failure is announced by the danger notification; the list area stays empty. --}}
            @elseif ($results !== null && $results->total() > 0)
                @if ($state === 'initial')
                    <h2 class="kokpit-search-heading" style="margin: 0 0 1rem; font-size: 1rem; font-weight: 600; line-height: 1.2;">
                        {{ __('knowledge.search.recent_heading') }}
                    </h2>
                @elseif ($state === 'filtered')
                    <h2 class="kokpit-search-heading" style="margin: 0 0 1rem; font-size: 1rem; font-weight: 600; line-height: 1.2;">
                        {{ __('knowledge.search.filtered_heading') }}
                    </h2>
                @else
                    <p
                        class="kokpit-search-count"
                        aria-live="polite"
                        style="margin: 0 0 1rem; font-size: 0.75rem; font-variant-numeric: tabular-nums;"
                    >
                        {{ trans_choice('knowledge.search.count', $results->total(), ['count' => $results->total()]) }}
                    </p>
                @endif

                <ul class="kokpit-search-list" style="list-style: none; margin: 0; padding: 0;">
                    @foreach ($rows as $row)
                        @include('filament.knowledge.search-result', ['row' => $row])
                    @endforeach
                </ul>

                @if ($results->hasPages())
                    <div style="margin-top: 1rem;">
                        <x-filament::pagination :paginator="$results" />
                    </div>
                @endif
            @elseif ($libraryEmpty)
                <x-filament::empty-state
                    :heading="__('knowledge.search.library_empty.heading')"
                    :description="__('knowledge.search.library_empty.body')"
                    :icon="Heroicon::OutlinedMagnifyingGlass"
                >
                    <x-slot name="footer">
                        <x-filament::link :href="KnowledgeArticleResource::getUrl('create')">
                            {{ __('knowledge.search.library_empty.action') }}
                        </x-filament::link>
                    </x-slot>
                </x-filament::empty-state>
            @else
                <x-filament::empty-state
                    :heading="__('knowledge.search.empty.heading')"
                    :description="__('knowledge.search.empty.body')"
                    :icon="Heroicon::OutlinedMagnifyingGlass"
                >
                    <x-slot name="footer">
                        <x-filament::button color="gray" wire:click="resetSearch">
                            {{ __('knowledge.search.empty.action') }}
                        </x-filament::button>
                    </x-slot>
                </x-filament::empty-state>
            @endif
        </x-filament::section>
    @endif
</x-filament-panels::page>
