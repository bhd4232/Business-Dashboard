{{-- Order form, under the customer: the customer's address, copied with one click; a long address wraps. --}}
@if (filled($address))
    <div class="zz-addr-row">
        <span class="zz-addr-label">{{ __('Address') }}</span>
        <span
            class="fi-copyable zz-ol-copy zz-addr-text"
            role="button"
            tabindex="0"
            title="{{ __('Click to copy') }}"
            x-data
            x-on:click.stop.prevent="navigator.clipboard?.writeText(@js($address)); try { $tooltip(@js(__('Copied')), { theme: $store.theme, timeout: 1500 }) } catch (e) {}"
        >{{ $address }}</span>
    </div>
@endif
