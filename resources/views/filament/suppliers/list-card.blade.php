@php
    use App\Support\MoneyFormatter;

    $supplier = $record;
@endphp

<div class="zz-supplier-card">
    <div class="zz-supplier-card-top">
        <div class="zz-supplier-card-identity">
            <b>{{ $supplier->name }}</b>
            <span>{{ $supplier->company_name ?: __('No company') }}</span>
        </div>
        @if ($supplier->trashed())
            <span class="zz-supplier-card-status zz-supplier-card-status-bad">{{ __('Deleted') }}</span>
        @elseif (! $supplier->is_active)
            <span class="zz-supplier-card-status">{{ __('Inactive') }}</span>
        @endif
    </div>

    <div class="zz-supplier-card-party">
        <span>{{ $supplier->phone ?: '—' }}</span>
        @if ($supplier->email)
            <span>· {{ $supplier->email }}</span>
        @endif
    </div>

    <div class="zz-supplier-card-meta">
        @if ((int) ($supplier->purchases_count ?? 0) > 0)
            <span class="zz-supplier-card-chip">{{ trans_choice(':count purchase|:count purchases', (int) $supplier->purchases_count, ['count' => \App\Support\BanglaDigits::numberFormat((int) $supplier->purchases_count)]) }}</span>
        @endif
        @if ($supplier->trashed() && $supplier->deleted_at)
            <span class="zz-supplier-card-chip">{{ __('Deleted') }}: {{ \App\Support\LocalTime::date($supplier->deleted_at) }}</span>
        @endif
    </div>

    <div class="zz-supplier-card-money">
        <b>{{ MoneyFormatter::screenCurrency((float) $supplier->current_balance, 'BDT') }}</b>
        <span>{{ __('Current balance') }}</span>
    </div>
</div>
