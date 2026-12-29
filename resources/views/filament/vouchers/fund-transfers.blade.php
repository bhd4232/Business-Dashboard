@php
    use App\Filament\Resources\Vouchers\VoucherResource;
    use App\Models\FundTransfer;
    use App\Models\Voucher;
    use App\Support\MoneyFormatter;

    $summary = $this->summary();
    $transfers = $this->transfers();
    $total = $this->totalTransfers();
    $statusLabel = $this->statusLabel();
    $canApprove = $this->canApproveTransfers();
@endphp

<x-filament-widgets::widget class="zz-ft-widget">
    <section class="zz-ft" aria-labelledby="zz-ft-title">
        <div class="zz-ft-head">
            <button
                type="button"
                class="zz-ft-toggle"
                wire:click="toggle"
                aria-expanded="{{ $isOpen ? 'true' : 'false' }}"
                aria-controls="zz-ft-body"
            >
                <span class="zz-ft-icon" aria-hidden="true">
                    <x-filament::icon icon="heroicon-o-arrows-right-left" class="h-4 w-4" />
                </span>

                <span class="zz-ft-title-wrap">
                    <span class="zz-ft-title" id="zz-ft-title">{{ __('Fund Transfers') }}</span>
                    <span class="zz-ft-summary">
                        <b>{{ __(':count pending', ['count' => \App\Support\BanglaDigits::numberFormat($summary['pending'])]) }}</b>
                        <span aria-hidden="true">·</span>
                        <span>{{ MoneyFormatter::screenCurrency($summary['pending_amount'], 'BDT') }}</span>
                        <span aria-hidden="true">·</span>
                        <span>{{ __(':count this month', ['count' => \App\Support\BanglaDigits::numberFormat($summary['month'])]) }}</span>
                    </span>
                </span>

                <span @class(['zz-ft-chevron', 'zz-ft-chevron-open' => $isOpen]) aria-hidden="true">
                    <x-filament::icon icon="heroicon-m-chevron-down" class="h-4 w-4" />
                </span>
            </button>

            <div class="zz-ft-head-actions">
                <x-info-tip :text="__('Move money between company accounts without leaving the Vouchers page.')" />

                @if ($statusLabel)
                    <span class="zz-ft-filter">
                        {{ $statusLabel }}
                        <button
                            type="button"
                            class="zz-ft-filter-clear"
                            wire:click="clearStatus"
                            aria-label="{{ __('Clear filter') }}"
                            title="{{ __('Clear filter') }}"
                        >
                            <x-filament::icon icon="heroicon-m-x-mark" class="h-3 w-3" />
                        </button>
                    </span>
                @endif

                @if ($this->canCreateTransfer())
                    <a
                        href="{{ VoucherResource::getUrl('create', ['type' => Voucher::FORM_TYPE_FUND_TRANSFER]) }}"
                        class="zz-ft-new"
                    >
                        <x-filament::icon icon="heroicon-m-plus" class="h-3.5 w-3.5" />
                        <span>{{ __('New transfer') }}</span>
                    </a>
                @endif
            </div>
        </div>

        <div id="zz-ft-body" class="zz-ft-body" @if (! $isOpen) hidden @endif>
            @forelse ($transfers as $transfer)
                @php
                    $status = __(FundTransfer::STATUSES[$transfer->status] ?? ucfirst((string) $transfer->status));
                    $tone = match ($transfer->status) {
                        FundTransfer::STATUS_APPROVED => 'ok',
                        FundTransfer::STATUS_REJECTED => 'bad',
                        default => 'warn',
                    };
                    $pending = $transfer->status === FundTransfer::STATUS_PENDING;
                @endphp

                <article class="zz-ft-row" wire:key="fund-transfer-{{ $transfer->getKey() }}">
                    <div class="zz-ft-id">
                        <b>{{ $transfer->transfer_number }}</b>
                        <span>
                            {{ $transfer->created_at?->localFormat('d M Y') }}
                            @if ($transfer->requester)
                                · {{ $transfer->requester->name }}
                            @endif
                        </span>
                    </div>

                    <div class="zz-ft-route">
                        <span>{{ $transfer->fromAccount?->name ?: '—' }}</span>
                        <x-filament::icon icon="heroicon-o-arrow-right" class="zz-ft-arrow" />
                        <span>{{ $transfer->toAccount?->name ?: '—' }}</span>
                    </div>

                    <div class="zz-ft-money">
                        <b>{{ MoneyFormatter::screenCurrency((float) $transfer->amount, 'BDT') }}</b>
                        @if ((float) $transfer->transaction_cost > 0)
                            <span>{{ __('Cost') }} {{ MoneyFormatter::screenCurrency((float) $transfer->transaction_cost, 'BDT') }}</span>
                        @endif
                    </div>

                    <span class="zz-ft-status zz-ft-status-{{ $tone }}">{{ $status }}</span>

                    <div class="zz-ft-actions">
                        @if ($pending && $canApprove)
                            <button
                                type="button"
                                class="zz-ft-approve"
                                wire:click="mountAction('approve', { transfer: {{ $transfer->getKey() }} })"
                            >
                                <x-filament::icon icon="heroicon-m-check" class="h-3.5 w-3.5" />
                                {{ __('Approve') }}
                            </button>

                            <x-filament::dropdown placement="bottom-end" teleport>
                                <x-slot name="trigger">
                                    <button
                                        type="button"
                                        class="zz-ft-more"
                                        aria-label="{{ __('More actions') }}"
                                        title="{{ __('More actions') }}"
                                    >
                                        <x-filament::icon icon="heroicon-m-ellipsis-horizontal" class="h-4 w-4" />
                                    </button>
                                </x-slot>

                                <x-filament::dropdown.list>
                                    <x-filament::dropdown.list.item
                                        icon="heroicon-m-x-mark"
                                        color="danger"
                                        x-on:click="close"
                                        wire:click="mountAction('reject', { transfer: {{ $transfer->getKey() }} })"
                                    >
                                        {{ __('Reject') }}
                                    </x-filament::dropdown.list.item>
                                </x-filament::dropdown.list>
                            </x-filament::dropdown>
                        @endif
                    </div>
                </article>
            @empty
                <div class="zz-ft-empty">
                    <x-filament::icon icon="heroicon-o-arrows-right-left" class="h-5 w-5" />
                    <span>{{ __('No fund transfers found.') }}</span>
                </div>
            @endforelse

            @if ($total > 5 && ! $showAll)
                <div class="zz-ft-footer">
                    <button type="button" wire:click="showAllTransfers">
                        {{ __('View all') }}
                        <span class="zz-ft-count">{{ $total }}</span>
                    </button>
                </div>
            @endif
        </div>
    </section>

    <x-filament-actions::modals />
</x-filament-widgets::widget>
