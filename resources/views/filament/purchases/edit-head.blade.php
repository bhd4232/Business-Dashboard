{{--
    Edit purchase, top card (owner request 2026-11-05, redesign): number, supplier and date, the live status and the
    live Total / Paid / Due, so they stay in view while items and costs are edited. Reads the form state through the
    page (EditPurchase::formSummary()). CSS: theme.css (.zz-pe-*).
--}}
@php
    $d = \App\Filament\Resources\Purchases\Support\PurchaseWizardData::forForm($getLivewire(), $getContainer());
    $tone = ['received' => 'ok', 'cancelled' => 'bad'][$d['status']] ?? 'warn';
    $statusLabel = __(\App\Support\Lang::map(\App\Models\Purchase::STATUSES)[$d['status']] ?? ucfirst($d['status']));
@endphp

<div class="zz-pv zz-pe-head">
    <div class="zz-pe-head-main">
        <div class="zz-pe-head-title">
            <h2>{{ $d['number'] ?: __('Purchase') }}</h2>
            <span class="zz-pe-chip zz-pe-chip-{{ $tone }}">{{ $statusLabel }}</span>
        </div>
        <p class="zz-pe-head-sub">
            {{ $d['supplier'] ?: __('No supplier chosen yet') }}
            @if ($d['date']) &middot; {{ $d['date'] }} @endif
            &middot; {{ __(':count items', ['count' => \App\Support\BanglaDigits::number($d['itemCount'])]) }} &middot; {{ __(':count pcs', ['count' => \App\Support\BanglaDigits::numberFormat($d['pieces'])]) }}
        </p>
    </div>

    <dl class="zz-pe-head-nums">
        <div><dt>{{ __('Total') }}</dt><dd>{{ $d['total'] }}</dd></div>
        <div><dt>{{ __('Paid') }}</dt><dd>{{ $d['paid'] }}</dd></div>
        <div class="{{ $d['dueRaw'] > 0 ? 'zz-pe-due' : '' }}"><dt>{{ __('Due') }}</dt><dd>{{ $d['due'] }}</dd></div>
    </dl>
</div>
