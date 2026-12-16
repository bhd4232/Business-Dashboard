@php
    use App\Models\CourierBooking;
    use App\Support\MoneyFormatter;

    $booking = $record;
    $status = __(CourierBooking::STATUSES[$booking->status] ?? str($booking->status)->headline()->toString());
    $tone = match ($booking->status) {
        CourierBooking::STATUS_DELIVERED => 'ok',
        CourierBooking::STATUS_RETURNED, CourierBooking::STATUS_CANCELLED, CourierBooking::STATUS_FAILED => 'bad',
        CourierBooking::STATUS_BOOKED, CourierBooking::STATUS_PICKED_UP, CourierBooking::STATUS_IN_TRANSIT, CourierBooking::STATUS_BOOKING_PENDING => 'warn',
        default => 'plain',
    };
@endphp

<div class="zz-courier-card">
    <div class="zz-courier-card-top">
        <div class="zz-courier-card-identity">
            <b>{{ $booking->tracking_id }}</b>
            <span>{{ $booking->booked_at?->format('d M Y') }} · {{ $booking->order?->order_number ?: __('No invoice') }}</span>
        </div>
        <span class="zz-courier-card-status zz-courier-card-status-{{ $tone }}">{{ __($status) }}</span>
    </div>

    <div class="zz-courier-card-party">
        <span>{{ $booking->recipient_name ?: '—' }}</span>
        @if ($booking->recipient_phone)
            <span>· {{ $booking->recipient_phone }}</span>
        @endif
    </div>

    <div class="zz-courier-card-meta">
        @if ($booking->provider?->name)
            <span class="zz-courier-card-chip">{{ $booking->provider->name }}</span>
        @endif
        @if ($booking->provider_reference)
            <span class="zz-courier-card-chip">{{ $booking->provider_reference }}</span>
        @endif
    </div>

    <div class="zz-courier-card-money">
        <b>{{ MoneyFormatter::currency((float) $booking->cod_amount, 'BDT') }}</b>
        <span>{{ __('COD') }} · {{ __('Margin') }} {{ MoneyFormatter::currency((float) ($booking->margin ?? 0), 'BDT') }}</span>
    </div>
</div>
