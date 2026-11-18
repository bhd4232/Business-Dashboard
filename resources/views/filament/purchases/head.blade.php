{{--
    Purchase page header (owner request 2026-11-05, design approved). Wide screen: breadcrumb, number, chips and ONE action
    row (Generate PI / CI / PL, Edit, Mark as received, ⋯ menu). Phone: a compact card with the number, the document chips and
    a ⋯ button that opens the actions sheet. The buttons are the page's own header actions (ViewPurchase::getHeaderActions()),
    so every rule and pop-up stays the same. CSS: resources/css/filament/admin/theme.css (.zz-pv-*).
--}}
@php
    use App\Filament\Resources\Purchases\PurchaseResource;

    $livewire = $getLivewire();
    $purchase = $livewire->getRecord();
    $d = $livewire->purchaseView();
    $canEdit = PurchaseResource::canEdit($purchase);
    $canCancel = ! in_array($d['status'], ['received', 'cancelled'], true) && $canEdit;
    $hasMenu = $d['lcUrl'] || $canCancel;
    $printIcon = 'heroicon-o-printer';
@endphp

<div class="zz-pv-band" x-data="{ more: false, sheet: false }" x-on:keydown.escape.window="more = false; sheet = false" x-on:click.outside="more = false" x-on:zz-pv-sheet.window="sheet = true">
    {{-- wide screen --}}
    <div class="zz-pv-dk">
        <div class="zz-pv-crumbs">
            <span>{{ __('Purchasing') }}</span>
            <x-filament::icon icon="heroicon-m-chevron-right" class="zz-pv-i zz-pv-xs" />
            <a href="{{ PurchaseResource::getUrl('index') }}">{{ __('Purchases') }}</a>
            <x-filament::icon icon="heroicon-m-chevron-right" class="zz-pv-i zz-pv-xs" />
            <span>{{ $d['number'] }}</span>
        </div>

        <div class="zz-pv-headrow">
            <div class="zz-pv-titleblock">
                <h2>{{ $d['number'] }}</h2>
                <div class="zz-pv-sub">{{ __('Purchase date') }}: {{ $d['date'] }} &middot; {{ $d['supplier']['name'] }}</div>
                <div class="zz-pv-chips">
                    <span class="zz-pv-hchip {{ $d['statusTone'] ? 'zz-pv-hchip-'.$d['statusTone'] : '' }}">{{ $d['statusLabel'] }}</span>
                    <span class="zz-pv-hchip">{{ __(':count items', ['count' => $d['itemCount']]) }} &middot; {{ __(':count pcs', ['count' => \App\Support\BanglaDigits::numberFormat($d['qtyTotal'])]) }}</span>
                    @foreach ($d['documents'] as $doc)
                        <span class="zz-pv-hchip {{ $doc['set'] ? 'zz-pv-hchip-set' : 'zz-pv-hchip-warn' }}">{{ $doc['set'] ? __(':document set', ['document' => $doc['label']]) : __(':document not set', ['document' => $doc['label']]) }}</span>
                    @endforeach
                </div>
            </div>

            <div class="zz-pv-bar">
                <div class="zz-pv-seg" role="group" aria-label="{{ __('Trade documents') }}">
                    @foreach (['pi' => 'Proforma Invoice', 'ci' => 'Commercial Invoice', 'pl' => 'Packing List'] as $type => $title)
                        <button type="button" wire:click="mountAction('generate_{{ $type }}')" class="zz-pv-btn" title="{{ __($title) }}">
                            <x-filament::icon :icon="$printIcon" class="zz-pv-i zz-pv-sm" />{{ __('Generate :type', ['type' => strtoupper($type)]) }}
                            @if (in_array($type, ['ci', 'pl'], true) && ! $d['canCommercial'])<x-filament::icon icon="heroicon-m-lock-closed" class="zz-pv-i zz-pv-xs zz-pv-lock" />@endif
                        </button>
                    @endforeach
                </div>

                @if ($canEdit)
                    <a href="{{ PurchaseResource::getUrl('edit', ['record' => $purchase]) }}" class="zz-pv-btn zz-pv-pri">
                        <x-filament::icon icon="heroicon-o-pencil-square" class="zz-pv-i zz-pv-sm" />{{ __('Edit') }}
                    </a>
                @endif

                @if ($d['canAdvance'] && $canEdit)
                    <button type="button" wire:click="mountAction('advanceStatus')" class="zz-pv-btn zz-pv-ok">
                        <x-filament::icon icon="heroicon-o-arrow-right-circle" class="zz-pv-i zz-pv-sm" />{{ __('Move to :status', ['status' => $d['nextStatusLabel']]) }}
                    </button>
                @endif

                @if ($hasMenu)
                    <div class="zz-pv-menuwrap">
                        <button type="button" class="zz-pv-btn zz-pv-ico" x-on:click="more = ! more" x-bind:aria-expanded="more" aria-haspopup="menu" aria-label="{{ __('More actions') }}" title="{{ __('More actions') }}">
                            <x-filament::icon icon="heroicon-o-ellipsis-horizontal" class="zz-pv-i" />
                        </button>
                        <div class="zz-pv-menu" role="menu" x-show="more" x-cloak x-transition.opacity.duration.100ms>
                            @if ($d['lcUrl'])
                                <a href="{{ $d['lcUrl'] }}" target="_blank" rel="noopener" role="menuitem" class="zz-pv-mi">
                                    <x-filament::icon icon="heroicon-o-document-text" class="zz-pv-i zz-pv-sm" />{{ __('Open LC file') }}
                                </a>
                            @endif
                            @if ($d['lcUrl'] && $canCancel)
                                <div class="zz-pv-msep"></div>
                            @endif
                            @if ($canCancel)
                                <button type="button" wire:click="mountAction('cancelPurchase')" x-on:click="more = false" role="menuitem" class="zz-pv-mi zz-pv-danger">
                                    <x-filament::icon icon="heroicon-o-x-mark" class="zz-pv-i zz-pv-sm" />{{ __('Cancel purchase') }}
                                </button>
                            @endif
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- phone --}}
    <div class="zz-pv-ph">
        <div class="zz-pv-phtop">
            <a href="{{ PurchaseResource::getUrl('index') }}" class="zz-pv-ghost" aria-label="{{ __('Back to purchases') }}"><x-filament::icon icon="heroicon-o-chevron-left" class="zz-pv-i" /></a>
            <div class="zz-pv-phtitle">
                <span>{{ __('Purchase') }} &middot; {{ $d['date'] }}</span>
                <b>{{ $d['number'] }}</b>
            </div>
            <button type="button" class="zz-pv-ghost" x-on:click="sheet = true" aria-haspopup="dialog" aria-label="{{ __('More actions') }}"><x-filament::icon icon="heroicon-o-ellipsis-horizontal" class="zz-pv-i" /></button>
        </div>
        <div class="zz-pv-chips">
            <span class="zz-pv-hchip {{ $d['statusTone'] ? 'zz-pv-hchip-'.$d['statusTone'] : '' }}">{{ $d['statusLabel'] }}</span>
            @foreach ($d['documents'] as $doc)
                <span class="zz-pv-hchip {{ $doc['set'] ? 'zz-pv-hchip-set' : 'zz-pv-hchip-warn' }}" aria-label="{{ $doc['set'] ? __(':document set', ['document' => $doc['label']]) : __(':document not set', ['document' => $doc['label']]) }}">{{ $doc['label'] }} {{ $doc['set'] ? '✓' : '–' }}</span>
            @endforeach
        </div>
    </div>

    {{-- phone: actions sheet --}}
    <div class="zz-pv-sheet-wrap zz-pv-ph" x-show="sheet" x-cloak x-transition.opacity.duration.100ms role="dialog" aria-modal="true" aria-label="{{ __('Purchase actions') }}">
        <div class="zz-pv-scrim" x-on:click="sheet = false"></div>
        <div class="zz-pv-sheet">
            <div class="zz-pv-grab"></div>
            <h4>{{ __('Trade documents') }}</h4>
            @foreach (['pi' => 'Proforma Invoice', 'ci' => 'Commercial Invoice', 'pl' => 'Packing List'] as $type => $title)
                <button type="button" wire:click="mountAction('generate_{{ $type }}')" x-on:click="sheet = false" class="zz-pv-row">
                    <span class="zz-pv-ic"><x-filament::icon :icon="$printIcon" class="zz-pv-i zz-pv-sm" /></span>
                    <span>{{ __('Generate :type', ['type' => strtoupper($type)]) }}<small>{{ __($title) }}</small></span>
                </button>
            @endforeach
            @if ($canEdit || $hasMenu)
                <div class="zz-pv-msep"></div>
                <h4>{{ __('Purchase') }}</h4>
            @endif
            @if ($canEdit)
                <a href="{{ PurchaseResource::getUrl('edit', ['record' => $purchase]) }}" class="zz-pv-row">
                    <span class="zz-pv-ic"><x-filament::icon icon="heroicon-o-pencil-square" class="zz-pv-i zz-pv-sm" /></span><span>{{ __('Edit purchase') }}</span>
                </a>
            @endif
            @if ($d['canAdvance'] && $canEdit)
                <button type="button" wire:click="mountAction('advanceStatus')" x-on:click="sheet = false" class="zz-pv-row zz-pv-tone-ok">
                    <span class="zz-pv-ic"><x-filament::icon icon="heroicon-o-arrow-right-circle" class="zz-pv-i zz-pv-sm" /></span><span>{{ __('Move to :status', ['status' => $d['nextStatusLabel']]) }}</span>
                </button>
            @endif
            @if ($d['isDraft'] && $canEdit)
                <button type="button" x-on:click="sheet = false; Livewire.dispatch('zz-purchase-add-shipment')" class="zz-pv-row">
                    <span class="zz-pv-ic"><x-filament::icon icon="heroicon-o-truck" class="zz-pv-i zz-pv-sm" /></span><span>{{ __('Add shipment plan') }}</span>
                </button>
            @endif
            @if ($d['lcUrl'])
                <a href="{{ $d['lcUrl'] }}" target="_blank" rel="noopener" class="zz-pv-row">
                    <span class="zz-pv-ic"><x-filament::icon icon="heroicon-o-document-text" class="zz-pv-i zz-pv-sm" /></span><span>{{ __('Open LC file') }}</span>
                </a>
            @endif
            @if ($canCancel)
                <button type="button" wire:click="mountAction('cancelPurchase')" x-on:click="sheet = false" class="zz-pv-row zz-pv-tone-bad">
                    <span class="zz-pv-ic"><x-filament::icon icon="heroicon-o-x-mark" class="zz-pv-i zz-pv-sm" /></span><span>{{ __('Cancel purchase') }}</span>
                </button>
            @endif
        </div>
    </div>
</div>
