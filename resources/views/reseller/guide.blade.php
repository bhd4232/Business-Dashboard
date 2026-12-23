@php
    use App\Support\MoneyFormatter;

    $money = fn (float $amount): string => MoneyFormatter::currency($amount, $currency);
    $steps = [
        ['title' => __('Apply'), 'body' => __('Fill in your name, phone, business name and a password. It takes about a minute.'), 'color' => 'nb-yellow'],
        ['title' => __('Get approved'), 'body' => __('The store reviews your application. Sign in with the same phone and password to see its status.'), 'color' => 'nb-pink'],
        ['title' => __('Set up your store'), 'body' => __('Pick the products for your store, set your own prices and share your store link.'), 'color' => 'nb-mint'],
        ['title' => __('Earn on every sale'), 'body' => __('You earn the difference between your price and your cost on every delivered order.'), 'color' => 'nb-sky'],
    ];
    // What a returned parcel costs the reseller: exactly what chargeReturn() and creditReturn() do.
    $returnPoints = ($returnCharge > 0 || $ownCourierAvailable) ? array_values(array_filter([
        $returnCharge > 0 ? __('When an order is returned, a return charge is taken from your deposit, once for that order. This applies to orders the store delivers and to your own-courier orders alike.') : null,
        $returnCharge > 0 && $showFigures ? __('The return charge is :amount for each returned order.', ['amount' => $money($returnCharge)]) : null,
        __('A returned order earns no profit, and profit already added for it is taken back.'),
        $returnCharge > 0 ? __('If your deposit does not hold enough, it goes below zero and your next credits make it up first.') : null,
        $returnCharge > 0 && $levelsLowerReturnCharge ? __('Some reseller levels pay a lower return charge.') : null,
        $ownCourierAvailable ? __('On a zero-condition order the delivery charge you paid is not given back; the rest goes to your deposit and no separate return charge is taken.') : null,
        $returnCharge > 0 ? __('An order cancelled before it is delivered has no return charge.') : null,
    ])) : [];
    $faq = [
        ['q' => __('Can I just market and sell while you pack and deliver?'), 'color' => 'nb-yellow', 'a' => [
            __('Yes. That is how the program works: you choose the products, set your own prices and bring the orders. The store keeps the stock and packs the parcel; unless you choose your own courier, the store delivers it too.'),
        ]],
        ['q' => __('Can I list your products on my Facebook page and website with photos, details and prices?'), 'color' => 'nb-pink', 'a' => [
            __('Yes. The portal shows every product with its photos, details, the suggested price and your cost. You can download the product photos for your posts, share a product or your whole store on WhatsApp and Facebook, and set your own selling price, which can be your cost or any price above it. Every approved reseller also gets an online store that shows only the products they picked, at their prices.'),
        ]],
        ['q' => __('A customer confirmed an order. What do I send you?'), 'color' => 'nb-mint', 'a' => [
            __('You do not send it to us; you enter the order yourself in the portal: the customer\'s name, phone and address, the products and quantities, and your selling price for each. The form shows your customer\'s bill and your profit before you save. The order then reaches the store, which confirms it, packs it and delivers it.'),
        ]],
        ['q' => __('How is the parcel sent, and who collects the money?'), 'color' => 'nb-sky', 'a' => [
            __(':company sends the parcel to your customer by courier (Steadfast, Pathao, RedX) on cash on delivery, so your customer pays when it arrives and you pay nothing in advance. The customer\'s bill is the prices you set plus the store\'s delivery charge, and VAT where it applies. You do not have to book a courier yourself.', ['company' => $companyName]),
        ]],
        ['q' => __('What is deducted from the money collected, and how much is my profit?'), 'color' => 'nb-orange', 'a' => array_values(array_filter([
            __('Your profit is your selling price minus your cost, for every piece. Your cost is the price shown on each product in the portal; that is what the store keeps for the product. The delivery charge and VAT are added to your customer\'s bill on top, so they are not taken out of your profit, and there is no separate packaging charge on orders the store delivers.'),
            __('Cancelled, returned or refunded orders earn no profit. If a delivered order is returned later, its profit is taken back.'),
        ]))],
        ...($returnPoints !== [] ? [['q' => __('What happens if a parcel is returned?'), 'color' => 'nb-pink', 'a' => $returnPoints]] : []),
        ['q' => __('When and how do I get my profit? How do payment and profit settlement work?'), 'color' => 'nb-yellow', 'a' => array_values(array_filter([
            __('Your profit waits while the order is on its way and becomes payable once the order is delivered. Open :withdrawals in the portal and request any amount up to your available balance, to bKash, Nagad, Rocket or a bank account. The store reviews the request and pays it, and you see its status in the portal. The :earnings page lists every order with its sale amount, your cost, your profit and its status.', ['withdrawals' => __('Withdrawals'), 'earnings' => __('Earnings')]),
            $showFigures && $minWithdrawal > 0 ? __('The smallest withdrawal is :amount.', ['amount' => $money($minWithdrawal)]) : null,
            $payoutTime ? __('How long a payout takes: :time', ['time' => $payoutTime]) : null,
        ]))],
    ];
    $hasCounts = $counts !== null && ($counts['resellers'] > 0 || $counts['delivered'] > 0);
    $hasTrust = $hasCounts || $reviews->isNotEmpty();
    $check = '<svg class="h-5 w-5 shrink-0" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/></svg>';
    $arrow = '<svg class="h-5 w-5" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3"/></svg>';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Reseller guide') }} · {{ $companyName }}</title>
    <meta name="description" content="{{ __('How the :company reseller program works and the rules every reseller follows.', ['company' => $companyName]) }}">
    <script>
        (function () {
            var stored = null;
            try { stored = localStorage.getItem('resellerLandingTheme'); } catch (e) {}
            var dark = stored ? stored === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
            document.documentElement.classList.toggle('dark', dark);
            document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
        })();
    </script>
    {{-- The portal can be installed as an app from here too (owner request 2026-12-17). --}}
    @include('reseller.partials.pwa-head', ['company' => $company])
    @vite(['resources/css/reseller-landing.css'])
    <style>
        :root { --brand: {{ $brandColor }}; --on-brand: {{ $onBrandColor }}; }
    </style>
</head>
<body class="nb min-h-screen antialiased" data-reseller-guide>
    <header class="nb-border-b nb-paper sticky top-0 z-30" style="background: var(--nb-card)">
        <div class="mx-auto flex h-[4.5rem] max-w-6xl items-center justify-between gap-3 px-4 sm:px-6">
            <a class="flex min-w-0 items-center gap-3" href="#top">
                @if ($logoUrl)
                    {{-- The website's logo pair: the dark-background logo takes over in dark mode (CSS), as on the website. --}}
                    <img class="nb-logo h-9 min-w-0 w-auto max-w-28 shrink object-contain md:max-w-32{{ $logoDarkUrl ? ' nb-logo--light' : '' }}" src="{{ $logoUrl }}" alt="{{ $companyName }}">
                    @if ($logoDarkUrl)
                        <img class="nb-logo nb-logo--dark h-9 min-w-0 w-auto max-w-28 shrink object-contain md:max-w-32" src="{{ $logoDarkUrl }}" alt="{{ $companyName }}">
                    @endif
                @else
                    <span class="nb-display truncate text-base">{{ $companyName }}</span>
                @endif
                <span class="hidden md:block"><span class="nb-chip nb-yellow">{{ __('Reseller guide') }}</span></span>
            </a>
            <nav class="flex shrink-0 items-center gap-2 sm:gap-3">
                <div class="hidden md:block">@include('reseller.partials.language-switch')</div>
                <button type="button" class="nb-btn nb-btn--light nb-btn--small nb-btn--icon" data-theme-toggle data-light-label="{{ __('Switch to light mode') }}" data-dark-label="{{ __('Switch to dark mode') }}" aria-label="{{ __('Switch to dark mode') }}" title="{{ __('Switch to dark mode') }}" aria-pressed="false">
                    {{-- Moon in light mode (press for dark), sun in dark mode (press for light); CSS swaps them by mode. --}}
                    <svg class="nb-theme-icon nb-theme-icon--moon h-5 w-5" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.8A9 9 0 1 1 11.2 3 7 7 0 0 0 21 12.8Z"/></svg>
                    <svg class="nb-theme-icon nb-theme-icon--sun h-5 w-5" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
                </button>
                <a class="nb-btn nb-btn--light nb-btn--small" href="{{ $loginUrl }}">{{ __('Sign in') }}</a>
                {{-- The short label on a phone (Bangla "Apply now" is long), so the logo keeps its room beside the three buttons. --}}
                <a class="nb-btn nb-btn--small" href="{{ $applyUrl }}" data-guide-cta><span class="md:hidden">{{ __('Apply') }}</span><span class="hidden md:inline">{{ __('Apply now') }}</span></a>
            </nav>
        </div>
    </header>

    <main id="top">
        {{-- Hero --}}
        <section class="nb-dots nb-border-b relative overflow-hidden">
            <div class="mx-auto grid max-w-6xl grid-cols-1 items-center gap-12 px-4 py-14 sm:px-6 sm:py-20 lg:grid-cols-[minmax(0,1.15fr)_minmax(0,0.85fr)]">
                <div>
                    <div class="mb-6 md:hidden">@include('reseller.partials.language-switch')</div>
                    <p class="nb-chip nb-pink">{{ __('Reseller program') }}</p>
                    <h1 class="nb-display mt-5" style="font-size: clamp(1.9rem, 5.2vw, 3.5rem)">
                        {{ __('Sell :company products from your own store.', ['company' => $companyName]) }}
                    </h1>
                    <p class="mt-6 max-w-xl text-lg leading-8" style="font-weight: 500">
                        {{ filled($intro) ? $intro : __('No stock to buy and no warehouse to run. You choose the products, set your own prices and share your store; the store keeps the stock. Read how it works and the rules below before you apply.') }}
                    </p>
                    <div class="mt-9 flex flex-wrap gap-4">
                        <a class="nb-btn" href="{{ $applyUrl }}" data-guide-cta>
                            {{ __('Apply now') }}
                            {!! $arrow !!}
                        </a>
                        <a class="nb-btn nb-btn--light" href="#rules">{{ __('Read the rules') }}</a>
                        {{-- Only where the browser can install the app right away; the portal's own pages explain the steps for the other phones. --}}
                        <button type="button" class="nb-btn nb-btn--light" data-pwa-install hidden>{{ __('Install app') }}</button>
                    </div>
                    @if ($contact['whatsapp_url'] || $contact['tel_url'])
                        <div class="mt-4 flex flex-wrap items-center gap-3" data-guide-contact>
                            <span class="text-base font-bold">{{ __('A question before you apply?') }}</span>
                            @if ($contact['whatsapp_url'])
                                <a class="nb-btn nb-btn--light nb-btn--small" href="{{ $contact['whatsapp_url'] }}" target="_blank" rel="noopener">{{ __('WhatsApp') }}</a>
                            @endif
                            @if ($contact['tel_url'])
                                <a class="nb-btn nb-btn--light nb-btn--small" href="{{ $contact['tel_url'] }}">{{ __('Call') }}</a>
                            @endif
                        </div>
                    @endif
                    <nav class="mt-10 flex flex-wrap gap-2.5" aria-label="{{ __('On this page') }}">
                        @foreach (array_filter([
                            'video' => $videoUrl ? __('Video') : null,
                            'how' => __('How it works'),
                            'money' => __('Pricing and profit'),
                            'store' => __('Your store'),
                            'orders' => __('Orders and delivery'),
                            'faq' => __('Questions and answers'),
                            'rules' => __('Rules'),
                        ]) as $anchor => $label)
                            <a class="nb-chip" href="#{{ $anchor }}">{{ $label }}</a>
                        @endforeach
                    </nav>
                </div>

                {{-- The one idea of the program, as a card: price minus cost is the reseller's profit. --}}
                <div class="relative mx-auto w-full max-w-sm pb-8 pr-6 pt-6 lg:max-w-none" aria-hidden="true">
                    <div class="nb-box nb-mint absolute inset-0 translate-x-6 translate-y-6 -rotate-3"></div>
                    <div class="nb-box nb-yellow relative rotate-2 p-7 sm:p-8">
                        <p class="text-sm font-bold uppercase tracking-wide">{{ __('My profit') }}</p>
                        <p class="nb-display mt-2" style="font-size: clamp(2.6rem, 6vw, 4rem)">A − B</p>
                        <div class="nb-border mt-6 rounded-xl p-4 text-base font-bold" style="background: #ffffff; color: #111111">
                            <div class="flex justify-between"><span>{{ __('Your price') }}</span><span>A</span></div>
                            <div class="mt-1 flex justify-between"><span>{{ __('Your cost') }}</span><span>− B</span></div>
                        </div>
                    </div>
                    <span class="nb-sticker nb-pink -right-1 top-0 h-16 w-16 rotate-12 rounded-full text-3xl" style="color: #111111">✦</span>
                    <span class="nb-sticker nb-brand bottom-1 left-2 h-12 w-12 -rotate-6 rounded-xl text-xl">{!! $check !!}</span>
                </div>
            </div>
        </section>

        {{-- The four steps, as a ticker --}}
        <div class="nb-marquee nb-border-b nb-yellow" aria-hidden="true">
            <div class="nb-marquee__track">
                @for ($copy = 0; $copy < 4; $copy++)
                    @foreach ($steps as $step)
                        <span class="nb-marquee__item">{{ $step['title'] }}</span>
                    @endforeach
                @endfor
            </div>
        </div>

        @if ($videoUrl)
            <section id="video" class="mx-auto max-w-4xl scroll-mt-24 px-4 pt-16 sm:px-6 sm:pt-20" data-guide-video>
                <h2 class="nb-h2">{{ __('See how it works') }}</h2>
                <div class="nb-box mt-8 overflow-hidden p-0">
                    <iframe class="aspect-video w-full" src="{{ $videoUrl }}" title="{{ __('See how it works') }}" loading="lazy" allow="accelerometer; encrypted-media; gyroscope; picture-in-picture" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
                </div>
            </section>
        @endif

        {{-- How it works --}}
        <section id="how" class="mx-auto max-w-6xl scroll-mt-24 px-4 py-16 sm:px-6 sm:py-20">
            <h2 class="nb-h2">{{ __('How it works') }}</h2>
            <p class="mt-3 text-lg">{{ __('Four steps from applying to your first profit.') }}</p>
            <ol class="mt-10 grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($steps as $i => $step)
                    <li class="nb-box nb-lift {{ $step['color'] }} flex flex-col p-6 {{ $i % 2 ? 'lg:translate-y-4' : '' }}">
                        <span class="nb-num" style="background: #111111; color: #ffffff">{{ $i + 1 }}</span>
                        <h3 class="mt-5 text-xl font-bold leading-tight">{{ $step['title'] }}</h3>
                        <p class="mt-2 text-base leading-7">{{ $step['body'] }}</p>
                    </li>
                @endforeach
            </ol>
        </section>

        {{-- Money --}}
        <section id="money" class="nb-sky nb-border-y scroll-mt-24">
            <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6 sm:py-20">
                <h2 class="nb-h2">{{ __('Pricing and profit') }}</h2>
                <div class="mt-10 grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <article class="nb-box nb-lift p-6">
                        <h3 class="text-xl font-bold">{{ __('Your price, your profit') }}</h3>
                        <p class="mt-3 text-base leading-7">{{ __('Every product shows your cost in the portal. You can sell at your cost or any price above it; the difference is your profit.') }}</p>
                        <div class="nb-border nb-yellow mt-6 rounded-xl p-4 text-base font-bold" style="color: #111111">
                            <div class="flex justify-between"><span>{{ __('Your price') }}</span><span>A</span></div>
                            <div class="mt-1 flex justify-between"><span>{{ __('Your cost') }}</span><span>− B</span></div>
                            <div class="mt-3 flex justify-between border-t-[3px] border-[#111111] pt-3 text-lg"><span>{{ __('My profit') }}</span><span>A − B</span></div>
                        </div>
                    </article>
                    <article class="nb-box nb-lift p-6">
                        <h3 class="text-xl font-bold">{{ __('When you earn it') }}</h3>
                        <ul class="mt-4 space-y-4 text-base leading-7">
                            <li class="flex gap-3"><span class="nb-mint nb-border mt-1 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-md" style="color: #111111">{!! $check !!}</span>{{ __('Your profit waits while the order is on its way and becomes yours to withdraw once the order is delivered.') }}</li>
                            <li class="flex gap-3"><span class="nb-mint nb-border mt-1 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-md" style="color: #111111">{!! $check !!}</span>{{ __('Cancelled, returned or refunded orders earn no profit. If a delivered order is returned later, its profit is taken back.') }}</li>
                        </ul>
                    </article>
                    <article class="nb-box nb-lift p-6">
                        <h3 class="text-xl font-bold">{{ __('Withdrawing your money') }}</h3>
                        <ul class="mt-4 space-y-4 text-base leading-7">
                            <li class="flex gap-3"><span class="nb-mint nb-border mt-1 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-md" style="color: #111111">{!! $check !!}</span>{{ __('Request a withdrawal from your available balance to bKash, Nagad, Rocket or a bank account.') }}</li>
                            <li class="flex gap-3"><span class="nb-mint nb-border mt-1 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-md" style="color: #111111">{!! $check !!}</span>{{ __('The store reviews the request and pays it; you see its status in the portal.') }}</li>
                            @if ($payoutTime)
                                <li class="flex gap-3" data-payout-time><span class="nb-mint nb-border mt-1 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-md" style="color: #111111">{!! $check !!}</span>{{ __('How long a payout takes: :time', ['time' => $payoutTime]) }}</li>
                            @endif
                            @if ($showFigures && $minWithdrawal > 0)
                                <li class="flex gap-3"><span class="nb-mint nb-border mt-1 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-md" style="color: #111111">{!! $check !!}</span>{{ __('The smallest withdrawal is :amount.', ['amount' => $money($minWithdrawal)]) }}</li>
                            @endif
                        </ul>
                    </article>
                </div>

                @if ($returnPoints !== [])
                    <div id="returns" class="nb-box nb-orange mt-10 scroll-mt-24 p-6 sm:p-8" style="color: #111111" data-return-cost>
                        <h3 class="text-xl font-bold">{{ __('If a parcel comes back, you bear the return cost') }}</h3>
                        <ul class="mt-4 grid grid-cols-1 gap-4 text-base leading-7 lg:grid-cols-2">
                            @foreach ($returnPoints as $point)
                                <li class="flex gap-3"><span class="nb-yellow nb-border mt-1 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-md">{!! $check !!}</span>{{ $point }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($levels->isNotEmpty())
                    <div class="mt-10" data-guide-levels>
                        <h3 class="text-xl font-bold">{{ __('Reseller levels') }}</h3>
                        <p class="mt-2 text-base leading-7">{{ __('The store gives a reseller their level. A level can lower the return charge and the smallest withdrawal.') }}</p>
                        <ul class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach ($levels as $level)
                                <li class="nb-box p-5">
                                    <p class="nb-display text-xl">{{ $level->name }}</p>
                                    @if ($showFigures)
                                        <dl class="mt-3 space-y-1 text-base">
                                            @if ($returnCharge > 0 || $level->return_charge !== null)
                                                <div class="flex justify-between gap-3"><dt>{{ __('Return charge') }}</dt><dd class="font-bold">{{ $money((float) ($level->return_charge ?? $returnCharge)) }}</dd></div>
                                            @endif
                                            @if ($minWithdrawal > 0 || $level->min_withdrawal !== null)
                                                <div class="flex justify-between gap-3"><dt>{{ __('Smallest withdrawal') }}</dt><dd class="font-bold">{{ $money((float) ($level->min_withdrawal ?? $minWithdrawal)) }}</dd></div>
                                            @endif
                                        </dl>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                {{-- The visitor's own figures: no price is assumed, and the return charge is filled in only when the guide shows figures. --}}
                <div class="nb-box mt-10 p-6 sm:p-8" data-profit-calculator data-currency="{{ MoneyFormatter::symbol($currency) }}">
                    <h3 class="text-xl font-bold">{{ __('Profit calculator') }}</h3>
                    <p class="mt-2 text-base leading-7">{{ __('Type your own figures. Your cost is shown on each product in the portal.') }}</p>
                    <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <label class="block text-sm font-bold">{{ __('Your cost per piece') }}
                            <input type="number" min="0" step="any" inputmode="decimal" class="nb-input mt-2" data-calc-cost>
                        </label>
                        <label class="block text-sm font-bold">{{ __('Your price per piece') }}
                            <input type="number" min="0" step="any" inputmode="decimal" class="nb-input mt-2" data-calc-price>
                        </label>
                        <label class="block text-sm font-bold">{{ __('Delivered pieces in a month') }}
                            <input type="number" min="0" step="1" inputmode="numeric" class="nb-input mt-2" data-calc-pieces>
                        </label>
                        @if ($returnCharge > 0)
                            <label class="block text-sm font-bold">{{ __('Returned orders in a month') }}
                                <input type="number" min="0" step="1" inputmode="numeric" class="nb-input mt-2" data-calc-returns>
                            </label>
                            <label class="block text-sm font-bold">{{ __('Return charge per order') }}
                                <input type="number" min="0" step="any" inputmode="decimal" class="nb-input mt-2" data-calc-charge @if ($showFigures) value="{{ $returnCharge }}" @endif>
                            </label>
                        @endif
                    </div>
                    <p class="nb-border nb-pink mt-4 rounded-xl p-3 text-sm font-bold" role="status" data-calc-below hidden>{{ __('Your price cannot be lower than your cost.') }}</p>
                    <dl class="mt-5 grid grid-cols-1 gap-4 {{ $returnCharge > 0 ? 'sm:grid-cols-3' : 'sm:grid-cols-2' }}" aria-live="polite">
                        <div class="nb-border nb-yellow rounded-xl p-4" style="color: #111111">
                            <dt class="text-sm font-bold">{{ __('Profit per piece') }}</dt>
                            <dd class="nb-display mt-1 text-2xl" data-calc-each>—</dd>
                        </div>
                        @if ($returnCharge > 0)
                            <div class="nb-border nb-pink rounded-xl p-4" style="color: #111111">
                                <dt class="text-sm font-bold">{{ __('Return cost in a month') }}</dt>
                                <dd class="nb-display mt-1 text-2xl" data-calc-loss>—</dd>
                            </div>
                        @endif
                        <div class="nb-border nb-mint rounded-xl p-4" style="color: #111111">
                            <dt class="text-sm font-bold">{{ $returnCharge > 0 ? __('Profit in a month after returns') : __('Profit in a month') }}</dt>
                            <dd class="nb-display mt-1 text-2xl" data-calc-month>—</dd>
                        </div>
                    </dl>
                    <p class="mt-4 text-sm leading-6">{{ $returnCharge > 0
                        ? __('This is for orders the store delivers with cash on delivery. The delivery charge and VAT are added to your customer\'s bill. A cancelled order earns no profit; a returned one earns none and costs you the return charge.')
                        : __('This is for orders the store delivers with cash on delivery. The delivery charge and VAT are added to your customer\'s bill, and cancelled or returned orders earn no profit.') }}</p>
                </div>
            </div>
        </section>

        {{-- Store --}}
        <section id="store" class="mx-auto max-w-6xl scroll-mt-24 px-4 py-16 sm:px-6 sm:py-20">
            <div class="grid grid-cols-1 items-center gap-12 lg:grid-cols-2">
                <div>
                    <h2 class="nb-h2">{{ __('Your own store') }}</h2>
                    <p class="mt-4 text-lg leading-8">{{ __('Every approved reseller gets an online store with only the products they picked, at their prices. Your customers see your shop name on it, not the store\'s.') }}</p>
                    <ul class="mt-7 space-y-4 text-base">
                        <li class="flex gap-3"><span class="nb-pink nb-border mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-md" style="color: #111111">{!! $check !!}</span>{{ __('Share your store or any product on WhatsApp and Facebook from the portal.') }}</li>
                        <li class="flex gap-3"><span class="nb-pink nb-border mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-md" style="color: #111111">{!! $check !!}</span>{{ __('Download product photos for your posts.') }}</li>
                        @if ($subdomainsEnabled)
                            <li class="flex gap-3"><span class="nb-pink nb-border mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-md" style="color: #111111">{!! $check !!}</span>{{ __('Choose your own store address, like :example.', ['example' => $subdomainExample]) }}</li>
                        @endif
                        @if ($customDomainsEnabled)
                            <li class="flex gap-3"><span class="nb-pink nb-border mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-md" style="color: #111111">{!! $check !!}</span>{{ __('Connect a domain you own, like myshop.com.') }}</li>
                        @endif
                    </ul>
                </div>
                @if ($storeLinkExample)
                    <div class="nb-box rotate-1 p-0">
                        <div class="nb-border-b nb-orange flex items-center gap-3 rounded-t-[13px] px-4 py-3 text-sm font-bold" style="color: #111111">
                            <span class="flex gap-1.5"><span class="nb-border h-3 w-3 rounded-full bg-white"></span><span class="nb-border h-3 w-3 rounded-full bg-white"></span><span class="nb-border h-3 w-3 rounded-full bg-white"></span></span>
                            <span class="ms-1 truncate">{{ $subdomainsEnabled ? $subdomainExample : $storeLinkExample }}</span>
                        </div>
                        <div class="grid grid-cols-3 gap-4 p-5">
                            @foreach (['nb-yellow', 'nb-pink', 'nb-mint', 'nb-sky', 'nb-orange', 'nb-brand'] as $tile)
                                <div>
                                    <div class="nb-border {{ $tile }} aspect-square rounded-lg"></div>
                                    <div class="mt-2.5 h-2.5 w-3/4 rounded-full" style="background: var(--nb-ink)"></div>
                                    <div class="mt-1.5 h-2.5 w-1/2 rounded-full" style="background: var(--nb-ink); opacity: .35"></div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </section>

        {{-- Orders --}}
        <section id="orders" class="nb-mint nb-border-y scroll-mt-24">
            <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6 sm:py-20">
                <h2 class="nb-h2">{{ __('Orders and delivery') }}</h2>
                <p class="mt-3 max-w-3xl text-lg">{{ __('Customers order on your store, or you place an order for them in the portal. You choose how it is delivered.') }}</p>
                <div class="mt-10 grid grid-cols-1 items-start gap-6 {{ $ownCourierAvailable ? 'lg:grid-cols-3' : '' }}">
                    <article class="nb-box nb-lift p-6">
                        <h3 class="text-xl font-bold">{{ __('The store delivers') }}</h3>
                        <p class="mt-3 text-base leading-7">{{ __('The store packs the parcel and delivers it to your customer. Orders you place for a customer in the portal this way are cash on delivery, with nothing to pay in advance.') }}</p>
                    </article>
                    @if ($ownCourierAvailable)
                        {{-- Zero condition and own courier are both paid in advance, so both need a way to pay the store. --}}
                        <article class="nb-box nb-lift p-6" data-zero-condition>
                            <h3 class="text-xl font-bold">{{ __('Zero condition') }}</h3>
                            <ul class="mt-4 space-y-4 text-base leading-7">
                                @foreach ([
                                    __('Your customer has already paid you. You pay the store your cost, the delivery charge and VAT where it applies in advance, and the store delivers with nothing to collect.'),
                                    __('Your deposit pays first and you send only the rest. When your available balance covers it, you can pay from your balance instead.'),
                                    __('There is no packaging charge.'),
                                    __('If such an order is returned, what you paid comes back to your deposit except the delivery charge, and no return charge is taken.'),
                                ] as $point)
                                    <li class="flex gap-3"><span class="nb-pink nb-border mt-1 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-md" style="color: #111111">{!! $check !!}</span>{{ $point }}</li>
                                @endforeach
                            </ul>
                        </article>
                        <article class="nb-box nb-lift p-6">
                            <h3 class="text-xl font-bold">{{ __('Your own courier') }}</h3>
                            <ul class="mt-4 space-y-4 text-base leading-7">
                                <li class="flex gap-3"><span class="nb-yellow nb-border mt-1 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-md" style="color: #111111">{!! $check !!}</span>{{ __('You pay the store the full amount in advance: your cost, a packaging charge for each piece, and VAT where it applies.') }}</li>
                                @if ($showFigures && $packagingCharge > 0)
                                    <li class="flex gap-3"><span class="nb-yellow nb-border mt-1 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-md" style="color: #111111">{!! $check !!}</span>{{ __('The packaging charge is :amount per piece.', ['amount' => $money($packagingCharge)]) }}</li>
                                @endif
                                @if ($paymentMethodNames->isNotEmpty())
                                    <li class="flex gap-3"><span class="nb-yellow nb-border mt-1 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-md" style="color: #111111">{!! $check !!}</span>{{ __('Pay by: :methods.', ['methods' => $paymentMethodNames->implode(', ')]) }}</li>
                                @endif
                                <li class="flex gap-3"><span class="nb-yellow nb-border mt-1 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-md" style="color: #111111">{!! $check !!}</span>{{ __('The store checks your payment before it packs the parcel and puts your parcel ID on it.') }}</li>
                                <li class="flex gap-3"><span class="nb-yellow nb-border mt-1 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-md" style="color: #111111">{!! $check !!}</span>{{ __('Until the payment is checked you can add products, raise quantities and correct the details. Nothing can be removed or lowered, and you pay only the extra.') }}</li>
                                <li class="flex gap-3"><span class="nb-yellow nb-border mt-1 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-md" style="color: #111111">{!! $check !!}</span>{{ __('Your customer never sees the store\'s price: their invoice carries your shop name and logo, your prices and the amount they still have to pay.') }}</li>
                                <li class="flex gap-3"><span class="nb-yellow nb-border mt-1 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-md" style="color: #111111">{!! $check !!}</span>{{ __('Paid more than needed? The extra goes to your deposit and is used on your next orders automatically. A deposit cannot be withdrawn.') }}</li>
                            </ul>
                        </article>
                    @endif
                </div>
            </div>
        </section>

        {{-- What the company shows to be trusted: its own counted numbers and its resellers' own words. --}}
        @if ($hasTrust)
            <section id="trust" class="mx-auto max-w-6xl scroll-mt-24 px-4 pt-16 sm:px-6 sm:pt-20" data-guide-trust>
                <h2 class="nb-h2">{{ __('Resellers with :company', ['company' => $companyName]) }}</h2>
                @if ($hasCounts)
                    <dl class="mt-8 grid grid-cols-1 gap-6 sm:grid-cols-2" data-guide-counts>
                        @if ($counts['resellers'] > 0)
                            <div class="nb-box nb-yellow p-6" style="color: #111111">
                                <dd class="nb-display text-4xl">{{ number_format($counts['resellers']) }}</dd>
                                <dt class="mt-2 text-base font-bold">{{ __('Approved resellers') }}</dt>
                            </div>
                        @endif
                        @if ($counts['delivered'] > 0)
                            <div class="nb-box nb-mint p-6" style="color: #111111">
                                <dd class="nb-display text-4xl">{{ number_format($counts['delivered']) }}</dd>
                                <dt class="mt-2 text-base font-bold">{{ __('Reseller orders delivered') }}</dt>
                            </div>
                        @endif
                    </dl>
                @endif
                @if ($reviews->isNotEmpty())
                    <ul class="mt-8 grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-3" data-guide-reviews>
                        @foreach ($reviews as $review)
                            <li class="nb-box p-6">
                                <blockquote class="whitespace-pre-line text-base leading-7">{{ $review['text'] }}</blockquote>
                                <p class="mt-4 text-base font-bold">{{ $review['name'] }}</p>
                                @if (filled($review['shop'] ?? null))
                                    <p class="text-sm">{{ $review['shop'] }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif

        {{-- The questions new resellers ask first, answered from how the program really works --}}
        <section id="faq" class="mx-auto max-w-6xl scroll-mt-24 px-4 py-16 sm:px-6 sm:py-20">
            <h2 class="nb-h2">{{ __('Questions resellers ask') }}</h2>
            <p class="mt-3 max-w-3xl text-lg">{{ __('Short answers to what new resellers ask first. They describe how the program really works.') }}</p>
            <div class="mt-10 grid grid-cols-1 gap-6 md:grid-cols-2">
                @foreach ($faq as $i => $item)
                    <article class="nb-box nb-lift {{ $item['color'] }} p-6" data-reseller-faq>
                        <div class="flex items-start gap-4">
                            <span class="nb-num shrink-0" style="background: #111111; color: #ffffff; width: 2.5rem; height: 2.5rem; font-size: 1rem">{{ $i + 1 }}</span>
                            <h3 class="text-xl font-bold leading-snug">{{ $item['q'] }}</h3>
                        </div>
                        <div class="mt-4 space-y-3 text-base leading-7">
                            @foreach ($item['a'] as $paragraph)
                                <p>{{ $paragraph }}</p>
                            @endforeach
                        </div>
                    </article>
                @endforeach
            </div>
        </section>

        {{-- Rules --}}
        <section id="rules" class="mx-auto max-w-4xl scroll-mt-24 px-4 py-16 sm:px-6 sm:py-20">
            <h2 class="nb-h2">{{ __('Rules and regulations') }}</h2>
            <p class="mt-3 text-lg">{{ __('By applying you agree to follow these rules.') }}</p>
            @if ($rules->isNotEmpty())
                <div class="mt-10 space-y-5">
                    @foreach ($rules as $i => $rule)
                        <details class="nb-box nb-faq" @if ($i === 0) open @endif>
                            <summary class="flex items-center gap-4 p-5">
                                <span class="nb-num shrink-0" style="width: 2.5rem; height: 2.5rem; font-size: 1rem">{{ $i + 1 }}</span>
                                <span class="flex-1 text-lg font-bold leading-snug">{{ $rule['title'] }}</span>
                                <span class="nb-faq__icon nb-yellow nb-border inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg" style="color: #111111">
                                    <svg class="h-5 w-5" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                                </span>
                            </summary>
                            @if (filled($rule['body'] ?? null))
                                <div class="whitespace-pre-line px-5 pb-6 ps-[4.75rem] text-base leading-7">{{ $rule['body'] }}</div>
                            @endif
                        </details>
                    @endforeach
                </div>
            @else
                <p class="nb-box mt-10 p-6 text-base">{{ __('The store has not published extra rules yet. The sections above describe how the program works.') }}</p>
            @endif
        </section>

        <section class="mx-auto max-w-4xl px-4 pb-16 sm:px-6" data-guide-app>
            <div class="nb-box nb-sky p-6 sm:p-8" style="color: #111111">
                <h2 class="text-xl font-bold">{{ __('Works like an app on your phone') }}</h2>
                <p class="mt-3 text-base leading-7">{{ __('Add the portal to your phone\'s home screen and it opens like an app, with no app store and nothing to download. Orders, products and earnings are one tap away.') }}</p>
            </div>
        </section>

        {{-- Final call to action --}}
        <section class="mx-auto max-w-6xl px-4 pb-20 sm:px-6 sm:pb-24">
            <div class="nb-box nb-brand relative overflow-hidden px-6 py-14 text-center sm:px-12" style="box-shadow: 10px 10px 0 var(--nb-ink)">
                <span class="nb-border nb-yellow pointer-events-none absolute -left-8 -top-8 h-20 w-20 rounded-full sm:h-28 sm:w-28"></span>
                <span class="nb-border nb-pink pointer-events-none absolute -bottom-10 -right-6 h-20 w-20 rotate-12 rounded-2xl sm:h-32 sm:w-32"></span>
                <h2 class="nb-display relative mx-auto max-w-3xl pt-4 sm:pt-0" style="font-size: clamp(1.7rem, 4.4vw, 3rem)">{{ __('Ready to start selling?') }}</h2>
                <p class="relative mx-auto mt-4 max-w-xl text-lg" style="opacity: .92">{{ __('Apply today. Once the store approves you, your store is ready to share.') }}</p>
                <div class="relative mt-9 flex flex-wrap justify-center gap-4">
                    <a class="nb-btn nb-btn--yellow" href="{{ $applyUrl }}" data-guide-cta>{{ __('Apply now') }} {!! $arrow !!}</a>
                    <a class="nb-btn nb-btn--light" href="{{ $loginUrl }}">{{ __('I already have an account') }}</a>
                    @if ($contact['whatsapp_url'])
                        <a class="nb-btn nb-btn--light" href="{{ $contact['whatsapp_url'] }}" target="_blank" rel="noopener">{{ __('Ask on WhatsApp') }}</a>
                    @endif
                </div>
            </div>
        </section>
    </main>

    <div class="nb-border-t">
        @if ($footer)
            @include('reseller.partials.footer', ['footer' => $footer])
        @else
            <footer class="py-8 text-center text-sm font-bold" style="background: var(--nb-card)">
                © {{ now()->year }} {{ $companyName }}
            </footer>
        @endif
    </div>

    @include('reseller.partials.pwa-script')

    <script>
        (function () {
            var box = document.querySelector('[data-profit-calculator]');
            if (! box) { return; }

            var part = function (name) { return box.querySelector('[data-calc-' + name + ']'); };
            var money = function (amount) { return (amount < 0 ? '−' : '') + box.dataset.currency + ' ' + Math.abs(amount).toLocaleString('en-US', { maximumFractionDigits: 2 }); };
            var number = function (name) { var field = part(name); return field ? parseFloat(field.value) : NaN; };

            var update = function () {
                var cost = number('cost');
                var price = number('price');
                var pieces = Math.floor(number('pieces'));
                var returns = Math.floor(number('returns'));
                var charge = number('charge');
                var ready = cost >= 0 && price >= 0;
                var below = ready && price < cost;
                var each = ready && ! below ? price - cost : null;
                // Unknown while returns are typed without a charge; nothing when no return is typed.
                var loss = returns > 0 ? (charge >= 0 ? returns * charge : null) : 0;

                part('below').hidden = ! below;
                part('each').textContent = each === null ? '—' : money(each);
                if (part('loss')) { part('loss').textContent = returns > 0 && loss !== null ? money(loss) : '—'; }
                part('month').textContent = each === null || loss === null || ! (pieces > 0) ? '—' : money(each * pieces - loss);
            };

            box.addEventListener('input', update);
            update();
        })();
    </script>

    <script>
        (function () {
            var toggle = document.querySelector('[data-theme-toggle]');
            if (! toggle) { return; }

            var sync = function () {
                var dark = document.documentElement.classList.contains('dark');
                var label = dark ? toggle.dataset.lightLabel : toggle.dataset.darkLabel;
                toggle.setAttribute('aria-label', label);
                toggle.setAttribute('aria-pressed', dark ? 'true' : 'false');
                toggle.title = label;
            };

            toggle.addEventListener('click', function () {
                var dark = ! document.documentElement.classList.contains('dark');
                document.documentElement.classList.toggle('dark', dark);
                document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
                try { localStorage.setItem('resellerLandingTheme', dark ? 'dark' : 'light'); } catch (e) {}
                sync();
            });

            sync();
        })();
    </script>
</body>
</html>
