{{-- The time overview of a retrospective (RETRO-03, D-18): worked, billed, unbilled and non-billable time, the estimate and
     the difference to it, the instant of the computation with its age, and the note about a running timer. Durations
     only: no rate, price or amount is ever passed to this view. Only escaped echoes; inline styles for layout and a scoped style block for colors (with a .dark override), because the
     panel theme does not compile utility classes of views outside the Filament sources. --}}
@php
    $exists = $exists ?? false;
    $figures = $exists
        ? [
            ['label' => __('knowledge.overview.worked'), 'value' => $worked],
            ['label' => __('knowledge.overview.billed'), 'value' => $billed],
            ['label' => __('knowledge.overview.unbilled'), 'value' => $unbilled],
            ['label' => __('knowledge.overview.non_billable'), 'value' => $nonBillable],
            ['label' => __('knowledge.overview.estimate'), 'value' => $estimate ?? __('knowledge.overview.no_estimate')],
        ]
        : [];
@endphp
<style>
    [data-kokpit-retrospective-overview] .kokpit-ro-muted { color: var(--gray-500); }
    [data-kokpit-retrospective-overview] .kokpit-ro-value { color: var(--gray-950); }
    [data-kokpit-retrospective-overview] .kokpit-ro-text { color: var(--gray-700); }
    .dark [data-kokpit-retrospective-overview] .kokpit-ro-muted { color: var(--gray-400); }
    .dark [data-kokpit-retrospective-overview] .kokpit-ro-value { color: #fff; }
    .dark [data-kokpit-retrospective-overview] .kokpit-ro-text { color: var(--gray-300); }
</style>
<div data-kokpit-retrospective-overview>
    @if ($exists)
        <dl style="display:flex;flex-wrap:wrap;gap:1.5rem;margin:0;">
            @foreach ($figures as $figure)
                <div style="min-width:8rem;">
                    <dt class="kokpit-ro-muted" style="font-size:0.875rem;line-height:1.25rem;">{{ $figure['label'] }}</dt>
                    <dd class="kokpit-ro-value" style="margin:0;font-size:1.25rem;line-height:1.75rem;font-weight:600;">{{ $figure['value'] }}</dd>
                </div>
            @endforeach
        </dl>

        @if ($difference !== null)
            <p class="kokpit-ro-text" style="margin:0.75rem 0 0;font-size:0.875rem;line-height:1.25rem;">
                <span class="kokpit-ro-muted">{{ __('knowledge.overview.difference') }}:</span>
                <span style="font-weight:600;">{{ $difference }}</span>
            </p>
        @endif

        <p class="kokpit-ro-muted" style="margin:0.75rem 0 0;font-size:0.875rem;line-height:1.25rem;">{{ $computed }}</p>
        <p class="kokpit-ro-muted" style="margin:0.25rem 0 0;font-size:0.875rem;line-height:1.25rem;">{{ __('knowledge.overview.running_note') }}</p>
    @endif
</div>
