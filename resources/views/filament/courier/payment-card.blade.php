@php
    use App\Support\MoneyFormatter;

    $id = data_get($record, 'payment_id') ?? data_get($record, 'id');
    $status = data_get($record, 'status_label') ?: __('Pending');
    $tone = match (strtolower((string) $status)) {
        'paid' => 'ok',
        'pending' => 'warn',
        default => 'plain',
    };
    $money = fn (string $key): string => data_get($record, $key) !== null
        ? MoneyFormatter::currency((float) data_get($record, $key), 'BDT')
        : '—';
@endphp

<div class="zz-cl-card">
    <div class="zz-cl-top">
        <div class="zz-cl-identity">
            <b>{{ $id !== null ? '#'.$id : __('Payment') }}</b>
            <span>{{ collect([data_get($record, 'method'), data_get($record, 'paid_at') ?: data_get($record, 'created_at')])->filter()->implode(' · ') ?: '—' }}</span>
        </div>
        <span class="zz-cl-status is-{{ $tone }}">{{ $status }}</span>
    </div>

    <div class="zz-cl-facts">
        <div class="zz-cl-fact">
            <span>{{ __('Total') }}</span>
            <b>{{ $money('total') }}</b>
        </div>
        <div class="zz-cl-fact">
            <span>{{ __('Due bills') }}</span>
            <b>{{ data_get($record, 'due_bills') !== null ? number_format((float) data_get($record, 'due_bills')) : '—' }}</b>
        </div>
        <div class="zz-cl-fact">
            <span>{{ __('Paid bills') }}</span>
            <b>{{ data_get($record, 'paid_bills') !== null ? number_format((float) data_get($record, 'paid_bills')) : '—' }}</b>
        </div>
    </div>

    @if (data_get($record, 'charges') !== null)
        <div class="zz-cl-meta">
            <span>{{ __('Charges') }} {{ $money('charges') }}</span>
        </div>
    @endif
</div>
