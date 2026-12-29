@php
    use App\Models\PayoutBatch;
    use App\Support\ImsPanelLinks;

    $batch = $getLivewire()->getRecord();
@endphp

<div class="zz-pv zz-pd-grid">
    <section class="zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-queue-list" class="zz-pd-hi" />
            {{ __('Batch details') }}
        </h3>
        <dl class="zz-pd-kv">
            <div><dt>{{ __('Status') }}</dt><dd>{{ PayoutBatch::statusLabel($batch->status) }}</dd></div>
            <div><dt>{{ __('Fund source') }}</dt><dd>{{ $batch->fundSource?->name ?: __('None — no voucher is booked') }}</dd></div>
            <div><dt>{{ __('Made by') }}</dt><dd>{{ $batch->creator?->name ?: '—' }}</dd></div>
            <div><dt>{{ __('Made on') }}</dt><dd>{{ $batch->created_at?->localFormat(\App\Support\LocalTime::dateTimeFormat()) ?: '—' }}</dd></div>
            <div><dt>{{ __('Approved by') }}</dt><dd>{{ $batch->approver?->name ?: '—' }}</dd></div>
            <div><dt>{{ __('Approved on') }}</dt><dd>{{ $batch->approved_at?->localFormat(\App\Support\LocalTime::dateTimeFormat()) ?: '—' }}</dd></div>
        </dl>
    </section>

    <section class="zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-banknotes" class="zz-pd-hi" />
            {{ __('Payment') }}
        </h3>
        <dl class="zz-pd-kv">
            <div><dt>{{ __('Payment list made on') }}</dt><dd>{{ $batch->exported_at?->localFormat(\App\Support\LocalTime::dateTimeFormat()) ?: '—' }}</dd></div>
            <div><dt>{{ __('File SHA-256') }}</dt><dd>{{ $batch->export_sha256 ?: '—' }}</dd></div>
            <div><dt>{{ __('Bank reference') }}</dt><dd>{{ $batch->bank_reference ?: '—' }}</dd></div>
            <div><dt>{{ __('Recorded paid by') }}</dt><dd>{{ $batch->completer?->name ?: '—' }}</dd></div>
            <div>
                <dt>{{ __('Voucher') }}</dt>
                <dd>
                    @if ($batch->voucher)
                        <a href="{{ ImsPanelLinks::voucher($batch->voucher_id) }}" target="_blank">{{ $batch->voucher->voucher_number }}</a>
                    @else
                        —
                    @endif
                </dd>
            </div>
            @if ($batch->status === PayoutBatch::STATUS_CANCELLED)
                <div><dt>{{ __('Cancelled because') }}</dt><dd>{{ $batch->cancel_reason ?: '—' }}</dd></div>
            @endif
        </dl>
    </section>

    @if (filled($batch->notes))
        <section class="zz-pd-card">
            <h3 class="zz-pd-h">
                <x-filament::icon icon="heroicon-o-document-text" class="zz-pd-hi" />
                {{ __('Notes') }}
            </h3>
            <p class="zz-pd-description">{{ $batch->notes }}</p>
        </section>
    @endif
</div>
