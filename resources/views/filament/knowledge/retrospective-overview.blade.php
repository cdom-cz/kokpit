{{-- The time overview of a retrospective (RETRO-03, D-18): worked, billed, unbilled and non-billable time, the estimate and
     the difference to it, the instant of the computation with its age, and the note about a running timer. Durations
     only: no rate, price or amount is ever passed to this view. Only escaped echoes; inline styles only, because the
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
<div data-kokpit-retrospective-overview>
    @if ($exists)
        <dl style="display:flex;flex-wrap:wrap;gap:1.5rem;margin:0;">
            @foreach ($figures as $figure)
                <div style="min-width:8rem;">
                    <dt style="font-size:0.875rem;line-height:1.25rem;color:var(--gray-500);">{{ $figure['label'] }}</dt>
                    <dd style="margin:0;font-size:1.25rem;line-height:1.75rem;font-weight:600;color:var(--gray-950);">{{ $figure['value'] }}</dd>
                </div>
            @endforeach
        </dl>

        @if ($difference !== null)
            <p style="margin:0.75rem 0 0;font-size:0.875rem;line-height:1.25rem;color:var(--gray-700);">
                <span style="color:var(--gray-500);">{{ __('knowledge.overview.difference') }}:</span>
                <span style="font-weight:600;">{{ $difference }}</span>
            </p>
        @endif

        <p style="margin:0.75rem 0 0;font-size:0.875rem;line-height:1.25rem;color:var(--gray-500);">{{ $computed }}</p>
        <p style="margin:0.25rem 0 0;font-size:0.875rem;line-height:1.25rem;color:var(--gray-500);">{{ __('knowledge.overview.running_note') }}</p>
    @endif
</div>
