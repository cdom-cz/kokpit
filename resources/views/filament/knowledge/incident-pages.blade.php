{{-- The sub-pages of an incident hub (D-10): one block for each page type that has pages, in the fixed order of the
     types, each page a link to its own screen. The groups arrive ordered and grouped from the hub page, and an archived
     page keeps its place with the archived badge (PD-4). Only escaped echoes; inline styles only, because the panel
     theme does not compile utility classes of views outside the Filament sources. --}}
@php
    $groups = $groups ?? [];
@endphp
<div data-kokpit-incident-pages>
    @if ($groups === [])
        <p style="margin:0;color:var(--gray-500);">{{ __('knowledge.incident_pages.empty') }}</p>
    @else
        <div style="display:flex;flex-direction:column;gap:1rem;">
            @foreach ($groups as $group)
                <div data-kokpit-incident-page-group="{{ $group['type'] }}">
                    <div style="font-size:0.875rem;line-height:1.25rem;font-weight:600;color:var(--gray-500);">{{ $group['label'] }}</div>

                    <ul style="margin:0.25rem 0 0;padding:0;list-style:none;display:flex;flex-direction:column;gap:0.25rem;">
                        @foreach ($group['pages'] as $page)
                            <li style="display:flex;flex-wrap:wrap;align-items:center;gap:0.5rem;">
                                <x-filament::link :href="$page['url']">{{ $page['title'] }}</x-filament::link>

                                @if ($page['archived'])
                                    <x-filament::badge color="gray">{{ __('knowledge.badges.archived') }}</x-filament::badge>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    @endif
</div>
