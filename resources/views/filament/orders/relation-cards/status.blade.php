@php
    use App\Models\Order;

    $stage = Order::WORKFLOW_STAGES[$record->stage ?? ''] ?? ($record->stage ? str($record->stage)->headline()->toString() : __('Direct update'));
    $from = Order::STATUSES[$record->from_status ?? ''] ?? ($record->from_status ? str($record->from_status)->headline()->toString() : '—');
    $to = Order::STATUSES[$record->to_status ?? ''] ?? str($record->to_status)->headline()->toString();
    $fromDelivery = Order::DELIVERY_STATUSES[$record->from_delivery_status ?? ''] ?? ($record->from_delivery_status ? str($record->from_delivery_status)->headline()->toString() : '—');
    $toDelivery = Order::DELIVERY_STATUSES[$record->to_delivery_status ?? ''] ?? ($record->to_delivery_status ? str($record->to_delivery_status)->headline()->toString() : '—');
@endphp

<div class="zz-rm-card rounded-xl border border-gray-200 bg-white p-3 dark:border-white/10 dark:bg-gray-900">
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <span class="rounded-full bg-gray-100 px-2 py-0.5 text-[11px] font-semibold text-gray-700 dark:bg-white/10 dark:text-gray-200">{{ $stage }}</span>
            <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $record->created_at?->localFormat('d M Y, h:i A') }}</div>
        </div>
        <div class="shrink-0 text-right text-xs text-gray-500 dark:text-gray-400">{{ $record->changedBy?->name ?? __('System') }}</div>
    </div>

    <div class="mt-2 grid gap-1 text-sm text-gray-800 dark:text-gray-200">
        <div><span class="text-gray-500 dark:text-gray-400">{{ __('Status') }}:</span> {{ $from }} → <b>{{ $to }}</b></div>
        <div><span class="text-gray-500 dark:text-gray-400">{{ __('Delivery') }}:</span> {{ $fromDelivery }} → <b>{{ $toDelivery }}</b></div>
    </div>

    @if (filled($record->reason))
        <p class="mt-2 border-t border-gray-100 pt-2 text-xs text-gray-600 dark:border-white/10 dark:text-gray-300">{{ $record->reason }}</p>
    @endif
</div>
