@php
    use App\Filament\Resources\Broadcasts\Tables\BroadcastsTable;
    use App\Models\Broadcast;
    use App\Support\BanglaDigits;

    $result = BroadcastsTable::sendResult($record);
@endphp

<x-record-card class="zz-broadcast-card" :title="$record->name" :sub="BroadcastsTable::madeBy($record)">
    <x-slot:aside>
        <x-filament::badge :color="match ($record->status) { 'completed' => 'success', 'failed' => 'danger', 'queued', 'sending' => 'warning', default => 'gray' }">
            {{ __(Broadcast::STATUSES[$record->status] ?? $record->status) }}
        </x-filament::badge>
    </x-slot:aside>
    <div class="zz-rcard-meta">
        <span>{{ BroadcastsTable::audienceLabel($record->audience_type) }} · {{ __(Broadcast::CHANNELS[$record->channel] ?? $record->channel) }}</span>
    </div>
    <div class="zz-rcard-note">
        {{ __('Recipients') }} {{ BanglaDigits::number((int) $record->recipients_count) }}@if ($result) · {{ $result }}@endif
    </div>
</x-record-card>
