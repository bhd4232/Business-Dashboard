{{-- One reseller's balance statement (ResellerBalanceStatementService::build()); used by the portal page and by the ERP reseller page. --}}
@php
    use App\Services\ResellerBalanceStatementService as Statement;
    use App\Support\MoneyFormatter;

    $money = fn (float $amount): string => MoneyFormatter::screenCurrency($amount, $currency);
    $signed = fn (float $amount): string => ($amount < 0 ? '− ' : '+ ').$money(abs($amount));
    $rows = $statement['rows']->take($limit ?? PHP_INT_MAX);
@endphp

<div class="grid gap-4" data-balance-statement>
    <div class="grid grid-cols-3 gap-3">
        @foreach ([[__('Balance'), $statement['balance']], [__('Deposit'), $statement['deposit']], [__('Withdrawable earnings'), $statement['earnings']]] as [$label, $value])
            <div class="rounded-xl bg-white p-3 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</div>
                <div class="font-semibold tabular-nums {{ $value < 0 ? 'text-danger-600 dark:text-danger-400' : '' }}">{{ $money($value) }}</div>
            </div>
        @endforeach
    </div>

    <div class="rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        @forelse ($rows as $row)
            <div class="flex items-start justify-between gap-3 border-b border-gray-100 p-3.5 last:border-b-0 dark:border-white/5" data-statement-row>
                <div class="min-w-0">
                    <div class="font-medium">{{ $row['description'] }}</div>
                    <div class="text-sm text-gray-500 dark:text-gray-400">
                        {{ $row['date']?->translatedFormat('j M Y, h:i A') }} · {{ $row['part'] === Statement::PART_DEPOSIT ? __('Deposit') : __('Earnings') }}@if (filled($row['order'])) · {{ __('Order') }} {{ $row['order'] }}@endif
                    </div>
                </div>
                <div class="shrink-0 text-end">
                    <div class="font-semibold tabular-nums {{ $row['amount'] < 0 ? 'text-danger-600 dark:text-danger-400' : 'text-success-600 dark:text-success-400' }}">{{ $signed($row['amount']) }}</div>
                    <div class="text-sm tabular-nums text-gray-500 dark:text-gray-400">{{ __('Balance') }} {{ $money($row['balance']) }}</div>
                </div>
            </div>
        @empty
            <div class="p-6 text-center text-sm text-gray-500 dark:text-gray-400">{{ __('No balance movements yet') }}</div>
        @endforelse
    </div>
</div>
