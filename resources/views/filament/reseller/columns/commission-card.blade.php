@php
    use App\Models\ResellerCommission;
    use App\Support\MoneyFormatter;

    /** @var ResellerCommission $record */
    $record = $getRecord();
    $color = match ($record->status) {
        ResellerCommission::STATUS_PAYABLE => 'success',
        ResellerCommission::STATUS_CANCELLED => 'danger',
        default => 'warning',
    };
    $cancelled = $record->status === ResellerCommission::STATUS_CANCELLED;
@endphp

<div class="rp-card-cell w-full flex flex-col gap-3 p-3.5" data-commission-card>
    <div class="flex items-start gap-2">
        <div class="min-w-0">
            <div class="font-semibold">#{{ $record->order?->order_number ?? '—' }}</div>
            <div class="text-xs text-gray-500 dark:text-gray-400">{{ ($record->created_at ? \App\Support\BanglaDigits::formatDate($record->created_at, 'j F, Y') : null) }}</div>
        </div>
        <span class="flex-1"></span>
        <x-filament::badge :color="$color" size="sm">{{ ResellerCommission::portalLabel($record->status) }}</x-filament::badge>
    </div>

    @unless ($cancelled)
        <div class="grid grid-cols-3 gap-2 text-sm">
            <div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Sale amount') }}</div>
                <div class="font-semibold tabular-nums">{{ MoneyFormatter::screenCurrency($record->sales_amount, $currency) }}</div>
            </div>
            <div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Your cost') }}</div>
                <div class="font-semibold tabular-nums">{{ MoneyFormatter::screenCurrency($record->base_amount, $currency) }}</div>
            </div>
            <div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('My profit') }}</div>
                <div class="font-semibold tabular-nums text-success-700 dark:text-success-400">{{ MoneyFormatter::screenCurrency($record->amount, $currency) }}</div>
            </div>
        </div>
        <div class="text-xs text-gray-500 dark:text-gray-400">
            @if ($record->status === ResellerCommission::STATUS_PAYABLE && $record->payable_at)
                {{ __('Became payable on :date', ['date' => \App\Support\BanglaDigits::formatDate($record->payable_at, 'j F, Y')]) }}
            @else
                {{ __('Payable once the order is delivered') }}
            @endif
        </div>
    @else
        {{-- info-tip:keep (status of the order) --}}
        <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('The order was cancelled, so no profit was added.') }}</div>
    @endunless
</div>
