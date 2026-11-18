@php
    use App\Models\OrderExtraShipment;
    use App\Support\MoneyFormatter;

    $reason = __(OrderExtraShipment::REASONS[$record->reason] ?? $record->reason);
    $paidBy = __(OrderExtraShipment::PAID_BY[$record->charge_paid_by] ?? $record->charge_paid_by);
    $proofCount = count($record->proofs ?? []);
@endphp

<div class="zz-rm-card rounded-xl border border-gray-200 bg-white p-3 dark:border-white/10 dark:bg-gray-900">
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <span class="rounded-full bg-gray-100 px-2 py-0.5 text-[11px] font-semibold text-gray-700 dark:bg-white/10 dark:text-gray-200">{{ $reason }}</span>
            <div class="mt-1 text-xs text-gray-600 dark:text-gray-400">{{ $record->sent_on?->localFormat('d M Y') }}</div>
        </div>
        @if ((float) $record->delivery_charge > 0)
            <div class="shrink-0 text-right">
                <div class="text-sm font-bold tabular-nums text-gray-950 dark:text-white">{{ MoneyFormatter::screenCurrency($record->delivery_charge, 'BDT') }}</div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ $paidBy }}</div>
            </div>
        @endif
    </div>

    <div class="mt-2 text-sm text-gray-800 dark:text-gray-200">{{ $record->itemsText() }}</div>

    <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 border-t border-gray-100 pt-2 text-xs text-gray-500 dark:border-white/10 dark:text-gray-400">
        @if (filled($record->tracking_id))
            <span>{{ __('Tracking ID') }}: {{ $record->tracking_id }}</span>
        @endif
        <span>{{ __('Proof') }}: {{ $proofCount }}</span>
    </div>
</div>
