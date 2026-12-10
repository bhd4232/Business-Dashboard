@php
    $d = \App\Filament\Resources\Expenses\Support\ExpenseViewData::for($getLivewire()->getRecord());
@endphp

<div class="zz-pv zz-pd-grid">
    <section class="zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-receipt-percent" class="zz-pd-hi" />
            {{ __('Expense details') }}
        </h3>
        <dl class="zz-pd-kv">
            <div><dt>{{ __('Expense') }}</dt><dd>{{ $d['number'] }}</dd></div>
            <div><dt>{{ __('Expense date') }}</dt><dd>{{ $d['date'] ?: '—' }}</dd></div>
            <div><dt>{{ __('Category') }}</dt><dd>{{ $d['category'] }}</dd></div>
            <div><dt>{{ __('Pay From Account') }}</dt><dd>{{ $d['account'] }}</dd></div>
            <div><dt>{{ __('Reference') }}</dt><dd>{{ $d['reference'] ?: '—' }}</dd></div>
            <div><dt>{{ __('Supplier') }}</dt><dd>{{ $d['supplier'] ?: '—' }}</dd></div>
            <div><dt>{{ __('Cost for the supplier') }}</dt><dd>{{ $d['supplierCost'] ? __($d['supplierCost']) : '—' }}</dd></div>
        </dl>
    </section>

    <section class="zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-chat-bubble-left-right" class="zz-pd-hi" />
            {{ __('Note') }}
        </h3>
        @if ($d['note'])
            <p class="zz-expense-view-note">{{ $d['note'] }}</p>
        @else
            <p class="zz-pd-empty">{{ __('No note.') }}</p>
        @endif
        @if ($d['hasScan'])
            <div class="zz-expense-scan">
                <x-filament::icon icon="heroicon-o-camera" class="h-5 w-5" />
                {{ __('This expense came from a Smart Scan.') }}
            </div>
        @endif
    </section>
</div>
