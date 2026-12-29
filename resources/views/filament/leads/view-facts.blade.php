@php
    use App\Models\Lead;
    use App\Support\BanglaDigits;
    use App\Support\LocalTime;
    use App\Support\MoneyFormatter;

    $lead = $getLivewire()->getRecord();
    $overdue = $lead->isFollowUpOverdue();
@endphp

<div class="zz-pv zz-pd-facts">
    <div class="zz-pd-fact">
        <span>{{ __('Estimated value') }}</span>
        <b>{{ $lead->estimated_value ? MoneyFormatter::screenCurrency((float) $lead->estimated_value, 'BDT') : '—' }}</b>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Qualification score') }}</span>
        <b>{{ BanglaDigits::localize((string) ($lead->qualification_score ?? 0)) }}</b>
        <small>{{ __(Lead::TEMPERATURES[$lead->temperature] ?? (string) $lead->temperature) }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Next follow-up') }}</span>
        <b @class(['zz-pd-fact-bad' => $overdue])>{{ LocalTime::date($lead->next_follow_up_at, '—') }}</b>
        @if ($lead->next_follow_up_at)
            <small>{{ LocalTime::time($lead->next_follow_up_at) }}@if ($overdue) · {{ __('Overdue') }}@endif</small>
        @endif
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Last reached') }}</span>
        <b>{{ LocalTime::date($lead->last_contacted_at, __('Not yet')) }}</b>
        @if ($lead->contact_attempts > 0)
            <small>{{ __(':count unanswered attempts', ['count' => BanglaDigits::localize((string) $lead->contact_attempts)]) }}</small>
        @elseif ($lead->last_contacted_at)
            <small>{{ LocalTime::time($lead->last_contacted_at) }}</small>
        @endif
    </div>
</div>
