{{--
    Purchase page, side cards (owner request 2026-11-05). Wide screen ($part = 'all'): payment, supplier, document tracking and
    trade details in one column that stays in view. Phone: 'top' (payment, the Documents / Edit / Received buttons, supplier)
    sits under the header, 'bottom' (document tracking, trade details) after the shipments.
--}}
@php
    use App\Filament\Resources\Purchases\PurchaseResource;

    $livewire = $getLivewire();
    $purchase = $livewire->getRecord();
    $d = $livewire->purchaseView();
    $canEdit = PurchaseResource::canEdit($purchase);
    $part = $part ?? 'all';
    $supplier = $d['supplier'];
@endphp

<div class="zz-pv-stack">
    @if (in_array($part, ['all', 'top'], true))
        <section class="zz-pv-pay">
            <div class="zz-pv-row2 zz-pv-paytop"><span class="zz-pv-lbl">{{ __('Total amount') }}</span><span class="zz-pv-lbl">{{ __('Payment') }}</span></div>
            <div class="zz-pv-bigtotal">{{ $d['total'] }}</div>
            <div class="zz-pv-meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $d['paidPercent'] }}" aria-label="{{ __('Paid share') }}"><i style="width: {{ $d['paidPercent'] }}%"></i></div>
            <div class="zz-pv-two">
                <div><div class="zz-pv-lbl">{{ __('Paid') }}</div><b class="zz-pv-good">{{ $d['paid'] }}</b></div>
                <div><div class="zz-pv-lbl">{{ __('Due') }}</div><b class="zz-pv-due">{{ $d['due'] }}</b></div>
            </div>
        </section>
    @endif

    @if ($part === 'top')
        <div class="zz-pv-trio">
            <button type="button" class="zz-pv-btn" x-data x-on:click="$dispatch('zz-pv-sheet')">
                <x-filament::icon icon="heroicon-o-printer" class="zz-pv-i zz-pv-sm" />{{ __('Documents') }}
            </button>
            @if ($canEdit)
                <a href="{{ PurchaseResource::getUrl('edit', ['record' => $purchase]) }}" class="zz-pv-btn zz-pv-pri">
                    <x-filament::icon icon="heroicon-o-pencil-square" class="zz-pv-i zz-pv-sm" />{{ __('Edit') }}
                </a>
            @endif
            @if ($d['canAdvance'] && $canEdit)
                <button type="button" wire:click="mountAction('advanceStatus')" class="zz-pv-btn zz-pv-ok">
                    <x-filament::icon icon="heroicon-o-arrow-right-circle" class="zz-pv-i zz-pv-sm" />{{ $d['nextStatusLabel'] }}
                </button>
            @endif
        </div>
    @endif

    @if (in_array($part, ['all', 'top'], true))
        <section class="zz-pv-card">
            <h3 class="zz-pv-h"><span class="zz-pv-tile"><x-filament::icon icon="heroicon-o-user" class="zz-pv-i" /></span>{{ __('Supplier') }}</h3>
            <div class="zz-pv-cust">
                <div class="zz-pv-av" aria-hidden="true">{{ $supplier['initials'] }}</div>
                <div class="zz-pv-custname">
                    @if ($supplier['url'])<a href="{{ $supplier['url'] }}">{{ $supplier['name'] }}</a>@else<strong>{{ $supplier['name'] }}</strong>@endif
                    @if ($supplier['phone'])<div class="zz-pv-muted">{{ $supplier['phone'] }}</div>@endif
                </div>
            </div>
            @if ($supplier['tel'] || $supplier['url'])
                <div class="zz-pv-acts">
                    @if ($supplier['tel'])
                        <a href="{{ $supplier['tel'] }}" class="zz-pv-btn zz-pv-sm"><x-filament::icon icon="heroicon-o-phone" class="zz-pv-i zz-pv-sm" />{{ __('Call') }}</a>
                    @endif
                    @if ($supplier['url'])
                        <a href="{{ $supplier['url'] }}" class="zz-pv-btn zz-pv-sm">{{ __('Open supplier') }}</a>
                    @endif
                </div>
            @endif
        </section>
    @endif

    @if (in_array($part, ['all', 'bottom'], true))
        <section class="zz-pv-card">
            <h3 class="zz-pv-h"><span class="zz-pv-tile"><x-filament::icon icon="heroicon-o-clipboard-document-list" class="zz-pv-i" /></span>{{ __('Document tracking') }}</h3>
            <div class="zz-pv-docs">
                @foreach ($d['documents'] as $key => $doc)
                    <div class="zz-pv-docrow">
                        <span class="zz-pv-tag {{ $doc['set'] ? 'zz-pv-tag-on' : '' }}">{{ $doc['label'] }}</span>
                        <div class="zz-pv-docbody">
                            @if ($doc['set'])
                                <b>{{ $doc['number'] }}</b>
                                @if ($doc['date'])<div class="zz-pv-muted zz-pv-small">{{ $doc['date'] }}</div>@endif
                            @else
                                <span class="zz-pv-muted">{{ __('Not set') }}</span>
                                @if ($key !== 'lc')<div class="zz-pv-muted zz-pv-small">{{ __('Filled when you generate it') }}</div>@endif
                            @endif
                        </div>
                        @if ($key === 'lc')
                            @if ($d['lcUrl'])<a href="{{ $d['lcUrl'] }}" target="_blank" rel="noopener" class="zz-pv-link">{{ __('LC file') }}</a>@endif
                        @else
                            <button type="button" wire:click="mountAction('generate_{{ $key }}')" class="zz-pv-btn zz-pv-ico zz-pv-sm" aria-label="{{ __('Generate :type', ['type' => strtoupper($key)]) }}">
                                <x-filament::icon icon="heroicon-o-printer" class="zz-pv-i zz-pv-sm" />
                                @if (in_array($key, ['ci', 'pl'], true) && ! $d['canCommercial'])<x-filament::icon icon="heroicon-m-lock-closed" class="zz-pv-i zz-pv-xs zz-pv-lock" />@endif
                            </button>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>

        <section class="zz-pv-card">
            <h3 class="zz-pv-h">
                <span class="zz-pv-tile"><x-filament::icon icon="heroicon-o-paper-clip" class="zz-pv-i" /></span>{{ __('Import papers') }}
                <x-info-tip :text="__('The bank\'s LC or TT copy and the documents the factory sends. They can also be added from the mobile app, or saved there from an e-mail.')" />
            </h3>
            @if ($d['papers'] === [])
                <div class="zz-pv-muted">{{ __('No papers yet.') }}</div>
            @else
                <div class="zz-pv-docs">
                    @foreach ($d['papers'] as $paper)
                        <div class="zz-pv-docrow">
                            <span class="zz-pv-tag zz-pv-tag-on">{{ $paper['kind'] }}</span>
                            <div class="zz-pv-docbody">
                                <a href="{{ $paper['url'] }}" target="_blank" rel="noopener" class="zz-pv-link">{{ $paper['name'] }}</a>
                                <div class="zz-pv-muted zz-pv-small">{{ collect([$paper['by'], $paper['date'], $paper['fromEmail'] ? __('from e-mail') : null])->filter()->implode(' · ') }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
            @if ($canEdit)
                <div class="zz-pv-acts">
                    <button type="button" wire:click="mountAction('uploadPaper')" class="zz-pv-btn zz-pv-sm">
                        <x-filament::icon icon="heroicon-o-arrow-up-tray" class="zz-pv-i zz-pv-sm" />{{ __('Upload paper') }}
                    </button>
                </div>
            @endif
        </section>

        <section class="zz-pv-card">
            <h3 class="zz-pv-h"><span class="zz-pv-tile"><x-filament::icon icon="heroicon-o-globe-alt" class="zz-pv-i" /></span>{{ __('Trade details') }}</h3>
            <div class="zz-pv-kv">
                @foreach ($d['trade'] as $label => $value)
                    <div><span>{{ $label }}</span><b>{{ $value }}</b></div>
                @endforeach
            </div>
        </section>
    @endif
</div>
