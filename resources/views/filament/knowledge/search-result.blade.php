{{-- One result row of the knowledge search (SRCH-03; D-01, D-09, D-10, D-12). The whole row is one link: the meta line
     (kind, location, client and project), the title, then the snippet with the optional section badge. The row view
     model comes from KnowledgeSearchPage::rows(). Only escaped echoes: the snippet is an HtmlString that SearchSnippet
     built after escaping every segment, and Blade prints it through its toHtml(); nothing else on the row is
     HtmlString. Styled by kokpit-search.css. --}}
@php
    use Filament\Support\Icons\Heroicon;

    /** @var \App\Domain\Knowledge\Queries\SearchHit $hit */
    $hit = $row['hit'];
    $article = $hit->article;
    $titleId = 'knowledge-hit-title-'.$article->getKey();
    $hasClient = $row['clientName'] !== null;
    $hasProject = $row['projectName'] !== null;
@endphp
<li class="kokpit-search-row" wire:key="knowledge-hit-{{ $article->getKey() }}">
    <a class="kokpit-search-link" href="{{ $row['url'] }}" aria-labelledby="{{ $titleId }}">
        <span class="kokpit-search-meta">
            <x-filament::badge :color="$row['kindColor']">{{ $row['kindLabel'] }}</x-filament::badge>

            @if ($row['location'] === 'incident')
                <span class="kokpit-search-location">
                    <x-filament::badge color="gray">{{ $row['incident']['reference'] }}</x-filament::badge>
                    @if ($row['incident']['statusLabel'] !== null)
                        <x-filament::badge :color="$row['incident']['statusColor']">{{ $row['incident']['statusLabel'] }}</x-filament::badge>
                    @endif
                </span>
            @elseif ($row['location'] === 'page')
                <span class="kokpit-search-location">
                    <span>{{ $row['breadcrumb']['reference'] }}</span>
                    <x-filament::icon :icon="Heroicon::OutlinedChevronRight" class="kokpit-search-chevron" style="width: 0.75rem; height: 0.75rem;" />
                    <span>{{ $row['breadcrumb']['pageType'] }}</span>
                </span>
            @elseif ($row['folderPath'] === null)
                <span class="kokpit-search-location">{{ __('knowledge.search.no_folder') }}</span>
            @else
                <span class="kokpit-search-location">
                    @foreach ($row['folderPath'] as $folderName)
                        <span>{{ $folderName }}</span>
                        @if (! $loop->last)
                            <x-filament::icon :icon="Heroicon::OutlinedChevronRight" class="kokpit-search-chevron" style="width: 0.75rem; height: 0.75rem;" />
                        @endif
                    @endforeach
                </span>
            @endif

            @if ($hasClient)
                <span class="kokpit-search-party">
                    <x-filament::icon :icon="Heroicon::OutlinedBuildingOffice2" class="kokpit-search-icon" style="width: 1rem; height: 1rem;" />
                    <span class="sr-only kokpit-search-sr">{{ __('knowledge.search.client_sr') }}</span>
                    <span>{{ $row['clientName'] }}</span>
                </span>
            @endif

            @if ($hasClient && $hasProject)
                <span class="kokpit-search-dot" aria-hidden="true">&middot;</span>
            @endif

            @if ($hasProject)
                <span class="kokpit-search-party">
                    <x-filament::icon :icon="Heroicon::OutlinedBriefcase" class="kokpit-search-icon" style="width: 1rem; height: 1rem;" />
                    <span class="sr-only kokpit-search-sr">{{ __('knowledge.search.project_sr') }}</span>
                    <span>{{ $row['projectName'] }}</span>
                </span>
            @endif
        </span>

        <span class="kokpit-search-title" id="{{ $titleId }}" title="{{ $article->title }}">{{ $article->title }}</span>

        @if ($hit->snippet->isNotEmpty() || $row['sectionLabel'] !== null)
            <span class="kokpit-search-excerpt">
                @if ($row['sectionLabel'] !== null)
                    <x-filament::badge color="gray">{{ __('knowledge.search.section_match', ['section' => $row['sectionLabel']]) }}</x-filament::badge>
                @endif

                <span class="kokpit-search-snippet">@if ($hit->cutStart)&hellip;@endif{{ $hit->snippet }}@if ($hit->cutEnd)&hellip;@endif</span>
            </span>
        @endif
    </a>
</li>
