@php
    use App\Models\ProjectCostItem;
    use App\Support\MoneyFormatter;

    $cost = $record;
    $proof = filled($cost->purchase_id)
        ? __('Purchase linked')
        : (($cost->documents_count ?? 0) > 0 ? __('Receipt attached') : __('Missing'));
@endphp

<div class="zz-pr-card">
    <div class="zz-pr-card-top">
        <div class="zz-pr-card-identity">
            <b>{{ $cost->label }}</b>
            <span>{{ __(ProjectCostItem::CATEGORIES[$cost->category] ?? $cost->category) }}</span>
        </div>
        <b class="zz-pr-card-amount">{{ MoneyFormatter::screenCurrency((float) $cost->amount, 'BDT') }}</b>
    </div>
    <div class="zz-pr-card-meta">
        <span>{{ __('Proof') }}: {{ $proof }}</span>
        @if ($cost->purchase?->purchase_number)
            <span>{{ $cost->purchase->purchase_number }}</span>
        @endif
    </div>
    @if ($cost->remarks)
        <p class="zz-pr-card-note">{{ $cost->remarks }}</p>
    @endif
</div>
