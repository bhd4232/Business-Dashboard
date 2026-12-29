@php
    use App\Models\CourierBooking;
    use App\Support\MoneyFormatter;

    $booking = $getLivewire()->getRecord();
    $tone = match ($booking->status) {
        CourierBooking::STATUS_DELIVERED => 'ok',
        CourierBooking::STATUS_RETURNED, CourierBooking::STATUS_CANCELLED, CourierBooking::STATUS_FAILED => 'bad',
        default => 'warn',
    };
@endphp

<div class="zz-pv zz-pd-head">
    <div class="zz-pd-id">
        <p class="zz-pd-kicker">{{ $booking->provider?->name ?: __('Courier booking') }}</p>
        <h2>{{ $booking->tracking_id }}</h2>
        <p class="zz-pd-sub">{{ $booking->booked_at?->localFormat('d M Y, h:i A') ?: '—' }}</p>
        <div class="zz-pd-chips">
            <span class="zz-pd-chip zz-pd-chip-{{ $tone }}">{{ __(CourierBooking::STATUSES[$booking->status] ?? $booking->status) }}</span>
        </div>
    </div>
    <b class="zz-payment-head-amount">{{ MoneyFormatter::screenCurrency((float) $booking->cod_amount) }}</b>
</div>
