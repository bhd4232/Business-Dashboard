@php
    $lead = $getLivewire()->getRecord();
@endphp

<div class="zz-pv zz-pd-facts">
    <div class="zz-pd-fact">
        <span>{{ __('Estimated value') }}</span>
        <b>{{ $lead->estimated_value ? \App\Support\MoneyFormatter::currency((float) $lead->estimated_value, 'BDT') : '—' }}</b>
        <small>{{ __('Pipeline value') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Qualification score') }}</span>
        <b>{{ $lead->qualification_score ?? 0 }}</b>
        <small>{{ ucfirst($lead->temperature) }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Next follow-up') }}</span>
        <b>{{ $lead->next_follow_up_at?->format('d M Y') ?: '—' }}</b>
        <small>{{ $lead->next_follow_up_at?->isPast() ? __('Overdue') : __('Scheduled') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Created') }}</span>
        <b>{{ $lead->created_at?->format('d M Y') ?: '—' }}</b>
        <small>{{ $lead->creator?->name ?: '—' }}</small>
    </div>
</div>
