<x-filament-panels::page>
    @php
        $orders = $this->orders();
        $options = $this->stageOptions();
        $stages = \App\Support\Lang::map(\App\Models\Order::WORKFLOW_STAGES);
        $stageName = fn (string $stage): string => $stages[$stage] ?? __(str($stage)->headline()->toString());
        $number = fn (int $count): string => \App\Support\BanglaDigits::number($count);
    @endphp

    <div class="space-y-6">
        @include('filament.courier-scan.scanner', ['label' => __('Invoice number or parcel ID'), 'button' => __('Add')])

        <x-filament::section>
            @if ($orders->isEmpty())
                <x-filament::empty-state icon="heroicon-o-qr-code" :heading="__('Nothing scanned yet.')" :contained="false" />
            @else
                <div class="mb-2 flex items-center justify-between gap-3">
                    <p class="text-sm font-semibold">{{ __(':count parcel(s) scanned', ['count' => $number($orders->count())]) }}</p>
                    <x-filament::link tag="button" type="button" color="gray" size="sm" wire:click="clear">{{ __('Clear list') }}</x-filament::link>
                </div>

                <div class="divide-y divide-gray-200 dark:divide-white/10">
                    @foreach ($orders as $order)
                        @php $canMove = in_array($this->stage, $order->allowedForwardWorkflowStages(), true); @endphp
                        <div class="flex items-start gap-3 py-3" wire:key="scan-{{ $order->id }}">
                            <div class="min-w-0 flex-1">
                                <x-record-card
                                    :title="$order->order_number"
                                    :phone="$order->customer?->phone"
                                    :sub="$order->customer?->name ?? $order->customer_name"
                                >
                                    <div class="zz-rcard-meta">
                                        <x-filament::badge :color="$canMove ? 'gray' : 'danger'">{{ $stageName($order->workflowStage()) }}</x-filament::badge>
                                        @unless ($canMove)
                                            <span class="text-danger-600 dark:text-danger-400">{{ __('cannot move to :stage from here', ['stage' => $stageName($this->stage)]) }}</span>
                                        @endunless
                                    </div>
                                </x-record-card>
                            </div>
                            <x-filament::icon-button icon="heroicon-o-x-mark" color="gray" :label="__('Remove')" :tooltip="__('Remove')" wire:click="remove({{ $order->id }})" />
                        </div>
                    @endforeach
                </div>

                <div class="mt-2 flex flex-wrap items-center gap-3 border-t border-gray-200 pt-4 dark:border-white/10">
                    <span class="text-sm font-medium">{{ __('Move all to') }}</span>
                    <x-filament::input.wrapper class="min-w-[10rem]">
                        <x-filament::input.select wire:model.live="stage" :aria-label="__('Move all to')">
                            @foreach ($options as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                    <x-filament::button type="button" class="grow sm:grow-0" wire:click="move" wire:loading.attr="disabled" wire:target="move">{{ __('Move :count parcel(s)', ['count' => $number($orders->count())]) }}</x-filament::button>
                </div>
            @endif

            @if ($this->skipped !== [])
                <div class="mt-4 rounded-lg bg-warning-50 p-3 text-sm text-warning-800 dark:bg-warning-500/10 dark:text-warning-200">
                    <p class="font-medium">{{ __(':count order(s) were skipped:', ['count' => $number(count($this->skipped))]) }}</p>
                    <ul class="mt-1 list-disc pl-5">
                        @foreach ($this->skipped as $line)
                            <li>{{ $line }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
