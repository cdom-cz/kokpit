{{-- One result row of the knowledge search (SRCH-03; D-09, D-10, D-12). The whole row is one link. Only escaped echoes:
     the snippet is an HtmlString that SearchSnippet built after escaping every segment, and Blade prints it through
     its toHtml(); nothing else on the row is HtmlString. Styled by kokpit-search.css. --}}
@php
    /** @var \App\Domain\Knowledge\Queries\SearchHit $hit */
    $hit = $row['hit'];
    $article = $hit->article;
    $titleId = 'knowledge-hit-title-'.$article->getKey();
@endphp
<li class="kokpit-search-row" wire:key="knowledge-hit-{{ $article->getKey() }}">
    <a class="kokpit-search-link" href="{{ $row['url'] }}" aria-labelledby="{{ $titleId }}">
        <span class="kokpit-search-meta">
            <x-filament::badge :color="$row['kindColor']">{{ $row['kindLabel'] }}</x-filament::badge>
        </span>

        <span class="kokpit-search-title" id="{{ $titleId }}" title="{{ $article->title }}">{{ $article->title }}</span>

        @if ($hit->snippet->isNotEmpty())
            <span class="kokpit-search-excerpt">
                <span class="kokpit-search-snippet">@if ($hit->cutStart)&hellip;@endif{{ $hit->snippet }}@if ($hit->cutEnd)&hellip;@endif</span>
            </span>
        @endif
    </a>
</li>
