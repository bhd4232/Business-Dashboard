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
        @else
            <span class="zz-supplier-card-status {{ $supplier->is_active ? 'zz-supplier-card-status-ok' : '' }}">{{ $supplier->is_active ? __('Active') : __('Inactive') }}</span>
        @endif
    </div>

    <div class="zz-supplier-card-party">
        <span>{{ $supplier->phone ?: '—' }}</span>
        @if ($supplier->email)
            <span>· {{ $supplier->email }}</span>
        @endif
    </div>

    <div class="zz-supplier-card-meta">
        <span class="zz-supplier-card-chip">{{ trans_choice(':count purchase|:count purchases', (int) ($supplier->purchases_count ?? 0), ['count' => (int) ($supplier->purchases_count ?? 0)]) }}</span>
        @if ($supplier->trashed() && $supplier->deleted_at)
            <span class="zz-supplier-card-chip">{{ __('Deleted') }}: {{ $supplier->deleted_at->format('d M Y') }}</span>
        @endif
    </div>

    <div class="zz-supplier-card-money">
        <b>{{ MoneyFormatter::currency((float) $supplier->current_balance, 'BDT') }}</b>
        <span>{{ __('Current balance') }}</span>
    </div>
</div>
