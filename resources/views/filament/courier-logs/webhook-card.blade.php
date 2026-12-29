@php
    use App\Filament\Resources\CourierWebhookLogs\CourierWebhookLogResource;
@endphp

<x-record-card :title="$record->event ?: '—'" :sub="$record->provider?->name">
    <x-slot:aside>
        <x-filament::badge :color="CourierWebhookLogResource::statusColor($record->status)">
            {{ CourierWebhookLogResource::statusLabels()[$record->status] ?? $record->status }}
        </x-filament::badge>
    </x-slot:aside>
    <div class="zz-rcard-meta">
        <span>{{ $record->created_at?->localFormat('d M Y, h:i A') }}</span>
    </div>
    @if ($record->error)
        <div class="zz-rcard-note">{{ str($record->error)->limit(160) }}</div>
    @endif
</x-record-card>
