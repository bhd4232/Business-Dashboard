{{-- On a thank-you page: this is the order the buyer had already placed today, no second one was made (owner request 2026-12-25). --}}
@if (session()->has(\App\Support\StorefrontOrderSuccessPage::REPEATED))
    <p class="{{ $class ?? 'mx-auto mt-5 max-w-xl rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm font-medium text-amber-900 dark:border-amber-400/30 dark:bg-amber-400/10 dark:text-amber-200' }}" role="status" data-order-repeated>
        {{ __('You already placed this same order today, so we kept that one and did not make a second order. To order more, change the quantity or contact us.') }}
    </p>
@endif
