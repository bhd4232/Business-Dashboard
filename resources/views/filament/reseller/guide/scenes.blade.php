{{--
    The drawn portal screens the video guide plays on (App\Support\ResellerPortalGuide, owner request 2026-11-09).
    One <template> per screen; the player copies it into the phone. Everything on it is an example, never the
    reseller's own data. $currency = the store's currency code.
--}}
@php
    $m = fn (float|int $amount): string => \App\Support\MoneyFormatter::currency($amount, $currency);
    $tabs = ['dash' => __('Dashboard'), 'prod' => __('Products'), 'ord' => __('Orders'), 'earn' => __('Earnings')];
    $scenes = [
        'dash' => 'dash', 'store' => '', 'products' => 'prod', 'products-bulk' => 'prod', 'products-open' => 'prod', 'create1' => '', 'create2' => '', 'create2b' => '', 'create3' => '', 'create3b' => '', 'create4' => '', 'create5' => '',
        'orders' => 'ord', 'fraud' => '', 'payout' => 'earn', 'profile' => '', 'earn' => 'earn', 'wd' => 'earn', 'outro' => 'dash',
    ];
@endphp
@foreach ($scenes as $scene => $active)
    <template data-rg-scene="{{ $scene }}">
        <div class="rg-top"><span class="rg-mut">☰</span><span class="rg-row"><span class="rg-pill">{{ $m(0) }}</span><span class="rg-av">{{ \Illuminate\Support\Str::of(__('My Shop'))->substr(0, 2)->upper() }}</span></span></div>
        <div class="rg-pg">
            @switch($scene)
                @case('dash')
                    <div class="rg-h">{{ __('Dashboard') }}</div>
                    <div class="rg-card" id="rg-first">
                        <h4>{{ __('Get started') }}</h4>
                        <div class="rg-mut rg-sm">{{ __(':done of :total steps done', ['done' => 1, 'total' => 4]) }}</div>
                        <div class="rg-meter"><i style="width:25%"></i></div>
                        @foreach ([[__('Name your store'), __('Your customers see this name, not ours.'), true], [__('Add products to your store'), __('Pick what you sell and set your prices.'), false], [__('Add a payout account'), __('This is where your profit is sent when you withdraw.'), false], [__('Get your first order'), __('Share your store link, or create an order yourself.'), false]] as [$t, $d, $ok])
                            <div @class(['rg-step', 'ok' => $ok])><span class="rg-ck">✓</span><div><b>{{ $t }}</b><small>{{ $d }}</small></div></div>
                        @endforeach
                    </div>
                    <div class="rg-row" id="rg-quick"><span class="rg-btn">{{ __('Create order') }}</span><span class="rg-btn out">{{ __('Share store') }}</span></div>
                    @break
                @case('store')
                    <div class="rg-h">{{ __('My Store') }}</div>
                    <div class="rg-card" id="rg-link"><span class="rg-chip ok">{{ __('Live') }}</span> <span class="rg-mut">{{ __('Your store is live at:') }}</span><div class="rg-strong">example.com/store/my-shop</div><div class="rg-row"><span class="rg-btn out">{{ __('Copy link') }}</span><span class="rg-btn">{{ __('Share store') }}</span></div></div>
                    <div class="rg-card"><h4>{{ __('Store details') }}</h4><span class="rg-lbl">{{ __('Store name') }}</span>
                        <div class="rg-in" id="rg-name"><span class="rg-mut" data-rg-hint>{{ __('My Shop') }}</span><span class="rg-typed" data-rg-type="name">{{ __('My Shop') }}</span></div>
                        <span class="rg-lbl">{{ __('Logo') }}</span><div class="rg-in rg-mut rg-dash">{{ __('Drag & Drop your files or Browse') }}</div></div>
                    <div class="rg-btn wide">{{ __('Save changes') }}</div>
                    @break
                @case('products')
                    <div class="rg-card rg-hero"><div class="rg-h" style="margin:0">{{ __('Products') }}</div><div class="rg-in rg-white" id="rg-search"><span data-rg-hint>{{ __('Search name or SKU...') }}</span><span class="rg-typed" data-rg-type="s1" style="color:#111">{{ __('Wireless earbuds') }}</span></div></div>
                    @foreach ([[__('Wireless earbuds'), 340, 450], [__('Phone cover'), 100, 180], [__('Smart watch'), 1200, 1600]] as $k => [$name, $cost, $price])
                        <div class="rg-card rg-row rg-sb" id="rg-p{{ $k }}"><span class="rg-row"><span class="rg-thumb"></span><span><b>{{ $name }}</b><div class="rg-mut rg-sm">{{ __('Suggested price') }} {{ $m($price) }} · {{ __('Your cost') }} {{ $m($cost) }}</div><span class="rg-green rg-sm" data-rg-profit style="visibility:hidden">+{{ $m($price - $cost) }}</span></span></span><span class="rg-sw" id="rg-sw{{ $k }}"></span></div>
                    @endforeach
                    @break
                @case('products-bulk')
                    <div class="rg-card rg-hero"><div class="rg-row rg-sb"><div class="rg-h" style="margin:0">{{ __('Products') }}</div><span class="rg-btn out" style="color:inherit;border-color:currentColor">{{ __('Done') }}</span></div></div>
                    @foreach ([[__('Wireless earbuds'), true], [__('Phone cover'), true], [__('Smart watch'), false]] as [$name, $tick])
                        <div class="rg-card rg-row"><span @class(['rg-cb', 'on' => $tick])>{{ $tick ? '✓' : '' }}</span><span class="rg-thumb"></span><b>{{ $name }}</b></div>
                    @endforeach
                    <div class="rg-bulk" id="rg-bulkbar"><b style="flex:1 0 100%">{{ __(':count selected', ['count' => 2]) }}</b><span class="rg-bulkb">{{ __('Set price = suggested + %') }}</span><span class="rg-bulkb on">{{ __('Add to store') }}</span></div>
                    @break
                @case('products-open')
                    <div class="rg-card rg-hero"><div class="rg-h" style="margin:0">{{ __('Products') }}</div></div>
                    <div class="rg-card">
                        <div class="rg-row rg-sb" id="rg-prow"><span class="rg-row"><span class="rg-thumb"></span><b>{{ __('Wireless earbuds') }}</b></span><span class="rg-mut">⌃</span></div>
                        <div class="rg-row rg-sb rg-mut rg-sm" style="margin:.4rem 0"><span>{{ __('Suggested :amount', ['amount' => $m(450)]) }}</span><span>{{ __('You pay the store :amount', ['amount' => $m(340)]) }}</span></div>
                        <div id="rg-price"><span class="rg-lbl" style="margin:0 0 3px">{{ __('Your price') }}</span>
                            <div class="rg-st"><span class="rg-stb">−</span><span class="rg-stv" data-rg-v1="{{ $m(460) }}" data-rg-v2="{{ $m(540) }}">{{ $m(450) }}</span><span class="rg-stb">+</span></div></div>
                        <div class="rg-row" id="rg-chips" style="margin-top:.45rem"><span class="rg-pc">+10%</span><span class="rg-pc" data-rg-pc20>+20%</span><span class="rg-pc">+30%</span><span class="rg-pc" style="flex:1.6">{{ __('= Suggested') }}</span></div>
                        <div class="rg-gain"><span class="rg-sm">{{ __('Your profit per unit') }}</span><b data-rg-v1="{{ $m(120) }}" data-rg-v2="{{ $m(200) }}">{{ $m(110) }}</b></div>
                        <div class="rg-acts">
                            <div class="rg-share2" id="rg-share"><span class="rg-act"><i>↗</i>{{ __('WhatsApp') }}</span><span class="rg-act"><i>⧉</i>{{ __('Copy link') }}</span></div>
                            <span class="rg-act" id="rg-photos"><i>↓</i>{{ __('Photos') }}</span>
                            <span class="rg-act"><i>◉</i>{{ __('Details') }}</span>
                        </div>
                    </div>
                    @break
                @case('create1')
                    <div class="rg-h">{{ __('Create order') }}</div>
                    <div class="rg-card" id="rg-method"><h4>{{ __('Delivery method') }}</h4>
                        @foreach ([['store', __('The store delivers'), __('Cash on delivery. The store collects the money from your customer and makes your profit payable.'), true], ['own', __('My own courier'), __('I pay the full amount in advance and send the parcel with my own courier.'), false], ['zero', __('Zero condition'), __('My customer already paid. I pay the store price and the delivery charge in advance and the store delivers with nothing to collect.'), false]] as [$key, $t, $d, $sel])
                            <div id="rg-r-{{ $key }}" @class(['rg-radio', 'sel' => $sel])><i></i><div><b>{{ $t }}</b><small>{{ $d }}</small></div></div>
                        @endforeach
                    </div>
                    @break
                @case('create2')
                    <div class="rg-h">{{ __('Create order') }}</div>
                    <div class="rg-card" id="rg-customer"><h4>{{ __('Customer') }}</h4>
                        <span class="rg-lbl">{{ __('Customer name') }}</span><div class="rg-in"><span class="rg-typed" data-rg-type="c1">{{ __('Karim Uddin') }}</span></div>
                        <span class="rg-lbl">{{ __('Phone') }}</span><div class="rg-in"><span class="rg-typed" data-rg-type="c2">01712345678</span></div>
                        <span class="rg-lbl">{{ __('Delivery address') }}</span><div class="rg-in" style="min-height:3rem"><span class="rg-typed wrap" data-rg-type="c3">{{ __('Mirpur 10, Dhaka') }}</span></div></div>
                    @break
                @case('create2b')
                    <div class="rg-h">{{ __('Create order') }}</div>
                    <div class="rg-card"><h4>{{ __('Customer') }}</h4>
                        <span class="rg-lbl">{{ __('Customer name') }}</span><div class="rg-in">{{ __('Karim Uddin') }}</div>
                        <span class="rg-lbl">{{ __('Phone') }}</span><div class="rg-in">01712345678</div>
                        <div class="rg-fraud" id="rg-fraudcard" data-rg-fraud><b class="rg-green">✓ {{ __('Safe') }} — {{ __(':ratio% delivered', ['ratio' => '92.0']) }}</b><div class="rg-sm">{{ __('Total Parcels') }}: 25 · <span class="rg-green">{{ __('Delivered') }}: 23</span> · {{ __('Cancelled') }}: 2</div></div>
                        <div id="rg-addr"><span class="rg-lbl">{{ __('Delivery address') }}</span><div class="rg-in">{{ __('Mirpur 10, Dhaka') }}</div>
                            <span class="rg-lbl">{{ __('Note (optional)') }}</span><div class="rg-in rg-mut">{{ __('Any instruction for the courier') }}</div></div></div>
                    @break
                @case('create3b')
                    <div class="rg-h">{{ __('Create order') }}</div>
                    <div class="rg-card"><h4>{{ __('Products') }}</h4>
                        <div class="rg-in" id="rg-prod">{{ __('Choose a product') }} ▾</div>
                        <div class="rg-menu">
                            @foreach ([[__('Wireless earbuds'), 12], [__('Phone cover'), 40], [__('Smart watch'), 0]] as [$name, $stock])
                                <div @class(['off' => $stock === 0])>{{ $name }} ({{ $stock === 0 ? __('Out of stock') : __('Stock').': '.$stock }})</div>
                            @endforeach
                        </div>
                        <div id="rg-opt"><span class="rg-lbl">{{ __('Option') }}</span>
                            <div class="rg-menu" style="margin-top:3px">
                                @foreach ([[__('Black'), 8], [__('White'), 0]] as [$name, $stock])
                                    <div @class(['off' => $stock === 0])>{{ $name }} ({{ $stock === 0 ? __('Out of stock') : __('Stock').': '.$stock }})</div>
                                @endforeach
                            </div></div></div>
                    @break
                @case('create5')
                    <div class="rg-h">{{ __('Create order') }}</div>
                    <div class="rg-card" id="rg-advance"><h4>4 · {{ __('Advance payment') }}</h4>
                        <span class="rg-lbl">{{ __('Paid to') }}</span><div class="rg-in">bKash · 01712-345678</div>
                        <span class="rg-lbl">{{ __('Paid from (number or account)') }}</span><div class="rg-in">01812345678</div>
                        <span class="rg-lbl">{{ __('Transaction ID') }}</span><div class="rg-in">8N7A6D5E4C</div></div>
                    <div class="rg-card" id="rg-amount"><span class="rg-lbl" style="margin-top:0">{{ __('Amount sent') }}</span><div class="rg-in rg-mut">{{ $m(1010) }}</div></div>
                    @break
                @case('create3')
                    <div class="rg-h">{{ __('Create order') }}</div>
                    <div class="rg-card"><h4>{{ __('Products') }}</h4>
                        <div id="rg-line"><div class="rg-row"><span class="rg-thumb"></span><div class="rg-in" style="flex:1;margin:0">{{ __('Wireless earbuds') }}</div></div>
                            <div class="rg-row" style="margin-top:.4rem"><div style="flex:1"><span class="rg-lbl" style="margin:0">{{ __('Quantity') }}</span><div class="rg-in">− &nbsp;<span data-rg-qty>1</span>&nbsp; +</div></div><div style="flex:1"><span class="rg-lbl" style="margin:0">{{ __('Your price') }}</span><div class="rg-in">{{ $m(450) }}</div></div></div></div>
                        <div class="rg-btn out wide" id="rg-addline" style="margin-top:.5rem">+ {{ __('Add another product') }}</div></div>
                    @break
                @case('create4')
                    <div class="rg-h">{{ __('Create order') }}</div>
                    <div class="rg-card"><h4>{{ __('Order summary') }}</h4>
                        <div class="rg-tot"><span>{{ __('Subtotal') }}</span><span>{{ $m(900) }}</span></div>
                        <div class="rg-tot"><span>{{ __('Delivery charge') }}</span><span>{{ $m(70) }}</span></div>
                        <div class="rg-tot rg-big"><span>{{ __('Customer pays (cash on delivery)') }}</span><span>{{ $m(970) }}</span></div>
                        <div class="rg-tot"><span>{{ __('My profit') }}</span><span class="rg-green">{{ $m(220) }}</span></div></div>
                    <div class="rg-btn wide" id="rg-place">{{ __('Create order') }}</div>
                    @break
                @case('orders')
                    <div class="rg-h">{{ __('Orders') }}</div>
                    <div class="rg-row" style="margin-bottom:.5rem"><span class="rg-chip ok">{{ __('All') }} 3</span><span class="rg-chip">{{ __('Confirmed') }} 1</span><span class="rg-chip">{{ __('Shipping') }} 1</span></div>
                    <div class="rg-card" id="rg-neworder"><div class="rg-row rg-sb"><b>#RS-1043</b><span class="rg-chip">{{ __('Draft') }}</span></div><div class="rg-mut">{{ __('Karim Uddin') }} · 1 {{ __('item') }}</div>
                        <div class="rg-row rg-sb" style="margin-top:.4rem"><span>{{ __('Sale amount') }} {{ $m(900) }}</span><span class="rg-row"><span class="rg-btn out" id="rg-change">{{ __('Change') }}</span><span class="rg-btn out">{{ __('View') }}</span></span></div></div>
                    <div class="rg-card"><div class="rg-row rg-sb"><b>#RS-1041</b><span class="rg-chip">{{ __('Confirmed') }}</span></div><div class="rg-mut">1 {{ __('item') }}</div></div>
                    @break
                @case('fraud')
                    <div class="rg-h">{{ __('Fraud Checker') }}</div><div class="rg-sub rg-mut">{{ __('Look at the customer\'s delivery history before you take the order') }}</div>
                    <div class="rg-card" id="rg-fraud"><span class="rg-lbl">{{ __('Customer phone number') }}</span><div class="rg-in"><span class="rg-typed" data-rg-type="f1">01712345678</span></div>
                        <div class="rg-btn wide" style="margin-top:.5rem">{{ __('Check Now') }}</div></div>
                    @break
                @case('payout')
                    <div class="rg-h">{{ __('Payout accounts') }} <span class="rg-btn" id="rg-add">+ {{ __('Add') }}</span></div>
                    <div class="rg-card"><div class="rg-row"><span class="rg-av" style="background:#e2136e;border-radius:.5rem">bK</span><div><b>bKash</b> <span class="rg-chip">{{ __('Default') }}</span><div class="rg-mut">01712-345678</div></div></div></div>
                    <div class="rg-card"><h4>{{ __('New account') }}</h4><span class="rg-lbl">{{ __('Account number') }}</span><div class="rg-in"><span class="rg-typed" data-rg-type="p1">01812345678</span></div></div>
                    @break
                @case('profile')
                    <div class="rg-h">{{ __('Profile') }}</div>
                    <div class="rg-card rg-row"><span class="rg-av" style="width:2.4rem;height:2.4rem;background:#fff;color:#111;border:1px solid var(--rg-line)">{{ \Illuminate\Support\Str::of(__('Karim Uddin'))->substr(0, 2)->upper() }}</span><div><b>{{ __('Karim Uddin') }}</b><div class="rg-mut">01711111111</div></div></div>
                    <div class="rg-card" id="rg-profile"><h4>{{ __('Personal details') }}</h4><span class="rg-lbl">{{ __('Name') }}</span><div class="rg-in">{{ __('Karim Uddin') }}</div><span class="rg-lbl">{{ __('Email') }}</span><div class="rg-in rg-mut">name@example.com</div></div>
                    <div class="rg-card"><h4>{{ __('Change password') }}</h4><div class="rg-in rg-mut">{{ __('Current password') }}</div></div>
                    @break
                @case('earn')
                    <div class="rg-h">{{ __('Earnings') }} <span class="rg-btn">{{ __('Withdraw') }}</span></div>
                    <div class="rg-row"><div class="rg-card" style="flex:1" id="rg-payable"><span class="rg-mut rg-sm">{{ __('Available to withdraw') }}</span><div class="rg-green rg-num">{{ $m(320) }}</div></div><div class="rg-card" style="flex:1"><span class="rg-mut rg-sm">{{ __('Waiting for delivery') }}</span><div class="rg-num">{{ $m(630) }}</div></div></div>
                    <div class="rg-card"><div class="rg-row rg-sb"><b>#RS-1038</b><span class="rg-chip ok">{{ __('Payable') }}</span></div><div>{{ __('My profit') }} <span class="rg-green">{{ $m(420) }}</span></div></div>
                    <div class="rg-card"><div class="rg-row rg-sb"><b>#RS-1042</b><span class="rg-chip wn">{{ __('Pending') }}</span></div><div class="rg-mut">{{ __('Payable once the order is delivered') }}</div></div>
                    @break
                @case('wd')
                    <div class="rg-h">{{ __('Withdrawals') }}</div>
                    <div class="rg-card"><h4>{{ __('Request withdrawal') }}</h4><span class="rg-lbl">{{ __('Payout account') }}</span><div class="rg-in">bKash · 01712-345678</div><span class="rg-lbl">{{ __('Amount') }}</span><div class="rg-in"><span class="rg-typed" data-rg-type="w1">{{ $m(320) }}</span></div></div>
                    <div class="rg-btn wide" id="rg-send">{{ __('Request withdrawal') }}</div>
                    @break
                @case('outro')
                    <div class="rg-h"><span>{{ __('Orders') }}</span><span class="rg-btn out" id="rg-guide-btn">▶ {{ __('Guide') }}</span></div>
                    <div class="rg-card"><div class="rg-row rg-sb"><b>#RS-1043</b><span class="rg-chip">{{ __('Draft') }}</span></div><div class="rg-mut">{{ __('Karim Uddin') }} · 1 {{ __('item') }}</div></div>
                    <div class="rg-card"><div class="rg-row rg-sb"><b>#RS-1041</b><span class="rg-chip">{{ __('Confirmed') }}</span></div><div class="rg-mut">1 {{ __('item') }}</div></div>
                    @break
            @endswitch
        </div>
        <div class="rg-nav">
            @foreach (['dash', 'prod', 'plus', 'ord', 'earn'] as $tab)
                @if ($tab === 'plus')
                    <span class="rg-plus"></span>
                @else
                    <span @class(['on' => $tab === $active])>{{ $tabs[$tab] }}</span>
                @endif
            @endforeach
        </div>
    </template>
@endforeach
