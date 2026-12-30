@php
    use App\Filament\Resources\CourierReturns\CourierReturnResource;
    use App\Models\CourierReturn;
    use App\Support\Lang;
@endphp

<x-record-card :title="$record->booking?->order?->order_number ?? '—'" :sub="collect([$record->booking?->tracking_id, $record->provider?->name])->filter()->implode(' · ')">
    <x-slot:aside>
        <x-filament::badge :color="CourierReturnResource::statusColor($record->status)">
            {{ Lang::map(CourierReturn::STATUSES)[$record->status] ?? $record->status }}
        </x-filament::badge>
    </x-slot:aside>
    @if ($record->reason)
        <div class="zz-rcard-body">{{ \App\Support\SystemText::forScreen($record->reason) }}</div>
    @endif
    <div class="zz-rcard-meta">
        <span>{{ $record->requested_at?->localFormat('d M Y, h:i A') }}</span>
    </div>
</x-record-card>
