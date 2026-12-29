<x-filament-panels::page>
    @php
        $order = $this->order();
        $state = $this->state();
        $lines = $this->lines();
        $receipt = $this->receiptLines();
        $currency = app(\App\Services\CompanyContext::class)->company()?->currency ?: 'BDT';
        $money = fn ($amount): string => \App\Support\MoneyFormatter::screenCurrency((float) $amount, $currency);
        $number = fn (int $count): string => \App\Support\BanglaDigits::number($count);
    @endphp

    <div class="space-y-6">
        @include('filament.courier-scan.scanner', ['label' => __('Invoice number or tracking code'), 'button' => __('Find')])

        @if ($order)
            <x-filament::section>
                <div class="flex items-start gap-3">
                    <div class="min-w-0 flex-1">
                        <x-record-card
                            :title="$order->order_number"
                            :phone="$order->customer?->phone"
                            :sub="$order->customer?->name ?? $order->customer_name"
                        />
                    </div>
                    <div class="flex flex-none items-center gap-3">
                        <x-filament::icon-button tag="a" color="gray" icon="heroicon-o-arrow-top-right-on-square" :href="$this->viewUrl()" target="_blank" :label="__('Open order')" :tooltip="__('Open order')" />
                        <x-filament::icon-button tag="a" color="gray" icon="heroicon-o-document-arrow-down" :href="route('orders.pdf', $order)" target="_blank" :label="__('Invoice PDF')" :tooltip="__('Invoice PDF')" />
                        <x-filament::icon-button color="gray" icon="heroicon-o-x-mark" wire:click="forget" :label="__('Clear')" :tooltip="__('Clear')" />
                    </div>
                </div>

                <dl class="mt-3 grid grid-cols-2 gap-3 text-sm lg:grid-cols-3">
                    <div>
                        <dt class="text-gray-500 dark:text-gray-400">{{ __('Stage') }}</dt>
                        <dd class="font-medium">{{ $this->stageLabel($order) }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500 dark:text-gray-400">{{ __('Total') }}</dt>
                        <dd class="font-medium">{{ $money($order->total_amount) }}</dd>
                    </div>
                    @if ($order->latestCourierBooking)
                        <div class="col-span-2 lg:col-span-1">
                            <dt class="text-gray-500 dark:text-gray-400">{{ __('Courier parcel') }}</dt>
                            <dd class="font-medium">
                                {{ $order->latestCourierBooking->provider?->name }} · {{ $order->latestCourierBooking->tracking_id }}
                                · {{ __(\App\Models\CourierBooking::STATUSES[$order->latestCourierBooking->status] ?? $order->latestCourierBooking->status) }}
                            </dd>
                        </div>
                    @endif
                </dl>

                @if ($receipt->isNotEmpty())
                    <ul class="mt-3 divide-y divide-gray-200 border-t border-gray-200 text-sm dark:divide-white/10 dark:border-white/10">
                        @foreach ($receipt as $row)
                            <li class="flex items-start justify-between gap-3 py-2">
                                <div class="min-w-0">
                                    <p class="font-semibold">{{ $row['label'] }}</p>
                                    <p class="text-gray-500 dark:text-gray-400">{{ $number($row['quantity']) }} × {{ $money($row['unit_price']) }}</p>
                                    @if ($row['checked'] > 0)
                                        <p class="text-success-600 dark:text-success-400">{{ __('Already checked back') }}: {{ $number($row['checked']) }}</p>
                                    @endif
                                </div>
                                <p class="flex-none font-medium">{{ $money($row['subtotal']) }}</p>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-filament::section>

            @if ($state === 'check')
                <x-filament::section :heading="__('Count what came back')">
                    <x-slot name="afterHeader">
                        <x-info-tip :text="__('Check what came back. For each item enter the pieces in good condition (they are added to stock) and the pieces that came back damaged (they are counted as customer-return damage and not added to stock). Pieces you leave out stay on this list, so you can do this in parts.')" />
                    </x-slot>

                    <div class="space-y-4">
                        @foreach ($lines as $line)
                            @php $key = $line['item']->getKey(); @endphp
                            <div class="grid grid-cols-2 items-end gap-3 sm:grid-cols-[1fr_8rem_8rem]" wire:key="count-{{ $key }}">
                                <div class="col-span-2 text-sm sm:col-span-1">
                                    <p class="font-semibold">{{ $line['label'] }}</p>
                                    {{-- info-tip:keep (live counts of this order's item, not an instruction) --}}
                                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Sold :sold, already checked :back, still to check :left.', ['sold' => $number($line['sold']), 'back' => $number($line['back']), 'left' => $number($line['remaining'])]) }}</p>
                                </div>
                                <label class="block text-sm">
                                    <span class="font-medium">{{ __('Good pieces') }}</span>
                                    <x-filament::input.wrapper class="mt-1">
                                        <x-filament::input type="number" min="0" max="{{ $line['remaining'] }}" step="1" inputmode="numeric" wire:model="counts.good_{{ $key }}" />
                                    </x-filament::input.wrapper>
                                </label>
                                <label class="block text-sm">
                                    <span class="font-medium">{{ __('Damaged pieces') }}</span>
                                    <x-filament::input.wrapper class="mt-1">
                                        <x-filament::input type="number" min="0" max="{{ $line['remaining'] }}" step="1" inputmode="numeric" wire:model="counts.damaged_{{ $key }}" />
                                    </x-filament::input.wrapper>
                                </label>
                            </div>
                        @endforeach
                    </div>

                    <div class="mt-4 border-t border-gray-200 pt-4 dark:border-white/10">
                        <x-filament::button type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save">{{ __('Save') }}</x-filament::button>
                    </div>
                </x-filament::section>
            @elseif ($state === 'mark')
                <x-filament::section :heading="__('This order is not marked Returned yet')">
                    <x-slot name="afterHeader">
                        <x-info-tip :text="__('The courier has not reported this order as returned. If the goods are really back (for example a customer brought them in), mark it Returned with a reason, then count the pieces.')" />
                    </x-slot>
                    <div class="flex flex-wrap items-end gap-3">
                        <label class="block min-w-[14rem] flex-1 text-sm">
                            <span class="font-medium">{{ __('Reason') }}</span>
                            <x-filament::input.wrapper class="mt-1">
                                <x-filament::input type="text" wire:model="reason" wire:keydown.enter="markReturned" autocomplete="off" />
                            </x-filament::input.wrapper>
                        </label>
                        <x-filament::button type="button" wire:click="markReturned" wire:loading.attr="disabled" wire:target="markReturned">{{ __('Mark as Returned') }}</x-filament::button>
                    </div>
                </x-filament::section>
            @elseif ($state === 'cancelled')
                <x-filament::section :heading="__('This order is cancelled')">
                    <x-slot name="afterHeader">
                        <x-info-tip :text="__('A cancelled order has no stock to check, its stock was released when it was cancelled. Scanning the parcel only marks it as received.')" />
                    </x-slot>
                    @if ($this->expectedParcels() > 0)
                        <x-filament::button type="button" wire:click="confirmParcel">{{ __('Mark parcel as received') }}</x-filament::button>
                    @else
                        <p class="text-sm">{{ __('No parcel of this order was waiting.') }}</p>
                    @endif
                </x-filament::section>
            @elseif ($state === 'checked')
                <x-filament::section :heading="__('Everything from this order is already checked back')">
                    @if ($this->expectedParcels() > 0)
                        <x-filament::button type="button" wire:click="confirmParcel">{{ __('Mark parcel as received') }}</x-filament::button>
                    @else
                        <p class="text-sm">{{ __('No parcel of this order was waiting.') }}</p>
                    @endif
                </x-filament::section>
            @else
                <x-filament::section :heading="__('This order cannot be returned from its stage')">
                    <p class="text-sm">{{ __('Open the order and use Change status.') }}</p>
                </x-filament::section>
            @endif
        @else
            <x-filament::section>
                <x-filament::empty-state icon="heroicon-o-arrow-uturn-left" :heading="__('Nothing scanned yet.')" :contained="false" />
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
