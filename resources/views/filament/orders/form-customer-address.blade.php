{{-- Order form, under the customer picker: the chosen customer and their address, copied with one click. --}}
@php
    $customer = $customer ?? null;
    $address = $address ?? $customer?->address;
    $initials = $customer
        ? mb_strtoupper(mb_substr(trim($customer->name), 0, 1).mb_substr(trim((string) strrchr(trim($customer->name), ' ')), 1, 1))
        : null;
@endphp

@if ($customer)
    <div class="zz-pf-picked">
        <div class="zz-pf-ava" aria-hidden="true">{{ $initials ?: '?' }}</div>
        <div class="zz-pf-picked-copy">
            <b>{{ $customer->name }}</b>
            @if (filled($customer->phone))
                <span class="zz-pf-phone">{{ $customer->phone }}</span>
            @endif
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
        </div>
    </div>
@elseif (filled($address))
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
