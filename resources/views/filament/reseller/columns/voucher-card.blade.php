@php
    use App\Models\ResellerBalanceVoucher;
    use App\Support\MoneyFormatter;

    /** @var ResellerBalanceVoucher $record */
    $record = $getRecord();
@endphp

<div class="rp-card-cell w-full flex items-start gap-3 p-3.5" data-voucher-card>
    <div class="min-w-0 flex-1">
        <div class="flex items-center justify-between gap-2">
            <span class="font-semibold">{{ $record->voucher_number }}</span>
            <span class="font-semibold tabular-nums">{{ MoneyFormatter::screenCurrency($record->totalAmount(), $currency) }}</span>
        </div>
        <div class="truncate text-sm text-gray-500 dark:text-gray-400">{{ __('Order') }} {{ $record->order?->order_number }} · {{ ($record->created_at ? \App\Support\BanglaDigits::formatDate($record->created_at, 'j F, Y') : null) }}</div>
        <div class="text-sm text-gray-500 dark:text-gray-400">{{ __('From deposit') }} {{ MoneyFormatter::screenCurrency((float) $record->from_deposit, $currency) }} · {{ __('From earnings') }} {{ MoneyFormatter::screenCurrency((float) $record->from_earnings, $currency) }}</div>
    </div>
</div>
