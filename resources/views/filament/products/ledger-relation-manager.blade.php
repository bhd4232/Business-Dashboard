{{--
    One product-page support table. The relation manager keeps its own table,
    actions and permissions; only the heading is replaced by this fold summary.
--}}
<details class="zz-pd-ledger" @if ($ledgerOpen) open @endif>
    <summary>
        <span class="zz-pd-h">
            @if (($ledgerTitle ?? '') === __('Videos'))
                <x-filament::icon icon="heroicon-o-play" class="zz-pd-hi" />
            @else
                <x-filament::icon icon="heroicon-o-arrows-up-down" class="zz-pd-hi" />
            @endif
            {{ $ledgerTitle }}
        </span>
        <span class="zz-pd-ledger-summary">{{ \App\Support\BanglaDigits::localize($ledgerSummary) }}</span>
        <x-filament::icon icon="heroicon-o-chevron-down" class="zz-pd-fold-chevron" />
    </summary>

    <div class="zz-pd-ledger-body">
        {{ $this->content }}
        <x-filament-panels::unsaved-action-changes-alert />
    </div>
</details>
