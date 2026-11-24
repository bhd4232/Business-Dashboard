@php
    use App\Models\CourierReturn;
    use App\Support\Lang;

    $return = $record;
    $status = __(Lang::map(CourierReturn::STATUSES)[$return->status] ?? str($return->status)->headline()->toString());
    $tone = match ($return->status) {
        CourierReturn::STATUS_COMPLETED => 'ok',
        CourierReturn::STATUS_APPROVED => 'info',
        CourierReturn::STATUS_REJECTED => 'bad',
        default => 'warn',
    };
    $booking = $return->booking;
@endphp

<div class="zz-cl-card">
    <div class="zz-cl-top">
        <div class="zz-cl-identity">
            <b>{{ $booking?->tracking_id ?: __('No tracking ID') }}</b>
            <span>{{ $booking?->order?->order_number ?: __('No invoice') }} · {{ $return->requested_at?->localFormat('d M Y, H:i') ?: '—' }}</span>
        </div>
        <span class="zz-cl-status is-{{ $tone }}">{{ $status }}</span>
    </div>

    <div class="zz-cl-line">
        <span>{{ $return->provider?->name ?: __('No provider') }}</span>
        @if (filled($return->provider_reference))
            <span class="zz-cl-chip">{{ $return->provider_reference }}</span>
        @endif
    </div>

    @if (filled($return->reason))
        <p class="zz-cl-note">{{ $return->reason }}</p>
    @endif

    @if ($return->resolved_at)
        <div class="zz-cl-meta">
            <span>{{ __('Resolved') }} {{ $return->resolved_at->localFormat('d M Y, H:i') }}</span>
        </div>
    @endif
</div>
