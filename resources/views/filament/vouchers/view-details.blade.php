@php
    $d = \App\Filament\Resources\Vouchers\Support\VoucherViewData::for($getLivewire()->getRecord());
@endphp

<div class="zz-pv zz-vd-grid">
    <section class="zz-vd-card">
        <h3 class="zz-vd-h">
            <x-filament::icon icon="heroicon-o-document-text" class="zz-vd-hi" />
            {{ __('Voucher details') }}
        </h3>
        <dl class="zz-vd-kv">
            <div><dt>{{ __('Account') }}</dt><dd>{{ $d['account'] }}</dd></div>
            <div><dt>{{ __('Payment method') }}</dt><dd>{{ $d['paymentMethod'] ?: '—' }}</dd></div>
            <div><dt>{{ __('Customer') }}</dt><dd>{{ $d['customer'] ?: '—' }}</dd></div>
            <div><dt>{{ __('Supplier') }}</dt><dd>{{ $d['supplier'] ?: '—' }}</dd></div>
            <div><dt>{{ __('Purchase') }}</dt><dd>{{ $d['purchase'] ?: '—' }}</dd></div>
            <div><dt>{{ __('Expense category') }}</dt><dd>{{ $d['expenseCategory'] ?: '—' }}</dd></div>
            <div><dt>{{ __('Fund source') }}</dt><dd>{{ $d['fundSource'] ?: '—' }}</dd></div>
            <div>
                <dt>{{ __('Order invoices') }}</dt>
                <dd>
                    @if ($d['orders'] !== [])
                        <span class="zz-vd-chipgroup">
                            @foreach ($d['orders'] as $order)
                                <span class="zz-vd-chip">{{ $order }}</span>
                            @endforeach
                        </span>
                    @else
                        —
                    @endif
                </dd>
            </div>
            <div><dt>{{ __('Confirmed via') }}</dt><dd>{{ $d['confirmation'] ?: '—' }}</dd></div>
            <div><dt>{{ __('Transaction / Reference ID') }}</dt><dd>{{ $d['transactionId'] ?: '—' }}</dd></div>
        </dl>
    </section>

    <section class="zz-vd-card">
        <h3 class="zz-vd-h">
            <x-filament::icon icon="heroicon-o-check-badge" class="zz-vd-hi" />
            {{ __('Approval trail') }}
        </h3>
        <ol class="zz-vd-trail">
            <li>
                <span class="zz-vd-trail-dot zz-vd-trail-done"></span>
                <div>
                    <b>{{ __('Submitted') }}</b>
                    <span>{{ $d['submitter'] ?: '—' }} @if ($d['date']) · {{ $d['date'] }} @endif</span>
                </div>
            </li>
            <li>
                <span @class(['zz-vd-trail-dot', 'zz-vd-trail-done' => $d['verifier']])></span>
                <div>
                    <b>{{ __('Verified') }}</b>
                    <span>{{ $d['verifier'] ?: __('Not verified yet') }} @if ($d['verifierAt']) · {{ $d['verifierAt'] }} @endif</span>
                </div>
            </li>
            <li>
                <span @class(['zz-vd-trail-dot', 'zz-vd-trail-done' => $d['approver']])></span>
                <div>
                    <b>{{ __('Approved') }}</b>
                    <span>{{ $d['approver'] ?: __('Not approved yet') }} @if ($d['approverAt']) · {{ $d['approverAt'] }} @endif</span>
                </div>
            </li>
            @if ($d['result'])
                <li>
                    <span class="zz-vd-trail-dot zz-vd-trail-done"></span>
                    <div><b>{{ __('Result') }}</b><span>{{ $d['result'] }}</span></div>
                </li>
            @endif
        </ol>

        @if ($d['rejectionReason'])
            <div class="zz-vd-rejection">
                <b>{{ __('Rejection reason') }}</b>
                <p>{{ $d['rejectionReason'] }}</p>
            </div>
        @endif
    </section>
</div>
