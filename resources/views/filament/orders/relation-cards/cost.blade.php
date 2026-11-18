@php
    use App\Models\OrderCost;
    use App\Support\MoneyFormatter;

    $head = OrderCost::HEADS[$record->cost_head] ?? str($record->cost_head)->headline()->toString();
@endphp

<div class="zz-rm-card rounded-xl border border-gray-200 bg-white p-3 dark:border-white/10 dark:bg-gray-900">
    <div class="flex items-start justify-between gap-3">
        <span class="rounded-full bg-gray-100 px-2 py-0.5 text-[11px] font-semibold text-gray-700 dark:bg-white/10 dark:text-gray-200">{{ $head }}</span>
        <span class="shrink-0 text-sm font-bold tabular-nums text-gray-950 dark:text-white">{{ MoneyFormatter::screenCurrency($record->amount, 'BDT') }}</span>
    </div>

    @if (filled($record->note))
        <p class="mt-2 text-xs text-gray-600 dark:text-gray-300">{{ $record->note }}</p>
    @endif

    <div class="mt-2 border-t border-gray-100 pt-2 text-xs text-gray-500 dark:border-white/10 dark:text-gray-400">
        {{ __('Updated :date', ['date' => $record->updated_at?->localFormat('d M Y')]) }}
    </div>
</div>
