@php
    use App\Models\CourierBooking;

    $booking = $getLivewire()->getRecord();
@endphp

<div class="zz-pv zz-pd-head">
    <div class="zz-pd-media zz-courier-media">
        <x-filament::icon icon="heroicon-o-clipboard-document-check" class="h-8 w-8" />
    </div>
    <div class="zz-pd-id">
        <p class="zz-pd-kicker">{{ $booking->provider?->name ?: __('Courier booking') }}</p>
        <h2>{{ $booking->tracking_id }}</h2>
        <p class="zz-pd-sub">{{ $booking->order?->order_number ?: __('No invoice') }} · {{ $booking->recipient_name ?: __('No recipient') }}</p>
        <div class="zz-pd-chips">
            <span class="zz-pd-chip zz-pd-chip-{{ in_array($booking->status, [CourierBooking::STATUS_DELIVERED], true) ? 'ok' : (in_array($booking->status, [CourierBooking::STATUS_RETURNED, CourierBooking::STATUS_CANCELLED, CourierBooking::STATUS_FAILED], true) ? 'bad' : 'warn') }}">{{ __(CourierBooking::STATUSES[$booking->status] ?? $booking->status) }}</span>
            @if ($booking->provider_reference)
                <span class="zz-pd-chip">{{ $booking->provider_reference }}</span>
            @endif
        </div>
    </div>
</div>
