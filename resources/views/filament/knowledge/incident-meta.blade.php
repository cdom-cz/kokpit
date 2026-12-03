{{-- The metadata block on top of an incident hub: the number with the severity and status badges, the occurrence time in
     the zone it was entered in, the affected system, then version, last edit and the flags, and below it the row of the
     classification (client, project, knowledge tags; an incident has no folder). Only escaped echoes; inline styles
     only, because the panel theme does not compile utility classes of views outside the Filament sources. --}}
@php
    $reference = $reference ?? null;
    $severityLabel = $severityLabel ?? null;
    $severityColor = $severityColor ?? 'gray';
    $statusLabel = $statusLabel ?? null;
    $statusColor = $statusColor ?? 'gray';
    $occurred = $occurred ?? null;
    $affectedSystem = $affectedSystem ?? null;
    $clientName = $clientName ?? null;
    $clientUrl = $clientUrl ?? null;
    $projectLabel = $projectLabel ?? null;
    $projectUrl = $projectUrl ?? null;
    $tags = $tags ?? [];
    $hasClassification = $clientName !== null || $projectLabel !== null || $tags !== [];
@endphp
<div data-kokpit-incident-meta style="display:flex;flex-wrap:wrap;align-items:center;gap:0.5rem;font-size:0.875rem;line-height:1.25rem;">
    @if ($reference !== null)
        <span style="font-weight:700;color:var(--gray-950);">{{ $reference }}</span>
    @endif

    @if ($severityLabel !== null)
        <x-filament::badge :color="$severityColor">{{ $severityLabel }}</x-filament::badge>
    @endif

    @if ($statusLabel !== null)
        <x-filament::badge :color="$statusColor">{{ $statusLabel }}</x-filament::badge>
    @endif

    @if ($occurred !== null)
        <span style="color:var(--gray-500);font-weight:600;">{{ $occurred }}</span>
    @endif

    @if ($affectedSystem !== null)
        <span aria-hidden="true" style="color:var(--gray-500);">&middot;</span>
        <span style="color:var(--gray-500);font-weight:600;">{{ $affectedSystem }}</span>
    @endif
</div>

<div style="display:flex;flex-wrap:wrap;align-items:center;gap:0.5rem;margin-top:0.5rem;font-size:0.875rem;line-height:1.25rem;font-weight:600;color:var(--gray-500);">
    <span>{{ __('knowledge.meta.version', ['version' => $version]) }}</span>
    <span aria-hidden="true">&middot;</span>
    <span>{{ __('knowledge.meta.edited_at', ['date' => $editedAt]) }}</span>

    @if ($sensitive)
        <x-filament::badge color="warning" icon="heroicon-o-lock-closed">{{ __('knowledge.badges.sensitive') }}</x-filament::badge>
    @endif

    @if ($archived)
        <x-filament::badge color="gray">{{ __('knowledge.badges.archived') }}</x-filament::badge>
    @endif
</div>

@if ($hasClassification)
    <div data-kokpit-classification style="display:flex;flex-wrap:wrap;align-items:center;gap:0.5rem;margin-top:0.5rem;font-size:0.875rem;line-height:1.25rem;color:var(--gray-500);">
        @if ($clientName !== null)
            <x-filament::link :href="$clientUrl" size="sm" color="gray">{{ $clientName }}</x-filament::link>
        @endif

        @if ($projectLabel !== null)
            <x-filament::link :href="$projectUrl" size="sm" color="gray">{{ $projectLabel }}</x-filament::link>
        @endif

        @foreach ($tags as $tag)
            <x-filament::badge color="gray">{{ $tag }}</x-filament::badge>
        @endforeach
    </div>
@endif
