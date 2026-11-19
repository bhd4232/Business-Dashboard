{{-- The reseller's deposit in the portal's top bar (ResellerPanelProvider::depositBadge()). --}}
<div
    class="rp-deposit"
    title="{{ __('Money you sent above your orders. It pays your next own-courier orders.') }}"
    aria-label="{{ __('Deposit') }}"
    data-reseller-deposit
>
    <x-filament::icon icon="heroicon-o-wallet" class="h-4 w-4" />
    <span>{{ \App\Support\MoneyFormatter::screenCurrency($balance, $currency) }}</span>
</div>
