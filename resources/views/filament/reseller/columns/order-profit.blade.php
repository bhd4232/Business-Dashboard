@php
    use App\Models\Order;
    use App\Models\ResellerCommission;
    use App\Support\MoneyFormatter;

    /** @var Order $record */
    $record = $getRecord();
    $commission = $record->resellerCommission;
@endphp
<div class="flex flex-col items-end gap-1 px-4 py-3.5 text-end text-sm">
    @if ($commission)
        <span class="font-semibold tabular-nums text-success-700 dark:text-success-400">{{ MoneyFormatter::screenCurrency($commission->amount, $currency) }}</span>
        <x-filament::badge :color="$commission->status === ResellerCommission::STATUS_PAYABLE ? 'success' : ($commission->status === ResellerCommission::STATUS_CANCELLED ? 'danger' : 'warning')">
            {{ ResellerCommission::portalLabel($commission->status) }}
        </x-filament::badge>
    @elseif ($record->reseller_own_courier)
        <span class="text-gray-500 dark:text-gray-400">{{ __('Own courier') }}</span>
    @else
        <span class="text-gray-500 dark:text-gray-400">—</span>
    @endif
</div>
