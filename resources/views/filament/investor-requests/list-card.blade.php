@php
    use App\Filament\Resources\InvestorRequests\InvestorRequestResource;
    use App\Models\InvestorRequest;

    $details = InvestorRequestResource::details($record);
    $tone = match ($record->status) {
        InvestorRequest::STATUS_APPROVED => 'ok',
        InvestorRequest::STATUS_REJECTED => 'bad',
        InvestorRequest::STATUS_CANCELLED => 'plain',
        default => 'warn',
    };
@endphp

<div class="zz-request-card">
    <div class="zz-request-card-top">
        <div class="zz-request-card-identity">
            <b>{{ $record->investor?->name ?: '—' }}</b>
            <span>{{ $record->investor?->phone ?: '—' }}</span>
        </div>
        <span class="zz-request-card-status zz-request-card-status-{{ $tone }}">{{ InvestorRequest::statusLabel($record->status) }}</span>
    </div>

    <div class="zz-request-card-meta">
        <span class="zz-request-card-chip">{{ InvestorRequest::typeLabel($record->type) }}</span>
        @if ($record->created_at)
            <span class="zz-request-card-date">{{ $record->created_at->localFormat(\App\Support\LocalTime::dateTimeFormat()) }}</span>
        @endif
    </div>

    @if ($details !== '-')
        <div class="zz-request-card-details">{{ $details }}</div>
    @endif

    @if (filled($record->message))
        <p class="zz-request-card-note">{{ $record->message }}</p>
    @endif

    @if (! $record->isPending() && filled($record->admin_note))
        <p class="zz-request-card-decision"><span>{{ __('Note to the investor') }}</span> {{ $record->admin_note }}</p>
    @endif
</div>
