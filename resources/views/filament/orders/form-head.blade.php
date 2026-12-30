{{--
    New order / Edit order, top card (owner request 2026-11-05, redesign): invoice number, customer and date, the live
    status and the live Total / Paid / Due, so they stay in view while items are edited. Reads the form state through the
    page (formSummary()). CSS: theme.css (.zz-pe-*, shared with the Edit purchase page).
--}}
@php
    $d = \App\Filament\Resources\Orders\Support\OrderFormData::forForm($getLivewire(), $getContainer());
    [$statusLabel, $tone] = \App\Filament\Resources\Orders\Support\OrderFormData::statusChip($d['status']);
    $isNew = $getLivewire() instanceof \Filament\Resources\Pages\CreateRecord;
@endphp

<div class="zz-pv zz-pe-head">
    <div class="zz-pe-head-main">
        <div class="zz-pe-head-title">
            <h2>{{ $d['number'] ?: __('New order') }}</h2>
            <span class="zz-pe-chip zz-pe-chip-{{ $tone }}">{{ $statusLabel }}</span>
            @if ($isNew)
                <span class="zz-pe-chip">{{ __('New') }}</span>
            @endif
        </div>
        <p class="zz-pe-head-sub">
            {{ $d['customer'] ?: __('No customer chosen yet') }}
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
