@php
    use App\Models\Order;
    use App\Support\MoneyFormatter;
    $currency = $this->currency();
    $summary = $this->summary();
    $order = $this->order();
    $prepaid = $order->isResellerPrepaid();
    $sent = $prepaid ? app(\App\Services\ResellerOwnCourierService::class)->heldAmount($order) : 0;
    $paymentState = $prepaid ? app(\App\Services\ResellerOwnCourierService::class)->paymentState($order) : 'verified';
    $stage = $order->workflowStage();
@endphp

<x-filament-panels::page>
    <form wire:submit="save" class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="space-y-6">
            <div class="flex flex-wrap items-center gap-2" data-edit-order-status>
                <span class="font-semibold">{{ $order->order_number }}</span>
                <x-filament::badge :color="in_array($stage, [Order::STAGE_CANCELLED, Order::STAGE_RETURNED, Order::STAGE_REFUNDED], true) ? 'danger' : 'gray'">
                    {{ __(Order::WORKFLOW_STAGES[$stage] ?? Order::STATUSES[$stage] ?? $stage) }}
                </x-filament::badge>
                @if ($paymentState !== 'verified' && isset(\App\Services\ResellerOwnCourierService::paymentStateLabels()[$paymentState]))
                    <x-filament::badge color="warning">{{ \App\Services\ResellerOwnCourierService::paymentStateLabels()[$paymentState] }}</x-filament::badge>
                @endif
            </div>

            <div class="flex items-start gap-3 rounded-xl bg-info-50 p-3.5 text-sm text-info-900 dark:bg-info-500/10 dark:text-info-200" role="note">
                <x-filament::icon icon="heroicon-o-information-circle" class="mt-0.5 h-5 w-5 shrink-0" />
                <div>{{ $order->reseller_own_courier
                    ? __('You can change this order until the store packs the parcel. Once it is packed this page no longer opens.')
                    : __('You can change this order until the store books the courier. Once it is booked this page no longer opens.') }}</div>
            </div>

            @if (! $prepaid && app(\App\Services\ResellerOwnCourierService::class)->hasOpenCostVoucher($order))
                <div class="flex items-start gap-3 rounded-xl bg-warning-50 p-3.5 text-sm text-warning-900 dark:bg-warning-500/10 dark:text-warning-200" role="note" data-held-cost-note>
                    <x-filament::icon icon="heroicon-o-banknotes" class="mt-0.5 h-5 w-5 shrink-0" />
                    <div>{{ __('The store cost of this order is held from your balance. If your change raises the cost, the extra is taken from your balance; if it lowers it, the difference is given back.') }}</div>
                </div>
            @endif

            {{ $this->form }}
        </div>

        <div class="space-y-6 lg:sticky lg:top-20">
            @if ($summary)
                <x-filament::section :heading="__('Order summary')">
                    <dl class="space-y-2.5 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-gray-500 dark:text-gray-400">{{ $prepaid ? __('Store price') : __('Products') }}</dt><dd class="tabular-nums">{{ MoneyFormatter::screenCurrency($summary['subtotal'], $currency) }}</dd></div>
                        @if ($summary['shipping_fee'] > 0)
                            <div class="flex justify-between gap-3"><dt class="text-gray-500 dark:text-gray-400">{{ __('Delivery charge') }}</dt><dd class="tabular-nums">{{ MoneyFormatter::screenCurrency($summary['shipping_fee'], $currency) }}</dd></div>
                        @endif
                        @if ($summary['packaging_fee'] > 0)
                            <div class="flex justify-between gap-3"><dt class="text-gray-500 dark:text-gray-400">{{ __('Packaging charge') }}</dt><dd class="tabular-nums">{{ MoneyFormatter::screenCurrency($summary['packaging_fee'], $currency) }}</dd></div>
                        @endif
                        @if ($summary['vat'] > 0)
                            <div class="flex justify-between gap-3"><dt class="text-gray-500 dark:text-gray-400">{{ __('VAT') }}</dt><dd class="tabular-nums">{{ MoneyFormatter::screenCurrency($summary['vat'], $currency) }}</dd></div>
                        @endif
                        @if ($prepaid)
                            <div class="flex justify-between gap-3 border-t border-dashed border-gray-300 pt-2.5 text-base font-bold dark:border-white/20"><dt>{{ __('You pay the store') }}</dt><dd class="tabular-nums">{{ MoneyFormatter::screenCurrency($summary['total'], $currency) }}</dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-gray-500 dark:text-gray-400">{{ __('Already sent') }}</dt><dd class="tabular-nums">{{ MoneyFormatter::screenCurrency($sent, $currency) }}</dd></div>
                            @if ($summary['deposit_used'] > 0)
                                <div class="flex justify-between gap-3"><dt class="text-gray-500 dark:text-gray-400">{{ __('From your deposit') }}</dt><dd class="tabular-nums">{{ MoneyFormatter::screenCurrency(-$summary['deposit_used'], $currency) }}</dd></div>
                            @endif
                            @if ($summary['credit_earnings'] > 0)
                                <div class="flex justify-between gap-3"><dt class="text-gray-500 dark:text-gray-400">{{ __('Back to your earnings') }}</dt><dd class="tabular-nums text-success-700 dark:text-success-400">{{ MoneyFormatter::screenCurrency($summary['credit_earnings'], $currency) }}</dd></div>
                            @endif
                            @if (round($summary['credit_now'] - $summary['credit_earnings'], 2) > 0)
                                <div class="flex justify-between gap-3"><dt class="text-gray-500 dark:text-gray-400">{{ __('Back to your deposit') }}</dt><dd class="tabular-nums text-success-700 dark:text-success-400">{{ MoneyFormatter::screenCurrency($summary['credit_now'] - $summary['credit_earnings'], $currency) }}</dd></div>
                            @endif
                            <div class="flex justify-between gap-3 font-semibold"><dt>{{ __('Send now') }}</dt><dd class="tabular-nums text-warning-700 dark:text-warning-400">{{ MoneyFormatter::screenCurrency($summary['to_send'], $currency) }}</dd></div>
                            <hr class="border-gray-100 dark:border-white/10">
                            <div class="flex justify-between gap-3"><dt class="text-gray-500 dark:text-gray-400">{{ __('Your customer\'s price (on their invoice)') }}</dt><dd class="tabular-nums">{{ MoneyFormatter::screenCurrency($summary['customer_total'], $currency) }}</dd></div>
                        @else
                            <div class="flex justify-between gap-3 border-t border-dashed border-gray-300 pt-2.5 text-base font-bold dark:border-white/20"><dt>{{ __('Customer pays on delivery') }}</dt><dd class="tabular-nums">{{ MoneyFormatter::screenCurrency($summary['total'], $currency) }}</dd></div>
                            @unless ($this->isStaff())
                                <div class="flex justify-between gap-3"><dt class="text-gray-500 dark:text-gray-400">{{ __('Your profit') }}</dt><dd class="tabular-nums text-success-700 dark:text-success-400">{{ MoneyFormatter::screenCurrency($summary['commission'], $currency) }}</dd></div>
                            @endunless
                        @endif
                    </dl>
                </x-filament::section>
            @endif

            <div class="rp-action-bar">
                <x-filament::button type="submit" size="lg">
                    {{ __('Save changes') }}
                </x-filament::button>
                <x-filament::button tag="a" :href="\App\Filament\Reseller\Pages\Orders::getUrl()" color="gray" size="lg" outlined>
                    {{ __('Cancel') }}
                </x-filament::button>
            </div>
        </div>
    </form>
</x-filament-panels::page>
