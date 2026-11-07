{{-- A value that copies itself when clicked, with the copy icon on its right (owner request 2026-11-07). $text is copied, $tip is the tooltip; $icon is 'copy' (default) or 'link'. $label overrides what is shown. --}}
@php($icon = $icon ?? 'copy')
<span
    class="fi-copyable zz-ol-copy zz-ol-parcel"
    role="button"
    tabindex="0"
    title="{{ $tip }}"
    x-data
    x-on:click.stop.prevent="navigator.clipboard?.writeText(@js($text)); try { $tooltip(@js(__('Copied')), { theme: $store.theme, timeout: 1500 }) } catch (e) {}"
><span class="zz-ol-parcel-id">{{ $label ?? $text }}</span>@if ($icon === 'link')<svg class="zz-ol-copy-i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3A4 4 0 0 0 11 18.7l1-1"/></svg>@else<svg class="zz-ol-copy-i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 0 1 2-2h9"/></svg>@endif</span>
