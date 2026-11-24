@php
    use App\Models\CourierBooking;
    use App\Support\Lang;

    $log = $record;
    $label = fn (?string $status): string => $status
        ? __(Lang::map(CourierBooking::STATUSES)[$status] ?? str($status)->headline()->toString())
        : __('New');
    $tone = match ($log->to_status) {
        CourierBooking::STATUS_DELIVERED, CourierBooking::STATUS_PARTIAL_DELIVERED => 'ok',
        CourierBooking::STATUS_RETURNED, CourierBooking::STATUS_CANCELLED, CourierBooking::STATUS_FAILED => 'bad',
        CourierBooking::STATUS_BOOKING_PENDING, CourierBooking::STATUS_BOOKED, CourierBooking::STATUS_PICKED_UP, CourierBooking::STATUS_IN_TRANSIT => 'warn',
        default => 'info',
    };
@endphp

<div class="zz-cl-card">
    <div class="zz-cl-top">
        <div class="zz-cl-identity">
            <b>{{ $log->booking?->tracking_id ?: __('No tracking ID') }}</b>
            <span>{{ $log->booking?->order?->order_number ?: __('No invoice') }} · {{ $log->created_at?->format('d M Y, H:i') ?: '—' }}</span>
        </div>
        <span class="zz-cl-status is-{{ $tone }}">{{ $label($log->to_status) }}</span>
    </div>

    <div class="zz-cl-line">
        <span>{{ __('From') }} {{ $label($log->from_status) }}</span>
        <span>{{ $log->creator?->name ?: __('System') }}</span>
    </div>

    @if (filled($log->note))
        <p class="zz-cl-note">{{ $log->note }}</p>
    @endif
</div>
