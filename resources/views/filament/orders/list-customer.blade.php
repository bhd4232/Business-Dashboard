{{-- Orders list, under the customer's name: the phone with the call / WhatsApp shortcuts, and a warning when the courier-risk check found trouble. --}}
<span class="zz-ol-custbox">
<span class="zz-pv zz-ol-cust">
    @if ($phone)
        <span class="zz-ol-phone">@include('filament.orders.list-copy', ['text' => $phone])</span>
    @endif
    @if ($telUrl)
        <a href="{{ $telUrl }}" onclick="event.stopPropagation()" class="zz-ol-ic" title="{{ __('Call') }}" aria-label="{{ __('Call') }}">
            <svg class="zz-ol-ic-i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2Z"/></svg>
        </a>
    @endif
    @if ($whatsappUrl)
        <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" onclick="event.stopPropagation()" class="zz-ol-ic zz-ol-ic-ok" title="{{ __('WhatsApp') }}" aria-label="{{ __('WhatsApp') }}">
            <svg class="zz-ol-ic-i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 0 1-13.4 7.8L3 21l1.3-4.4A9 9 0 1 1 21 12Z"/></svg>
        </a>
    @endif
    @if ($highRisk)
        <span class="zz-pe-chip zz-pe-chip-bad" title="{{ __('High delivery risk') }}">{{ __('High risk') }}</span>
    @endif
</span>
@if (filled($address ?? null))
    {{-- The customer's address under the phone: copied when clicked, wraps when long (owner request 2026-11-10). --}}
    <span class="zz-ol-addr">@include('filament.orders.list-copy', ['text' => $address])</span>
@endif
</span>
