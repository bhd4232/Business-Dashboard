@php
    $d = \App\Filament\Resources\Vouchers\Support\VoucherViewData::for($getLivewire()->getRecord());
@endphp

<div class="zz-pv zz-vd-head">
    <div class="zz-vd-id">
        <p class="zz-vd-kicker">{{ $d['type'] }} · {{ $d['transaction'] }}</p>
        <h2>{{ $d['number'] }}</h2>
        <p class="zz-vd-sub">
            @if ($d['submitter']) {{ $d['submitter'] }} · @endif
            {{ $d['date'] ?: '—' }}
        </p>
        <div class="zz-vd-chips">
            <span class="zz-vd-chip zz-vd-chip-{{ $d['statusTone'] }}">{{ $d['status'] }}</span>
            <span class="zz-vd-chip zz-vd-chip-{{ $d['typeTone'] }}">{{ $d['type'] }}</span>
        </div>
    </div>

    <div class="zz-vd-amount">
        <span>{{ __('Amount') }}</span>
        <b>{{ $d['amount'] }}</b>
    </div>
</div>
