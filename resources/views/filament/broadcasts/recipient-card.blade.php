@php
    use App\Models\BroadcastRecipient;
@endphp

<div class="zz-broadcast-recipient-card">
    <div class="zz-broadcast-recipient-top">
        <div>
            <b>{{ $record->name ?: $record->phone ?: '—' }}</b>
            <small>{{ $record->phone }}</small>
        </div>
        <span class="zz-broadcast-recipient-status">{{ __(BroadcastRecipient::STATUSES[$record->status] ?? $record->status) }}</span>
    </div>
    <div class="zz-broadcast-recipient-meta">
        <span>{{ __(BroadcastRecipient::TYPES[$record->recipient_type] ?? $record->recipient_type) }}</span>
        @if ($record->channel_used)
            <span>{{ $record->channel_used }}</span>
        @endif
    </div>
    @if ($record->error)
        <div class="zz-broadcast-recipient-error">{{ $record->error }}</div>
    @endif
</div>
