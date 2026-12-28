@php
    use App\Models\BroadcastRecipient;
@endphp

<x-record-card class="zz-broadcast-recipient-card" :title="$record->name" :phone="$record->phone">
    <x-slot:aside>
        <x-filament::badge :color="match ($record->status) { 'sent' => 'success', 'failed' => 'danger', default => 'gray' }">
            {{ __(BroadcastRecipient::STATUSES[$record->status] ?? $record->status) }}
        </x-filament::badge>
    </x-slot:aside>
    <div class="zz-rcard-meta">
        <span>{{ __(BroadcastRecipient::TYPES[$record->recipient_type] ?? $record->recipient_type) }}</span>
    </div>
    @if ($record->error)
        <div class="zz-rcard-note">{{ $record->error }}</div>
    @endif
</x-record-card>
