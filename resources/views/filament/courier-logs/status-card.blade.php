@php
    use App\Filament\Resources\CourierBookings\CourierBookingResource;
    use App\Models\CourierBooking;
    use App\Support\Lang;

    $labels = Lang::map(CourierBooking::STATUSES);
    $label = fn (?string $state): string => $labels[$state ?? ''] ?? str($state)->headline()->toString();
@endphp

<x-record-card :title="$record->booking?->tracking_id ?? '—'" :sub="$record->booking?->order?->order_number">
    <x-slot:aside>
        <x-filament::badge :color="CourierBookingResource::statusColor($record->to_status)">{{ $label($record->to_status) }}</x-filament::badge>
    </x-slot:aside>
    <div class="zz-rcard-meta">
        <span>{{ $record->from_status ? __('Before: :status', ['status' => $label($record->from_status)]) : __('New') }}</span>
        <span>{{ $record->created_at?->localFormat('d M Y, h:i A') }}</span>
        <span>{{ $record->creator?->name ?? __('System') }}</span>
    </div>
    @if ($record->note)
        <div class="zz-rcard-note">{{ \App\Support\SystemText::forScreen($record->note) }}</div>
    @endif
</x-record-card>
