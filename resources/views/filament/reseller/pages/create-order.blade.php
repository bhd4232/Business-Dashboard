@php
    use App\Support\MoneyFormatter;
    $currency = $this->currency();
    // Before any product is chosen the summary shows zeros, as on the approved boards.
    $summary = $this->summary() ?? ['subtotal' => 0, 'shipping_fee' => 0, 'packaging_fee' => 0, 'vat' => 0, 'total' => 0, 'commission' => 0, 'to_send' => 0, 'deposit_used' => 0, 'customer_total' => 0];
    $zero = $this->isZeroCondition();
    // Paid in advance at the store's price: own courier or zero condition.
    $ownCourier = $this->isOwnCourier() || $zero;
@endphp

<x-filament-panels::page>
    <form wire:submit="create" class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="space-y-6">
            {{ $this->form }}
        </div>

        <div class="space-y-6 lg:sticky lg:top-20">
            @if ($summary)
                <x-filament::section :heading="__('Order summary')" data-order-summary>
                    <dl class="space-y-2.5 text-sm">
                        <div class="flex justify-between gap-3">
                            <dt class="text-gray-500 dark:text-gray-400">{{ $ownCourier ? __('Store price') : __('Subtotal') }}</dt>
                            <dd class="tabular-nums">{{ MoneyFormatter::screenCurrency($summary['subtotal'], $currency) }}</dd>
                        </div>
                        @if (! $ownCourier || $zero)
                            <div class="flex justify-between gap-3">
                                <dt class="text-gray-500 dark:text-gray-400">{{ __('Delivery charge') }}</dt>
                                <dd class="tabular-nums">{{ MoneyFormatter::screenCurrency($summary['shipping_fee'], $currency) }}</dd>
                            </div>
                        @endif
                        @if ($ownCourier && $summary['packaging_fee'] > 0)
                            <div class="flex justify-between gap-3">
                                <dt class="text-gray-500 dark:text-gray-400">{{ __('Packaging charge') }}</dt>
                                <dd class="tabular-nums">{{ MoneyFormatter::screenCurrency($summary['packaging_fee'], $currency) }}</dd>
                            </div>
                        @endif
                        @if ($summary['vat'] > 0)
                            <div class="flex justify-between gap-3">
                                <dt class="text-gray-500 dark:text-gray-400">{{ __('VAT') }}</dt>
                                <dd class="tabular-nums">{{ MoneyFormatter::screenCurrency($summary['vat'], $currency) }}</dd>
                            </div>
                        @endif
                        @if ($ownCourier)
                            <div class="flex justify-between gap-3 border-t border-dashed border-gray-300 pt-2.5 text-base font-bold dark:border-white/20">
                                <dt>{{ __('You pay in advance') }}</dt>
                                <dd class="tabular-nums">{{ MoneyFormatter::screenCurrency($summary['total'], $currency) }}</dd>
                            </div>
                            @if ($summary['deposit_used'] > 0)
                                <div class="flex justify-between gap-3">
                                    <dt class="text-gray-500 dark:text-gray-400">{{ __('From your deposit') }}</dt>
                                    <dd class="tabular-nums">{{ MoneyFormatter::screenCurrency(-$summary['deposit_used'], $currency) }}</dd>
                                </div>
                                <div class="flex justify-between gap-3 font-semibold">
                                    <dt>{{ __('Send now') }}</dt>
                                    <dd class="tabular-nums">{{ MoneyFormatter::screenCurrency($summary['to_send'], $currency) }}</dd>
                                </div>
                            @endif
                            <hr class="border-gray-100 dark:border-white/10">
                            <div class="flex justify-between gap-3">
                                <dt class="text-gray-500 dark:text-gray-400">{{ __('Your customer\'s price (on their invoice)') }}</dt>
                                <dd class="tabular-nums">{{ MoneyFormatter::screenCurrency($summary['customer_total'], $currency) }}</dd>
                            </div>
                        @else
                            <div class="flex justify-between gap-3 border-t border-dashed border-gray-300 pt-2.5 text-base font-bold dark:border-white/20">
                                <dt>{{ __('Customer pays (cash on delivery)') }}</dt>
                                <dd class="tabular-nums">{{ MoneyFormatter::screenCurrency($summary['total'], $currency) }}</dd>
                            </div>
                            @unless ($this->isStaff())
                                <div class="flex justify-between gap-3 font-semibold">
                                    <dt>{{ __('My profit') }}</dt>
                                    <dd class="tabular-nums text-success-700 dark:text-success-400">{{ MoneyFormatter::screenCurrency($summary['commission'], $currency) }}</dd>
                                </div>
                            @endunless
                        @endif
                    </dl>

                    {{-- Large screens: the button sits in the summary card --}}
                    <x-filament::button type="submit" size="lg" class="mt-4 hidden w-full lg:flex">
                        {{ __('Create order') }}
                    </x-filament::button>
                </x-filament::section>
            @endif
        </div>

        {{-- Phone and tablet: a bar above the tab bar with the two figures and the button --}}
        <div class="rp-action-bar lg:hidden" data-order-bar>
            @if ($summary)
                <div class="rp-bar-figures">
                    @if ($ownCourier)
                        <div>
                            <div class="rp-bar-label">{{ __('Send now') }}</div>
                            <div class="rp-bar-value">{{ MoneyFormatter::screenCurrency($summary['to_send'], $currency) }}</div>
                        </div>
                        <div class="text-right">
                            <div class="rp-bar-label">{{ __('From your deposit') }}</div>
                            <div class="rp-bar-value">{{ MoneyFormatter::screenCurrency($summary['deposit_used'], $currency) }}</div>
                        </div>
                    @else
                        <div>
                            <div class="rp-bar-label">{{ __('Customer pays') }}</div>
                            <div class="rp-bar-value">{{ MoneyFormatter::screenCurrency($summary['total'], $currency) }}</div>
                        </div>
                        @unless ($this->isStaff())
                            <div class="text-right">
                                <div class="rp-bar-label">{{ __('My profit') }}</div>
                                <div class="rp-bar-value text-success-700 dark:text-success-400">{{ MoneyFormatter::screenCurrency($summary['commission'], $currency) }}</div>
                            </div>
                        @endunless
                    @endif
                </div>
            @endif
            <x-filament::button type="submit" size="lg">
                {{ __('Create order') }}
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
