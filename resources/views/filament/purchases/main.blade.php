{{-- Purchase page, main column (owner request 2026-11-05): items, China to BD costs, costs after arrival. The shipments table sits right after this block, the note last. --}}
@php
    $d = $getLivewire()->purchaseView();
    $record = $getLivewire()->getRecord();
    $canEditSteps = $record->status !== \App\Models\Purchase::STATUS_CANCELLED
        && \App\Filament\Resources\Purchases\PurchaseResource::canEdit($record);
@endphp

<div class="zz-pv-stack">
    <section class="zz-pv-card">
        <h3 class="zz-pv-h"><span class="zz-pv-tile"><x-filament::icon icon="heroicon-o-map" class="zz-pv-i" /></span>{{ __('Import progress') }}@if ($canEditSteps)<x-info-tip :text="__('Press a finished step to correct its date or note.')" />@endif<span class="zz-pv-sp"></span><span class="zz-pv-muted zz-pv-small">{{ __(':warehouse warehouse', ['warehouse' => $d['warehouse'] ?? '—']) }}</span></h3>

        <ol class="zz-pv-flow">
            @foreach ($d['flow'] as $step)
                @php($editable = $canEditSteps && $step['state'] !== 'pending')
                <li>
                    @if ($editable)
                        <button type="button" class="zz-pv-step zz-pv-step-{{ $step['state'] }} zz-pv-step-edit" wire:click="mountAction('editStep', { step: '{{ $step['status'] }}' })" aria-label="{{ __('Edit the date: :step', ['step' => $step['label']]) }}">
                    @else
                        <span class="zz-pv-step zz-pv-step-{{ $step['state'] }}">
                    @endif
                        <span class="zz-pv-stepdot" aria-hidden="true"></span>
                        <span>{{ $step['label'] }}</span>
                        @if ($step['date'])<span class="zz-pv-stepdate">{{ $step['date'] }}</span>@endif
                        @if ($editable)<x-filament::icon icon="heroicon-o-pencil-square" class="zz-pv-stepedit" />@endif
                    @if ($editable)
                        </button>
                    @else
                        </span>
                    @endif
                </li>
            @endforeach
        </ol>

        @if ($d['history'] !== [])
            <details class="zz-pv-history">
                <summary>{{ __('Status history') }}</summary>
                <div class="zz-pv-kv">
                    @foreach ($d['history'] as $entry)
                        <div>
                            <span>
                                {{ $entry['to'] }}
                                @if ($entry['by'])<span class="zz-pv-muted zz-pv-small"> · {{ $entry['by'] }}</span>@endif
                                @if ($entry['note'])<span class="zz-pv-muted zz-pv-small"> · {{ $entry['note'] }}</span>@endif
                            </span>
                            <b class="zz-pv-muted zz-pv-small">{{ $entry['when'] }}</b>
                        </div>
                    @endforeach
                </div>
            </details>
        @endif
    </section>

    <section class="zz-pv-card">
        <h3 class="zz-pv-h"><span class="zz-pv-tile"><x-filament::icon icon="heroicon-o-shopping-bag" class="zz-pv-i" /></span>{{ __('Items') }} &middot; {{ \App\Support\BanglaDigits::numberFormat($d['itemCount']) }}</h3>

        {{-- wide screen: table --}}
        <div class="zz-pv-dk zz-pv-scroll">
            <table class="zz-pv-table">
                <thead>
                    <tr>
                        <th>{{ __('Product') }}</th>
                        <th class="zz-pv-n">{{ __('Qty') }}</th>
                        <th class="zz-pv-n">{{ __('Short') }}</th>
                        <th class="zz-pv-n">{{ __('Damaged') }}</th>
                        <th class="zz-pv-n">{{ __('Unit cost') }}</th>
                        <th class="zz-pv-n">{{ __('Subtotal') }}</th>
                        <th class="zz-pv-n">{{ __('Allocated cost') }}</th>
                        <th class="zz-pv-n">{{ __('Landed unit cost') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($d['items'] as $item)
                        <tr>
                            <td><b>{{ $item['name'] }}</b>@if ($item['sku'])<div class="zz-pv-muted zz-pv-small">{{ $item['sku'] }}</div>@endif</td>
                            <td class="zz-pv-n"><span class="zz-pv-qty">{{ \App\Support\BanglaDigits::numberFormat($item['quantity']) }}</span></td>
                            <td class="zz-pv-n">{{ $item['short'] ? \App\Support\BanglaDigits::numberFormat($item['short']) : '—' }}</td>
                            <td class="zz-pv-n">{{ $item['damaged'] ? \App\Support\BanglaDigits::numberFormat($item['damaged']) : '—' }}</td>
                            <td class="zz-pv-n">{{ $item['unit'] }}</td>
                            <td class="zz-pv-n"><b>{{ $item['subtotal'] }}</b></td>
                            <td class="zz-pv-n">{{ $item['allocated'] }}</td>
                            <td class="zz-pv-n"><b class="zz-pv-landed-ink">{{ $item['landed'] }}</b></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="zz-pv-muted">{{ __('No items yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- phone: one block per item --}}
        <div class="zz-pv-ph zz-pv-itemlist">
            @forelse ($d['items'] as $item)
                <div class="zz-pv-item">
                    <div class="zz-pv-row2"><b>{{ $item['name'] }}</b><b class="zz-pv-num">{{ $item['subtotal'] }}</b></div>
                    <div class="zz-pv-muted zz-pv-small">{{ __(':quantity pcs × :unit', ['quantity' => \App\Support\BanglaDigits::numberFormat($item['quantity']), 'unit' => $item['unit']]) }} &middot; {{ __('landed') }} <b class="zz-pv-landed-ink">{{ $item['landed'] }}</b></div>
                    @if ($item['short'] || $item['damaged'])
                        <div class="zz-pv-tags">
                            @if ($item['short'])<span class="zz-pv-chip zz-pv-chip-warn">{{ __(':count short', ['count' => \App\Support\BanglaDigits::numberFormat($item['short'])]) }}</span>@endif
                            @if ($item['damaged'])<span class="zz-pv-chip zz-pv-chip-warn">{{ __(':count damaged', ['count' => \App\Support\BanglaDigits::numberFormat($item['damaged'])]) }}</span>@endif
                        </div>
                    @endif
                </div>
            @empty
                <p class="zz-pv-muted">{{ __('No items yet.') }}</p>
            @endforelse
        </div>

        <div class="zz-pv-kv zz-pv-sum">
            <div><span>{{ __('Subtotal') }}</span><b>{{ $d['subtotal'] }}</b></div>
            @if ($d['hasChina'])
                <div><span>{{ __('China to BD costs') }}</span><b>{{ $d['chinaTotal'] }}</b></div>
            @endif
            <div><span>{{ __('Discount') }}</span><b>{{ $d['discount'] }}</b></div>
            <div><span>{{ __('VAT') }}</span><b>{{ $d['vat'] }}</b></div>
            <div class="zz-pv-grand"><span>{{ __('Total amount') }}</span><b>{{ $d['total'] }}</b></div>
        </div>
    </section>

    <section class="zz-pv-card">
        <h3 class="zz-pv-h"><span class="zz-pv-tile"><x-filament::icon icon="heroicon-o-truck" class="zz-pv-i" /></span>{{ __('China to BD costs') }}<span class="zz-pv-sp"></span><span class="zz-pv-num zz-pv-strong">{{ $d['chinaTotal'] }}</span></h3>
        @if ($d['hasChina'])
            <div class="zz-pv-costgrid">
                @foreach ($d['costs'] as $cost)
                    <div class="zz-pv-kv"><div><span>{{ $cost['label'] }}</span><b>{{ $cost['amount'] }}</b></div></div>
                @endforeach
            </div>
        @else
            <p class="zz-pv-muted zz-pv-small">{{ __('No China to BD costs entered.') }}</p>
        @endif
        <div class="zz-pv-landed"><span>{{ __('Landed cost total (subtotal + China to BD)') }}</span><b>{{ $d['landedTotal'] }}</b></div>
    </section>

    @if ($d['afterCosts'] !== [])
        <section class="zz-pv-card">
            <h3 class="zz-pv-h"><span class="zz-pv-tile"><x-filament::icon icon="heroicon-o-arrow-up" class="zz-pv-i" /></span>{{ __('Costs after arrival') }}</h3>
            <div class="zz-pv-kv">
                @foreach ($d['afterCosts'] as $cost)
                    <div><span>{{ $cost['product'] }} &middot; {{ $cost['label'] }}</span><b>{{ $cost['amount'] }}</b></div>
                @endforeach
            </div>
            <p class="zz-pv-muted zz-pv-small zz-pv-foot">{{ __('These feed the Supplier Report and do not change the purchase total.') }}</p>
        </section>
    @endif
</div>
