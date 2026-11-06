{{-- Orders list, under the customer's name: the phone with the call / WhatsApp shortcuts, and a warning when the courier-risk check found trouble. --}}
<span class="zz-pv zz-ol-cust">
    @if ($phone)
        <span class="zz-ol-phone">@include('filament.orders.list-copy', ['text' => $phone])</span>
    @endif
    @if ($telUrl)
        <a href="{{ $telUrl }}" onclick="event.stopPropagation()" class="zz-ol-ic" title="{{ __('Call') }}" aria-label="{{ __('Call') }}">
            <x-filament::icon icon="heroicon-m-phone" class="zz-ol-ic-i" />
        </a>
    @endif
    @if ($whatsappUrl)
        <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" onclick="event.stopPropagation()" class="zz-ol-ic zz-ol-ic-ok" title="{{ __('WhatsApp') }}" aria-label="{{ __('WhatsApp') }}">
            <x-filament::icon icon="heroicon-m-chat-bubble-left-right" class="zz-ol-ic-i" />
        </a>
    @endif
    @if ($highRisk)
        <span class="zz-pe-chip zz-pe-chip-bad" title="{{ __('High delivery risk') }}">{{ __('High risk') }}</span>
    @endif
</span>
