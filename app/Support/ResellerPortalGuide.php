<?php

namespace App\Support;

/**
 * The video guide of the reseller portal (owner request 2026-11-09): one list
 * of short steps that is played in two ways -- the whole list in about a minute
 * from the welcome pop-up, and the steps of one page from the Guide button in
 * that page's header. The steps are shown on drawn copies of the portal's
 * screens (resources/views/filament/reseller/guide/scenes.blade.php); `scene`
 * names the screen, `target` the element on it that is lit up, `act` what
 * happens there (the player's script knows the action names).
 *
 * Page keys: dashboard, my-store, products, create-order, orders, fraud,
 * payout, profile, earnings, withdrawals.
 */
class ResellerPortalGuide
{
    /** How long each step shows, in milliseconds: the overview video must stay under a minute (owner: "within one minute"). */
    public const OVERVIEW_STEP_MS = 3600;

    public const PAGE_STEP_MS = 5000;

    /** @var array<string, string> panel page class => page key */
    public const PAGES = [
        \App\Filament\Reseller\Pages\Dashboard::class => 'dashboard',
        \App\Filament\Reseller\Pages\MyStore::class => 'my-store',
        \App\Filament\Reseller\Pages\Products::class => 'products',
        \App\Filament\Reseller\Pages\CreateOrder::class => 'create-order',
        \App\Filament\Reseller\Pages\Orders::class => 'orders',
        \App\Filament\Reseller\Pages\EditOrder::class => 'orders',
        \App\Filament\Reseller\Pages\FraudChecker::class => 'fraud',
        \App\Filament\Reseller\Pages\PayoutAccounts::class => 'payout',
        \App\Filament\Reseller\Pages\Profile::class => 'profile',
        \App\Filament\Reseller\Pages\Earnings::class => 'earnings',
        \App\Filament\Reseller\Pages\Withdrawals::class => 'withdrawals',
    ];

    /** @return list<string> */
    public static function pageKeys(): array
    {
        return array_values(array_unique(array_values(self::PAGES)));
    }

    /**
     * Every step, texts already translated. `overview` = part of the one-minute
     * video; `pages` = the page guides it belongs to.
     *
     * @return list<array{id: string, scene: string, target: string, act: ?string, pages: list<string>, overview: bool, title: string, text: string}>
     */
    public static function steps(): array
    {
        $step = fn (string $id, string $scene, string $target, ?string $act, array $pages, bool $overview, string $title, string $text): array => compact('id', 'scene', 'target', 'act', 'pages', 'overview', 'title', 'text');

        return [
            $step('first-steps', 'dash', '#rg-first', null, ['dashboard'], true, __('Start here'), __('The Get started list has four steps. Do them from top to bottom.')),
            $step('quick-buttons', 'dash', '#rg-quick', null, ['dashboard'], false, __('Quick buttons'), __('Create an order or share your store link from here.')),
            $step('store-name', 'store', '#rg-name', 'type-name', ['my-store'], true, __('Name your store'), __('Your customers see this name. Type it and save.')),
            $step('store-link', 'store', '#rg-link', null, ['my-store'], true, __('Share your store link'), __('Copy this link and post it on Facebook or WhatsApp. Customers can order by themselves.')),
            $step('products-on', 'products', '#rg-sw0', 'switch-on', ['products'], true, __('Switch on what you sell'), __('Turn the switch on and the product is in your store.')),
            $step('products-profit', 'products', '#rg-p0', 'show-profit', ['products'], false, __('See your profit'), __('Suggested price minus your cost is your profit. You decide the price your customer pays.')),
            $step('order-method', 'create1', '#rg-method', null, ['create-order'], true, __('Choose how it is delivered'), __('The store delivers with cash on delivery, or you pay first and use your own courier or zero condition.')),
            $step('order-customer', 'create2', '#rg-customer', 'type-customer', ['create-order'], true, __('Customer details'), __('Name, phone and address. The phone number also checks the courier history.')),
            $step('order-lines', 'create3', '#rg-line', 'set-qty', ['create-order'], true, __('Quantity and your price'), __('Enter the price your customer pays. It cannot go below the store price.')),
            $step('order-summary', 'create4', '#rg-place', null, ['create-order'], true, __('Check and place the order'), __('What the customer pays and your profit are shown here. Then press Create order.')),
            $step('orders-edit', 'orders', '#rg-change', null, ['orders'], true, __('Follow your orders'), __('Press Change to edit an order until the store books the courier.')),
            $step('fraud-check', 'fraud', '#rg-fraud', 'type-fraud', ['fraud'], true, __('Check a customer first'), __('Enter a phone number to see that customer\'s earlier delivery history.')),
            $step('payout-add', 'payout', '#rg-add', 'type-payout', ['payout'], true, __('Add a payout account'), __('Save your bKash or Nagad number once. Your earnings are sent here.')),
            $step('profile-edit', 'profile', '#rg-profile', null, ['profile'], true, __('Your profile'), __('Change your name, email and password here.')),
            $step('earnings-see', 'earn', '#rg-payable', null, ['earnings', 'withdrawals'], true, __('See your earnings'), __('The profit of a delivered order becomes withdrawable. The rest waits for delivery.')),
            $step('withdraw-send', 'wd', '#rg-send', 'type-withdraw', ['earnings', 'withdrawals'], true, __('Request a withdrawal'), __('Pick the account, enter the amount and send the request. The store checks it and pays.')),
            $step('outro', 'outro', '#rg-guide-btn', null, [], true, __('Every page has its own video'), __('Press the Guide button at the top of a page to watch that task again.')),
        ];
    }

    /** Label of a page key, as the portal names it. */
    public static function pageTitle(string $page): string
    {
        return match ($page) {
            'dashboard' => __('Dashboard'),
            'my-store' => __('My Store'),
            'products' => __('Products'),
            'create-order' => __('Create order'),
            'orders' => __('Orders'),
            'fraud' => __('Fraud Checker'),
            'payout' => __('Payout accounts'),
            'profile' => __('Profile'),
            'earnings' => __('Earnings'),
            'withdrawals' => __('Withdrawals'),
            default => '',
        };
    }
}
