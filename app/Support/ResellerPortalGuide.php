<?php

namespace App\Support;

use App\Filament\Reseller\Pages\CreateOrder;
use App\Filament\Reseller\Pages\Dashboard;
use App\Filament\Reseller\Pages\Earnings;
use App\Filament\Reseller\Pages\EditOrder;
use App\Filament\Reseller\Pages\FraudChecker;
use App\Filament\Reseller\Pages\MyStore;
use App\Filament\Reseller\Pages\Orders;
use App\Filament\Reseller\Pages\PayoutAccounts;
use App\Filament\Reseller\Pages\Products;
use App\Filament\Reseller\Pages\Profile;
use App\Filament\Reseller\Pages\Withdrawals;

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
    /**
     * How long each step shows, in milliseconds. Owner request 2026-11-07: every part runs in 3 seconds (it was 5 s for a
     * page guide and 3.6 s in the overview), so the videos get shorter; the overview must stay under a minute.
     */
    public const OVERVIEW_STEP_MS = 3000;

    public const PAGE_STEP_MS = 3000;

    /** @var array<string, string> panel page class => page key */
    public const PAGES = [
        Dashboard::class => 'dashboard',
        MyStore::class => 'my-store',
        Products::class => 'products',
        CreateOrder::class => 'create-order',
        Orders::class => 'orders',
        EditOrder::class => 'orders',
        FraudChecker::class => 'fraud',
        PayoutAccounts::class => 'payout',
        Profile::class => 'profile',
        Earnings::class => 'earnings',
        Withdrawals::class => 'withdrawals',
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
     * @return list<array{id: string, scene: string, target: string, act: ?string, pre: ?string, pages: list<string>, overview: bool, title: string, text: string}>
     */
    public static function steps(): array
    {
        $step = fn (string $id, string $scene, string $target, ?string $act, array $pages, bool $overview, string $title, string $text, ?string $pre = null): array => compact('id', 'scene', 'target', 'act', 'pre', 'pages', 'overview', 'title', 'text');

        return [
            $step('first-steps', 'dash', '#rg-first', null, ['dashboard'], true, __('Start here'), __('The Get started list shows what to do. Red is not started, yellow is started and green is done.')),
            $step('quick-buttons', 'dash', '#rg-qa,#rg-qb', null, ['dashboard'], false, __('Quick buttons'), __('Create an order or share your store link from here.')),
            $step('store-name', 'store', '#rg-name', 'fill', ['my-store'], true, __('Name your store'), __('Your customers see this name. Type it and save.')),
            $step('store-link', 'store', '#rg-link', null, ['my-store'], true, __('Share your store link'), __('Copy this link and post it on Facebook or WhatsApp. Customers can order by themselves.')),
            $step('store-header', 'store', '#rg-details,#rg-logo', null, ['my-store'], false, __('Set up the header'), __('The header is the top of your store. Your store name and logo show there. Add both.')),
            $step('store-footer', 'store', '#rg-footer', null, ['my-store'], false, __('Set up the footer'), __('The footer is the bottom of every page. Add a few lines about you, your WhatsApp or phone and your Facebook page. Until then customers see a plain footer with links that do nothing.')),
            $step('store-look', 'store', '#rg-look', null, ['my-store'], false, __('Banner and colour'), __('Add a banner and a welcome text above your products, and pick your own colour. Press Save when done.')),
            $step('products-find', 'products', '#rg-search', 'fill', ['products'], false, __('Find a product'), __('Type a name or SKU. The Filters button picks a category.')),
            $step('products-on', 'products', '#rg-sw0', 'show:a', ['products'], true, __('Switch on what you sell'), __('Turn the switch on and the product is in your store.')),
            $step('products-profit', 'products', '#rg-profitbox', null, ['products'], false, __('See your profit'), __('Suggested price minus your cost is your profit. You decide the price your customer pays.'), 'show:a'),
            $step('products-many', 'products-bulk', '#rg-bulkbar', null, ['products'], false, __('Arrange many at once'), __('Press Select and tick products. Then add them to your store or set one price rule for all.')),
            $step('products-open', 'products', '#rg-prow', 'show:a', ['products'], false, __('Open a product'), __('Tap a product to open its price box and its share buttons.'), 'show:c'),
            $step('products-price', 'products', '#rg-price', 'swap:1', ['products'], false, __('Set your price'), __('Press + and − or type the price your customer pays. It cannot go below the store price.'), 'show:a'),
            $step('products-percent', 'products', '#rg-chips', 'swap:2', ['products'], false, __('Add a percent in one tap'), __('+10%, +20% or +30% adds that much to the suggested price. = Suggested brings it back.'), 'show:a+swap:1'),
            $step('products-photos', 'products', '#rg-photos', null, ['products'], false, __('Download the photos'), __('Photos saves every picture of the product in one zip file. Post them on Facebook or WhatsApp.'), 'show:a'),
            $step('products-share', 'products', '#rg-wa,#rg-copy', null, ['products'], false, __('Share the product link'), __('WhatsApp sends the link in a message. Copy link lets you paste it anywhere. Customers order from your store.'), 'show:a'),
            $step('order-method', 'create', '#rg-method', null, ['create-order'], true, __('Choose how it is delivered'), __('The store delivers with cash on delivery, or you pay first and use your own courier or zero condition.')),
            $step('order-own', 'create-own', '#rg-courier,#rg-parcel', 'fill', ['create-order'], false, __('My own courier'), __('You pay the store price first and send the parcel yourself. Enter the courier name and the parcel ID.')),
            $step('order-zero', 'create', '#rg-r-zero', null, ['create-order'], false, __('Zero condition'), __('Your customer already paid you. You pay the store price and the delivery charge, and the store delivers with nothing to collect.')),
            $step('order-customer', 'create', '#rg-customer', 'fill', ['create-order'], true, __('Customer details'), __('Name, phone and address. The phone number also checks the courier history.')),
            $step('order-phone', 'create', '#rg-fraudcard', 'show:f', ['create-order'], false, __('Check the customer'), __('Right after the phone number, the customer\'s courier history appears. Think twice about a risky one.'), 'value'),
            $step('order-address', 'create', '#rg-addr,#rg-note', null, ['create-order'], false, __('Address and note'), __('Write house, road, area and district so the courier finds it. Add a note for the courier if needed.'), 'value+show:f'),
            $step('order-pick', 'create', '#rg-prod-p', null, ['create-order'], false, __('Choose a product'), __('Search or pick from the list. The stock is shown, and a sold-out product cannot be chosen.'), 'value+show:p'),
            $step('order-option', 'create', '#rg-opt-o', null, ['create-order'], false, __('Choose an option'), __('A product with options, like size or colour, needs one picked. Each option shows its own stock.'), 'value+show:o'),
            $step('order-lines', 'create', '#rg-qty-c,#rg-price-c', 'swap:1', ['create-order'], true, __('Quantity and your price'), __('Enter the price your customer pays. It cannot go below the store price.'), 'value+show:c'),
            $step('order-more', 'create', '#rg-addline-c', null, ['create-order'], false, __('More than one product'), __('Press Add another product for the next one. Remove drops a line you do not want.'), 'value+show:c'),
            $step('order-advance', 'create-own', '#rg-advance', 'fill', ['create-order'], false, __('Send the money first'), __('For your own courier and zero condition, pay the amount shown, then choose where you paid and enter your number and the transaction ID.')),
            $step('order-amount', 'create-own', '#rg-amount', null, ['create-order'], false, __('If you sent extra'), __('Leave Amount sent empty if you sent exactly the amount. Anything more goes to your deposit and pays your next orders.')),
            $step('order-summary', 'create', '#rg-bar-c', null, ['create-order'], true, __('Check and place the order'), __('What the customer pays and your profit are shown here. Then press Create order.'), 'value+show:c'),
            $step('order-sent', 'orders', '#rg-neworder', null, ['create-order'], false, __('Your order is in'), __('The new order appears in Orders. The store reviews it, and checks your payment first if you paid in advance.')),
            $step('orders-edit', 'orders', '#rg-change', null, ['orders'], true, __('Follow your orders'), __('Press Change to edit an order until the store books the courier.')),
            $step('fraud-check', 'fraud', '#rg-fraud', 'fill', ['fraud'], true, __('Check a customer first'), __('Enter a phone number to see that customer\'s earlier delivery history.')),
            $step('payout-add', 'payout', '#rg-add', 'show:m+fill', ['payout'], true, __('Add a payout account'), __('Save your bKash or Nagad number once. Your earnings are sent here.')),
            $step('profile-edit', 'profile', '#rg-profile', null, ['profile'], true, __('Your profile'), __('Change your name, email and password here.')),
            $step('earnings-see', 'earn', '#rg-payable', null, ['earnings', 'withdrawals'], true, __('See your earnings'), __('The profit of a delivered order becomes withdrawable. The rest waits for delivery.')),
            $step('withdraw-send', 'wd', '#rg-send', 'show:m+fill', ['earnings', 'withdrawals'], true, __('Request a withdrawal'), __('Pick the account, enter the amount and send the request. The store checks it and pays.')),
            $step('outro', 'orders', '#rg-guide-btn', null, [], true, __('Every page has its own video'), __('Press the Guide button at the top of a page to watch that task again.')),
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
