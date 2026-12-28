@php
    use App\Models\Lead;
    use App\Support\LocalTime;
    use App\Support\MoneyFormatter;

    $lead = $record;
    $tone = match ($lead->status) {
        'won' => 'ok',
        'quoted' => 'info',
        'contacted' => 'warn',
        'lost' => 'bad',
        default => 'plain',
    };
@endphp

<div class="zz-lead-card">
    <div class="zz-lead-card-top">
        <div class="zz-lead-card-identity">
            <b>{{ $lead->name }}</b>
            <span>{{ $lead->phone ?: __('No phone') }} · {{ LocalTime::date($lead->created_at) }}</span>
        </div>
        @if ($lead->trashed())
            <span class="zz-lead-card-status zz-lead-card-status-bad">{{ __('Deleted') }}</span>
        @else
            <span class="zz-lead-card-status zz-lead-card-status-{{ $tone }}">{{ __(Lead::STATUSES[$lead->status] ?? $lead->status) }}</span>
        @endif
    </div>

    <div class="zz-lead-card-party">
        <span>{{ __(Lead::SOURCES[$lead->source] ?? $lead->source) }}</span>
        <span>· {{ $lead->assignedUser?->name ?: __('Unassigned') }}</span>
    </div>

    <div class="zz-lead-card-meta">
        <span class="zz-lead-card-chip">{{ __(Lead::TEMPERATURES[$lead->temperature] ?? (string) $lead->temperature) }}</span>
        @if ($lead->next_follow_up_at)
            <span class="zz-lead-card-chip {{ $lead->isFollowUpOverdue() ? 'is-bad' : '' }}">{{ __('Follow-up') }}: {{ LocalTime::date($lead->next_follow_up_at) }}</span>
        @endif
        @if ($lead->converted_customer_id)
            <span class="zz-lead-card-chip">{{ __('Converted') }}</span>
        @endif
    </div>

    <div class="zz-lead-card-money">
        <b>{{ $lead->estimated_value ? MoneyFormatter::screenCurrency((float) $lead->estimated_value, 'BDT') : '—' }}</b>
        <span>{{ __('Estimated value') }}</span>
    </div>
</div>
