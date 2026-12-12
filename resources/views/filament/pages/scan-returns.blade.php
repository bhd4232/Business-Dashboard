<x-filament-panels::page>
    @php
        $order = $this->order();
        $state = $this->state();
        $lines = $this->lines();
        $receipt = $this->receiptLines();
        $money = fn ($amount): string => number_format((float) $amount, 2);
    @endphp

    <div
        class="space-y-6"
        x-data="{
            camera: false,
            stream: null,
            timer: null,
            last: '',
            async start() {
                if (!('BarcodeDetector' in window)) {
                    alert(@js(__('This browser cannot read barcodes with the camera. Use a barcode scanner or type the number.')));
                    return;
                }
                try {
                    this.stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
                    this.camera = true;
                    await this.$nextTick();
                    this.$refs.video.srcObject = this.stream;
                    await this.$refs.video.play();
                    const detector = new BarcodeDetector({ formats: ['code_128', 'qr_code'] });
                    this.timer = setInterval(async () => {
                        const found = await detector.detect(this.$refs.video).catch(() => []);
                        if (found.length && found[0].rawValue !== this.last) {
                            this.last = found[0].rawValue;
                            $wire.set('code', this.last);
                            $wire.scan();
                        }
                    }, 400);
                } catch (error) {
                    this.stop();
                    alert(@js(__('The camera could not be opened.')));
                }
            },
            stop() {
                clearInterval(this.timer);
                if (this.stream) { this.stream.getTracks().forEach((track) => track.stop()); }
                this.stream = null;
                this.camera = false;
                this.last = '';
            },
        }"
        x-on:beforeunload.window="stop()"
    >
        <x-filament::section>
            <div class="flex flex-wrap items-end gap-3">
                <label class="block min-w-[14rem] flex-1 text-sm">
                    <span class="font-medium text-gray-700 dark:text-gray-200">{{ __('Invoice number or tracking code') }}</span>
                    <input
                        type="text"
                        wire:model="code"
                        wire:keydown.enter="scan"
                        autofocus
                        autocomplete="off"
                        inputmode="text"
                        placeholder="{{ __('Scan or type, then press Enter') }}"
                        class="mt-1 block w-full rounded-lg border-gray-300 text-sm dark:border-white/10 dark:bg-white/5"
                    >
                </label>
                <x-filament::button type="button" wire:click="scan">{{ __('Find') }}</x-filament::button>
                <x-filament::button type="button" color="gray" x-show="!camera" x-on:click="start()">{{ __('Use camera') }}</x-filament::button>
                <x-filament::button type="button" color="gray" x-show="camera" x-cloak x-on:click="stop()">{{ __('Stop camera') }}</x-filament::button>
            </div>
            <div x-show="camera" x-cloak class="mt-4">
                <video x-ref="video" playsinline muted class="max-h-64 w-full rounded-lg bg-black object-contain"></video>
            </div>
        </x-filament::section>

        @if ($order)
            <x-filament::section :heading="__('Invoice :number', ['number' => $order->order_number])">
                <x-slot name="afterHeader">
                    <div class="flex flex-wrap gap-2">
                        <x-filament::button tag="a" color="gray" size="sm" :href="$this->viewUrl()" target="_blank">{{ __('Open order') }}</x-filament::button>
                        <x-filament::button tag="a" color="gray" size="sm" :href="route('orders.pdf', $order)" target="_blank">{{ __('Invoice PDF') }}</x-filament::button>
                        <x-filament::button type="button" color="gray" size="sm" wire:click="forget">{{ __('Clear') }}</x-filament::button>
                    </div>
                </x-slot>

                <dl class="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <dt class="font-medium text-gray-500 dark:text-gray-400">{{ __('Customer') }}</dt>
                        <dd>{{ $order->customer?->name ?? $order->customer_name }}@if ($order->customer?->phone) · {{ $order->customer->phone }}@endif</dd>
                    </div>
                    <div>
                        <dt class="font-medium text-gray-500 dark:text-gray-400">{{ __('Stage') }}</dt>
                        <dd>{{ $this->stageLabel($order) }}</dd>
                    </div>
                    <div>
                        <dt class="font-medium text-gray-500 dark:text-gray-400">{{ __('Courier parcel') }}</dt>
                        <dd>
                            @if ($order->latestCourierBooking)
                                {{ $order->latestCourierBooking->provider?->name }} · {{ $order->latestCourierBooking->tracking_id }}
                                · {{ __(\App\Models\CourierBooking::STATUSES[$order->latestCourierBooking->status] ?? $order->latestCourierBooking->status) }}
                            @else
                                —
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="font-medium text-gray-500 dark:text-gray-400">{{ __('Total') }}</dt>
                        <dd>{{ $money($order->total_amount) }}</dd>
                    </div>
                </dl>

                <div class="mt-4 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 dark:border-white/10">
                                <th class="py-2 pe-3 font-medium">{{ __('Item') }}</th>
                                <th class="px-3 py-2 text-end font-medium">{{ __('Qty') }}</th>
                                <th class="px-3 py-2 text-end font-medium">{{ __('Price') }}</th>
                                <th class="px-3 py-2 text-end font-medium">{{ __('Subtotal') }}</th>
                                <th class="ps-3 py-2 text-end font-medium">{{ __('Already checked back') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($receipt as $row)
                                <tr class="border-b border-gray-100 dark:border-white/5">
                                    <td class="py-2 pe-3">{{ $row['label'] }}</td>
                                    <td class="px-3 py-2 text-end">{{ $row['quantity'] }}</td>
                                    <td class="px-3 py-2 text-end">{{ $money($row['unit_price']) }}</td>
                                    <td class="px-3 py-2 text-end">{{ $money($row['subtotal']) }}</td>
                                    <td class="ps-3 py-2 text-end">{{ $row['checked'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-filament::section>

            @if ($state === 'check')
                <x-filament::section :heading="__('Count what came back')">
                    <x-slot name="afterHeader">
                        <x-info-tip :text="__('Check what came back. For each item enter the pieces in good condition (they are added to stock) and the pieces that came back damaged (they are counted as customer-return damage and not added to stock). Pieces you leave out stay on this list, so you can do this in parts.')" />
                    </x-slot>

                    <div class="space-y-4">
                        @foreach ($lines as $line)
                            @php $key = $line['item']->getKey(); @endphp
                            <div class="grid items-end gap-3 sm:grid-cols-[1fr_8rem_8rem]" wire:key="count-{{ $key }}">
                                <div class="text-sm">
                                    <p class="font-semibold">{{ $line['label'] }}</p>
                                    {{-- info-tip:keep (live counts of this order's item, not an instruction) --}}
                                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Sold :sold, already checked :back, still to check :left.', ['sold' => $line['sold'], 'back' => $line['back'], 'left' => $line['remaining']]) }}</p>
                                </div>
                                <label class="block text-sm">
                                    <span class="font-medium">{{ __('Good pieces') }}</span>
                                    <input type="number" min="0" max="{{ $line['remaining'] }}" step="1" wire:model="counts.good_{{ $key }}" class="mt-1 block w-full rounded-lg border-gray-300 text-sm dark:border-white/10 dark:bg-white/5">
                                </label>
                                <label class="block text-sm">
                                    <span class="font-medium">{{ __('Damaged pieces') }}</span>
                                    <input type="number" min="0" max="{{ $line['remaining'] }}" step="1" wire:model="counts.damaged_{{ $key }}" class="mt-1 block w-full rounded-lg border-gray-300 text-sm dark:border-white/10 dark:bg-white/5">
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
                            <input type="text" wire:model="reason" wire:keydown.enter="markReturned" autocomplete="off" class="mt-1 block w-full rounded-lg border-gray-300 text-sm dark:border-white/10 dark:bg-white/5">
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
                <p class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">{{ __('Nothing scanned yet.') }}</p>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
