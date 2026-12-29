@php
    use App\Models\Order;
    use App\Models\ResellerCommission;
    use App\Services\ResellerOwnCourierService;
    use App\Support\MoneyFormatter;

    /** @var Order $record */
    $record = $getRecord();
    $stage = $record->workflowStage();
    $stageColor = match ($stage) {
        Order::STAGE_DELIVERED, Order::STAGE_COMPLETED => 'success',
        Order::STAGE_SHIPPING, Order::STAGE_PROCESSING => 'warning',
        Order::STAGE_CANCELLED, Order::STAGE_RETURNED, Order::STAGE_REFUNDED => 'danger',
        default => 'gray',
    };
    $commission = $record->resellerCommission;
    // A reseller's staff handle the order but never see the money the reseller makes on it.
    $showMoney = ! (auth('customer')->user()?->isResellerStaff() ?? false);
    $own = (bool) $record->reseller_own_courier;
    $closed = in_array($stage, [Order::STAGE_CANCELLED, Order::STAGE_RETURNED, Order::STAGE_REFUNDED], true);
    $paymentNote = null;
    $duplicateOf = \App\Services\DuplicateOrderService::label($getLivewire()->duplicatesOf($record));

    if ($own && ! $record->reseller_parcel_packed_at && ! $closed) {
        $paymentNote = ResellerOwnCourierService::paymentStateLabels()[app(ResellerOwnCourierService::class)->paymentState($record)] ?? null;
    }
@endphp

<div class="rp-card-cell w-full flex flex-col gap-3 p-3.5 pb-3" data-order-card="{{ $record->order_number }}">
    <div class="flex items-start gap-2">
        <div class="min-w-0">
            <div class="text-base font-semibold">#{{ $record->order_number }}</div>
            <div class="text-xs text-gray-500 dark:text-gray-400">
                {{ ($record->order_date ? \App\Support\BanglaDigits::formatDate($record->order_date, 'j F, Y') : null) }}@if ($own) · {{ __('Own courier') }}@endif
            </div>
        </div>
        <span class="flex-1"></span>
        <x-filament::badge :color="$stageColor" size="sm">{{ __(Order::WORKFLOW_STAGES[$stage] ?? Order::STATUSES[$stage] ?? $stage) }}</x-filament::badge>
    </div>

    <div class="flex items-center gap-2.5">
        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-500 dark:bg-white/10 dark:text-gray-400">
            <x-filament::icon icon="heroicon-o-user" class="h-5 w-5" />
        </span>
        <div class="min-w-0">
            <div class="truncate font-semibold">{{ $record->deliveryName() ?? '—' }}</div>
            <div class="truncate text-sm text-gray-500 dark:text-gray-400">
                {{ $record->customer?->phone ?? '—' }} · {{ trans_choice(':count item|:count items', (int) $record->items_count, ['count' => \App\Support\BanglaDigits::number((int) $record->items_count)]) }}
            </div>
        </div>
        @if ($closed && ! $commission)
            <span class="flex-1"></span>
            <span class="font-semibold tabular-nums">{{ MoneyFormatter::screenCurrency($record->buyerTotal(), $currency) }}</span>
        @endif
    </div>

    @if ($duplicateOf)
        <div class="flex items-start gap-2 rounded-xl bg-danger-50 px-3 py-2.5 text-sm font-medium text-danger-900 dark:bg-danger-500/10 dark:text-danger-200" data-duplicate-order>
            <x-filament::icon icon="heroicon-o-document-duplicate" class="mt-0.5 h-4 w-4 shrink-0" />
            <div>{{ $duplicateOf }}</div>
        </div>
    @endif

    @if ($paymentNote)
        <div class="flex items-start gap-2 rounded-xl bg-warning-50 px-3 py-2.5 text-sm text-warning-900 dark:bg-warning-500/10 dark:text-warning-200" data-payment-note>
            <x-filament::icon icon="heroicon-o-clock" class="mt-0.5 h-4 w-4 shrink-0" />
            <div>{{ $paymentNote }}</div>
        </div>
    @endif

    @unless ($closed && ! $commission)
        <div class="grid grid-cols-2 gap-3 border-t border-gray-100 pt-3 dark:border-white/10">
            <div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Sale amount') }}</div>
                <div class="font-semibold tabular-nums">{{ MoneyFormatter::screenCurrency($record->buyerTotal(), $currency) }}</div>
            </div>
            @if ($showMoney)
                <div>
                    <div class="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                        {{ __('My profit') }}
                        @if ($commission)
                            <x-filament::badge :color="$commission->status === ResellerCommission::STATUS_PAYABLE ? 'success' : ($commission->status === ResellerCommission::STATUS_CANCELLED ? 'danger' : 'warning')" size="sm">
                                {{ ResellerCommission::portalLabel($commission->status) }}
                            </x-filament::badge>
                        @endif
                    </div>
                    @if ($commission)
                        <div class="font-semibold tabular-nums text-success-700 dark:text-success-400">{{ MoneyFormatter::screenCurrency($commission->amount, $currency) }}</div>
                    @else
                        <div class="font-semibold">{{ $own ? __('Own courier') : '—' }}</div>
                    @endif
                </div>
            @endif
        </div>
    @endunless
</div>
