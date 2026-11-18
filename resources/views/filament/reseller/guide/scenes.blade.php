{{--
    The screens the video guide plays on (GET portal/guide-scenes, ResellerPortalGuideController::scenes): one <template> per
    screen. Each is a copy of a real portal page -- same markup and classes, so the portal's own stylesheets draw it -- with
    example data (never the reseller's own). The player shows them in a phone-width frame and lights up `target`.
    Marks the player reads: id="rg-..." targets; data-rg-fill="text" (typed in by `fill`); data-rg-show / data-rg-hide
    ="group" (switched by `show:group`); data-rg-v1 / data-rg-v2="text" (put in by `swap:1` / `swap:2`).
    $currency = the store's currency code.
--}}
@php
    $m = fn (float|int $amount): string => \App\Support\MoneyFormatter::screenCurrency($amount, $currency);
    // scene => the tab lit in the bar
    $scenes = [
        'dash' => 'dashboard', 'store' => 'dashboard', 'products' => 'products', 'products-bulk' => 'products',
        'create' => 'create-order', 'create-own' => 'create-order', 'orders' => 'orders', 'fraud' => 'dashboard', 'payout' => 'earnings',
        'profile' => 'dashboard', 'earn' => 'earnings', 'wd' => 'earnings',
    ];
@endphp
@foreach ($scenes as $scene => $active)
    @if (view()->exists('filament.reseller.guide.scenes.'.$scene))
        <template data-rg-scene="{{ $scene }}">
            <x-reseller-guide.shell :active="$active" :currency="$currency">
                @include('filament.reseller.guide.scenes.'.$scene, ['m' => $m])
            </x-reseller-guide.shell>
        </template>
    @endif
@endforeach
