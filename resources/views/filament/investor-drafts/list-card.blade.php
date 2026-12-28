@php
    use App\Models\InvestorDraft;
    use App\Support\MoneyFormatter;

    $ready = $record->blockingIssues() === [];
    $sourceDetail = collect([
        $record->source_name,
        $record->source_row ? __('Row :row', ['row' => $record->source_row]) : null,
    ])->filter()->implode(' · ');
    $target = $record->group?->group_code ?: $record->project?->project_code;
    $amount = (float) $record->investment_amount;
@endphp

<div class="zz-draft-card">
    <div class="zz-draft-card-top">
        <div class="zz-draft-card-identity">
            <b>{{ $record->name ?: __('Draft').' #'.$record->getKey() }}</b>
            <span>{{ $record->phone ?: '—' }}</span>
        </div>
        <span class="zz-draft-card-status zz-draft-card-status-{{ $ready ? 'ok' : 'bad' }}">{{ $ready ? __('Ready to confirm') : __('Needs fixing') }}</span>
    </div>

    <div class="zz-draft-card-meta">
        <span class="zz-draft-card-chip">{{ InvestorDraft::sourceLabel($record->source) }}</span>
        <span class="zz-draft-card-chip">{{ $record->existingInvestor ? __('Existing investor').': '.$record->existingInvestor->name : __('New investor') }}</span>
        @if ($record->created_at)
            <span class="zz-draft-card-date">{{ $record->created_at->localFormat('d M Y') }}</span>
        @endif
    </div>

    @if ($target || $amount > 0)
        <div class="zz-draft-card-investment">
            <span>{{ $target ?: __('Investment') }}</span>
            @if ($amount > 0)
                <b>{{ MoneyFormatter::screenCurrency($amount, 'BDT') }}</b>
            @endif
        </div>
    @endif

    @if ($sourceDetail)
        <p class="zz-draft-card-source">{{ $sourceDetail }}</p>
    @endif

    @if ($record->trashed() && $record->deleted_at)
        <p class="zz-draft-card-source">{{ __('Moved to trash at') }} {{ $record->deleted_at->localFormat(\App\Support\LocalTime::dateTimeFormat()) }}</p>
    @endif
</div>
