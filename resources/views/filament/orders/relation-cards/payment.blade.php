@php
    use App\Models\OrderPayment;
    use App\Support\MoneyFormatter;
    use Illuminate\Support\Carbon;

    $type = OrderPayment::TYPES[$record->type] ?? str($record->type)->headline()->toString();
    $method = $record->account?->name
        ?? OrderPayment::METHODS[$record->method]
        ?? str($record->method)->headline()->toString();
    $paidAt = $record->paid_at ? Carbon::parse($record->paid_at)->localFormat('d M Y') : '—';
@endphp

<div class="zz-rm-card rounded-xl border border-gray-200 bg-white p-3 dark:border-white/10 dark:bg-gray-900">
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <span class="rounded-full bg-gray-100 px-2 py-0.5 text-[11px] font-semibold text-gray-700 dark:bg-white/10 dark:text-gray-200">{{ $type }}</span>
                <span class="text-sm font-bold tabular-nums text-gray-950 dark:text-white">{{ MoneyFormatter::screenCurrency($record->amount, 'BDT') }}</span>
            </div>
            <div class="mt-1 text-xs text-gray-600 dark:text-gray-400">{{ $method }} · {{ $paidAt }}</div>
        </div>
        <div class="shrink-0 text-right text-xs text-gray-500 dark:text-gray-400">
            {{ $record->receivedBy?->name ?? __('System') }}
        </div>
    </div>

    @if (filled($record->note))
        <p class="mt-2 border-t border-gray-100 pt-2 text-xs text-gray-600 dark:border-white/10 dark:text-gray-300">{{ $record->note }}</p>
    @endif
</div>
