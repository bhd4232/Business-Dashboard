{{-- Orders list: the courier's name and the parcel ID the courier gives the merchant (the one the invoice prints). Clicking the ID copies it; the small link button copies the courier's tracking link. Spans only: it sits inside a table cell's text. --}}
<span class="zz-ol-courier">
    @if (filled($logo ?? null))
        <img src="{{ $logo }}" alt="{{ $name }}" title="{{ $name }}" class="zz-ol-courier-logo" loading="lazy">
    @elseif (filled($name))
        <span class="zz-ol-courier-name">{{ $name }}</span>
    @endif
    @if (filled($parcel))
        <span
            class="fi-copyable zz-ol-copy zz-ol-parcel"
            role="button"
            tabindex="0"
            title="{{ __('Click to copy the parcel ID') }}"
            x-data
            x-on:click.stop.prevent="navigator.clipboard?.writeText(@js($parcel)); try { $tooltip(@js(__('Copied')), { theme: $store.theme, timeout: 1500 }) } catch (e) {}"
        ><span class="zz-ol-parcel-id">{{ $parcel }}</span><svg class="zz-ol-copy-i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 0 1 2-2h9"/></svg></span>
    @endif
    @if (filled($url))
        <span
            class="zz-ol-copy zz-ol-linkcopy"
            role="button"
            tabindex="0"
            title="{{ __('Copy tracking link') }}"
            aria-label="{{ __('Copy tracking link') }}"
            x-data
            x-on:click.stop.prevent="navigator.clipboard?.writeText(@js($url)); try { $tooltip(@js(__('Tracking link copied')), { theme: $store.theme, timeout: 1500 }) } catch (e) {}"
        ><svg class="zz-ol-copy-i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3A4 4 0 0 0 11 18.7l1-1"/></svg></span>
    @endif
</span>
