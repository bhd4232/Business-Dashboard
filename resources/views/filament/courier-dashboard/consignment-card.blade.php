@php
    use App\Models\CourierBooking;
    use App\Support\Lang;
    use App\Support\MoneyFormatter;

    $status = Lang::map(CourierBooking::STATUSES)[$record->status] ?? str($record->status)->headline()->toString();
    $color = match ($record->status) {
        CourierBooking::STATUS_DELIVERED => 'success',
        CourierBooking::STATUS_RETURNED, CourierBooking::STATUS_CANCELLED, CourierBooking::STATUS_FAILED => 'danger',
        CourierBooking::STATUS_BOOKED, CourierBooking::STATUS_PICKED_UP, CourierBooking::STATUS_IN_TRANSIT => 'warning',
        default => 'gray',
    };
@endphp

<x-record-card :title="$record->recipient_name" :sub="$record->tracking_id . ' · ' . $record->order?->order_number">
    <x-slot:aside>
        <x-filament::badge :color="$color">{{ __($status) }}</x-filament::badge>
    </x-slot:aside>
    <div class="zz-rcard-meta">
        <b>{{ MoneyFormatter::screenCurrency((float) $record->cod_amount) }}</b>
        <span>{{ $record->provider?->name }}</span>
        <span>{{ $record->booked_at?->localFormat('d M Y, h:i A') }}</span>
    </div>
</x-record-card>
