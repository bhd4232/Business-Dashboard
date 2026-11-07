{{-- Orders list: a phone number or tracking ID that copies itself when clicked (the old Phone / Tracking ID columns were copyable). --}}
<span
    class="fi-copyable zz-ol-copy"
    role="button"
    tabindex="0"
    title="{{ __('Click to copy') }}"
    x-data
    x-on:click.stop.prevent="navigator.clipboard?.writeText(@js($text)); try { $tooltip(@js(__('Copied')), { theme: $store.theme, timeout: 1500 }) } catch (e) {}"
>{{ $text }}</span>
