{{-- The meta line under the heading of a shared article for a Partner: the change date and, only with a project, its
     name as plain text. Inline styles only. --}}
<style>
    .kokpit-partner-meta { color: var(--gray-600); }
    .dark .kokpit-partner-meta { color: var(--gray-400); }
</style>
<div class="kokpit-partner-meta" style="display:flex;flex-wrap:wrap;align-items:center;gap:0.5rem;font-size:0.875rem;line-height:1.5;font-weight:400;">
    <span>{{ __('knowledge.partner.meta.changed', ['date' => $changed]) }}</span>

    @if ($project !== null)
        <span aria-hidden="true">&middot;</span>
        <span>{{ __('knowledge.partner.meta.project', ['project' => $project]) }}</span>
    @endif
</div>
