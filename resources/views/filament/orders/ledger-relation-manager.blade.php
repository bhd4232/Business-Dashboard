{{--
    One order ledger. The relation manager's table is kept whole (actions,
    create button, pagination, permissions), but its heading is hidden and the
    card is collapsed/opened from this summary. The bottom action bar is not
    part of this view and must not be changed here.
--}}
<details class="zz-ov-ledger" @if ($ledgerOpen) open @endif>
    <summary>
        <span class="zz-ov-ledger-title">{{ $ledgerTitle }}</span>
        <span class="zz-ov-ledger-summary">{{ \App\Support\BanglaDigits::localize($ledgerSummary) }}</span>
        <x-filament::icon icon="heroicon-o-chevron-down" class="zz-ov-ledger-chevron" />
    </summary>

    <div class="zz-ov-ledger-body">
        {{ $this->content }}
        <x-filament-panels::unsaved-action-changes-alert />
    </div>
</details>
