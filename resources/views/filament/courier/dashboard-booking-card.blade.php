@php
    use App\Models\CourierBooking;
    use App\Support\Lang;
    use App\Support\MoneyFormatter;

    $booking = $record;
    $status = __(Lang::map(CourierBooking::STATUSES)[$booking->status] ?? str($booking->status)->headline()->toString());
    $tone = match ($booking->status) {
        CourierBooking::STATUS_DELIVERED, CourierBooking::STATUS_PARTIAL_DELIVERED => 'ok',
        CourierBooking::STATUS_RETURNED, CourierBooking::STATUS_CANCELLED, CourierBooking::STATUS_FAILED => 'bad',
        CourierBooking::STATUS_BOOKING_PENDING, CourierBooking::STATUS_BOOKED, CourierBooking::STATUS_PICKED_UP, CourierBooking::STATUS_IN_TRANSIT => 'warn',
        default => 'plain',
    };
@endphp

<div class="zz-cl-card">
    <div class="zz-cl-top">
        <div class="zz-cl-identity">
            <b>{{ $booking->tracking_id ?: __('No tracking ID') }}</b>
            <span>{{ $booking->order?->order_number ?: __('No invoice') }} · {{ $booking->booked_at?->localFormat('d M Y') ?: '—' }}</span>
        </div>
        <span class="zz-cl-status is-{{ $tone }}">{{ $status }}</span>
    </div>

    <div class="zz-cl-line">
        <span>{{ $booking->recipient_name ?: '—' }}</span>
        @if ($booking->recipient_phone)
            <span>{{ $booking->recipient_phone }}</span>
        @endif
    </div>

    <div class="zz-cl-meta">
        @if ($booking->provider?->name)
            <span class="zz-cl-chip">{{ $booking->provider->name }}</span>
        @endif
        <span>{{ __('COD') }} {{ MoneyFormatter::currency((float) $booking->cod_amount, 'BDT') }}</span>
    </div>
</div>
