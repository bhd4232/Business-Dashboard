@php
    use App\Support\MoneyFormatter;

    $batch = $getLivewire()->getRecord();
@endphp

<div class="zz-pv zz-pd-facts">
    <div class="zz-pd-fact">
        <span>{{ __('Total') }}</span>
        <b>{{ MoneyFormatter::currency((float) $batch->total_amount) }}</b>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Payouts') }}</span>
        <b>{{ number_format((int) $batch->item_count) }}</b>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Payout date') }}</span>
        <b>{{ $batch->payout_date?->format('d M Y') ?: '—' }}</b>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Approved by') }}</span>
        <b>{{ $batch->approver?->name ?: '—' }}</b>
    </div>
</div>
