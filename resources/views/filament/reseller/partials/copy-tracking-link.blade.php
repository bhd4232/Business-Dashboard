{{-- Copies the courier's tracking link (owner request 2026-11-08). $url is the link, $compact shows the icon only. --}}
@php($compact = $compact ?? false)
<button
    type="button"
    x-data="{ done: false }"
    x-on:click.stop.prevent="navigator.clipboard?.writeText(@js($url)); done = true; setTimeout(() => done = false, 1500)"
    title="{{ __('Copy tracking link') }}"
    aria-label="{{ __('Copy tracking link') }}"
    class="inline-flex items-center gap-1 rounded-md px-1.5 py-1 text-xs font-medium text-primary-600 hover:bg-primary-50 dark:text-primary-400 dark:hover:bg-white/10"
>
    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3A4 4 0 0 0 11 18.7l1-1"/></svg>
    <span x-text="done ? @js(__('Copied')) : @js($compact ? '' : __('Copy tracking link'))"></span>
</button>
