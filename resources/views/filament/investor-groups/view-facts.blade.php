@php
    use App\Support\MoneyFormatter;

    $group = $getLivewire()->getRecord();
@endphp

<div class="zz-pv zz-pd-facts">
    <div class="zz-pd-fact">
        <span>{{ __('Active members') }}</span>
        <b>{{ $group->activeMembers()->count() }}</b>
        <small>{{ __('Current deposits') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Active deposits') }}</span>
        <b>{{ MoneyFormatter::currency($group->totalActiveDeposits(), 'BDT') }}</b>
        <small>{{ __('Money in the group') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Projects') }}</span>
        <b>{{ $group->projects()->count() }}</b>
        <small>{{ __('Started in this group') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Current project ends') }}</span>
        <b>{{ $group->currentProject?->end_date?->format('d M Y') ?: '—' }}</b>
        <small>{{ $group->currentProject?->project_code ?: __('No current project') }}</small>
    </div>
</div>
