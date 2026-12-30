<?php

namespace App\Filament\Reseller\Pages;

use App\Filament\Reseller\Concerns\WarnsWhenStoreNotSetUp;
use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ResellerCommission;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Services\ResellerApplicationService;
use App\Services\ResellerCommissionService;
use App\Services\ResellerPricing;
use App\Services\ResellerTeamLeaderService;
use App\Services\ResellerTeamOverviewService;
use App\Services\ResellerTeamService;
use App\Support\ClipboardCopy;
use App\Support\CompanyMedia;
use App\Support\LocalTime;
use App\Support\QrCodeSvg;
use App\Support\ResellerBuyingRate;
use App\Support\ResellerContact;
use App\Support\ResellerStoreSetup;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Js;

/**
 * The portal home page. A pending/rejected applicant sees only their status
 * (Phase 2); an approved reseller sees the overview from
 * 13_RESELLER_PORTAL_PLAN.md §3 row 1, redesigned 2026-10-12: a welcome banner
 * with the withdrawable balance, quick actions, this-month cards with a
 * last-month comparison, the store link with a QR code, the order pipeline,
 * the last 5 orders and a 6-month commission chart
 * (App\Filament\Reseller\Widgets\CommissionTrend, embedded directly in the
 * view). Every figure is read through this reseller's own relations.
 */
class Dashboard extends Page
{
    use WarnsWhenStoreNotSetUp;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected string $view = 'filament.reseller.pages.dashboard';

    protected static ?int $navigationSort = 1;

    public static function getNavigationLabel(): string
    {
        return __('Dashboard');
    }

    public function getTitle(): string
    {
        return __('Dashboard');
    }

    /**
     * The shortcuts that sat in a green banner and a row of tiles: now the page's own header buttons, as on the ERP
     * dashboard. Share store copies / shares the store link; with no link yet it opens My Store instead. On a phone
     * only Create order and Share store stay as buttons (`data-header-pinned`); Add products and Withdraw go into the
     * page menu, so no shortcut is shown twice (owner request 2026-11-05).
     *
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        if ($this->reseller()->reseller_status !== 'approved') {
            return [];
        }

        $storeUrl = $this->storeUrl();

        return [
            Action::make('createOrder')
                ->label(__('Create order'))
                ->icon(Heroicon::OutlinedPlusCircle)
                ->extraAttributes(['data-header-pinned' => true])
                ->url(CreateOrder::getUrl()),
            Action::make('addProducts')
                ->label(__('Add products'))
                ->icon(Heroicon::OutlinedSquares2x2)
                ->color('gray')
                ->url(Products::getUrl()),
            Action::make('withdraw')
                ->label(__('Withdraw'))
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('gray')
                ->url(Withdrawals::getUrl()),
            $this->storeShortcut($storeUrl),
        ];
    }

    /**
     * The fourth shortcut. Share store copies / shares the link; before the minimum store setup is done it only
     * warns (owner request 2026-12-10); with no link yet it opens My Store instead.
     */
    protected function storeShortcut(?string $storeUrl): Action
    {
        if ($storeUrl === null) {
            return Action::make('myStore')
                ->label(MyStore::getNavigationLabel())
                ->icon(Heroicon::OutlinedBuildingStorefront)
                ->color('gray')
                ->extraAttributes(['data-header-pinned' => true])
                ->url(MyStore::getUrl());
        }

        $share = Action::make('shareStore')
            ->label(__('Share store'))
            ->icon(Heroicon::OutlinedShare)
            ->color('gray');

        if (! $this->storeIsSetUp()) {
            return $share->extraAttributes(['data-header-pinned' => true])->action(fn () => $this->warnStoreNotSetUp());
        }

        return $share->extraAttributes(['data-header-pinned' => true, 'x-on:click' => 'if (navigator.share) { navigator.share({ url: '.Js::from($storeUrl)->toHtml().' }).catch(() => {}) } else { '.ClipboardCopy::alpineHandler($storeUrl, __('Copied to clipboard')).' }']);
    }

    public function reseller(): Customer
    {
        /** @var Customer $customer */
        $customer = Filament::auth()->user();

        return $customer->actingReseller() ?? $customer;
    }

    /** Phase 3: staff land on Orders -- the dashboard shows money. */
    public function mount(): void
    {
        $user = Filament::auth()->user();

        if ($user instanceof Customer && $user->isResellerStaff()) {
            $this->redirect(Orders::getUrl());
        }
    }

    protected function company(): ?Company
    {
        return app(CompanyContext::class)->company();
    }

    public function currency(): string
    {
        return $this->company()?->currency ?: 'BDT';
    }

    /** @return array{pending: float, earned: float, withdrawn: float, in_process: float, available: float} */
    public function balances(): array
    {
        return app(ResellerCommissionService::class)->balances($this->reseller());
    }

    public function waitingForDeliveryCount(): int
    {
        return $this->reseller()->resellerOrders()
            ->whereIn('status', Order::ACCOUNTED_STATUSES)
            // Completed without a courier booking (own courier, handed over in person) is delivered too.
            ->where('status', '!=', Order::STATUS_COMPLETED)
            ->whereNotIn('delivery_status', [
                CourierBooking::STATUS_DELIVERED,
                CourierBooking::STATUS_RETURNED,
                CourierBooking::STATUS_CANCELLED,
                CourierBooking::STATUS_FAILED,
            ])
            ->count();
    }

    /**
     * Phase 1: orders still being worked on - confirmed or processing.
     * Draft, completed, cancelled and returned orders are not pending.
     * Scoped to this reseller's own orders only.
     */
    public function pendingOrdersCount(): int
    {
        return $this->reseller()->resellerOrders()
            ->whereIn('status', [Order::STATUS_CONFIRMED, Order::STATUS_PROCESSING])
            ->count();
    }

    /** "Good morning" / "Good afternoon" / "Good evening" by the company's local time. */
    public function greeting(): string
    {
        $hour = LocalTime::now()->hour;

        return match (true) {
            $hour < 12 => __('Good morning'),
            $hour < 17 => __('Good afternoon'),
            default => __('Good evening'),
        };
    }

    /**
     * Configured company contact links and portal routes shown on the pending / rejected screens.
     *
     * @return array{phone: ?string, tel_url: ?string, whatsapp_url: ?string, guide_url: ?string}
     */
    public function supportLinks(): array
    {
        $company = $this->company();

        return ResellerContact::links($company) + [
            'guide_url' => ($company?->storefrontSetting?->reseller_guide_enabled ?? true) ? route('reseller.portal.guide') : null,
        ];
    }

    /**
     * The four overview cards: this month so far, set against the same days of
     * last month, with the last 14 days as a sparkline. Only this reseller's
     * own orders and commissions are read.
     *
     * @return array<string, mixed>
     */
    public function kpis(): array
    {
        $today = LocalTime::now()->startOfDay();
        $monthStart = $today->copy()->startOfMonth();
        $previousStart = $monthStart->copy()->subMonthNoOverflow();
        $previousEnd = $previousStart->copy()->addDays($today->day - 1)->min($previousStart->copy()->endOfMonth())->startOfDay();
        $sparkStart = $today->copy()->subDays(13);

        $days = [];

        for ($day = $sparkStart->copy(); $day->lte($today); $day->addDay()) {
            $days[$day->toDateString()] = ['orders' => 0, 'sales' => 0.0, 'commission' => 0.0];
        }

        $totals = [
            'current' => ['orders' => 0, 'sales' => 0.0, 'commission' => 0.0],
            'previous' => ['orders' => 0, 'sales' => 0.0, 'commission' => 0.0],
        ];

        $tally = function (string $date, string $metric, float $amount) use (&$totals, &$days, $monthStart, $today, $previousStart, $previousEnd): void {
            $when = Carbon::parse($date);
            $period = match (true) {
                $when->between($monthStart, $today) => 'current',
                $when->between($previousStart, $previousEnd) => 'previous',
                default => null,
            };

            if ($period !== null) {
                $totals[$period][$metric] += $amount;
            }

            if (isset($days[$date])) {
                $days[$date][$metric] += $amount;
            }
        };

        $this->reseller()->resellerOrders()
            ->whereIn('status', Order::ACCOUNTED_STATUSES)
            ->whereDate('order_date', '>=', $previousStart)
            ->with('items')
            ->get()
            ->each(function (Order $order) use ($tally): void {
                $date = $order->order_date?->toDateString();

                if ($date === null) {
                    return;
                }

                $tally($date, 'orders', 1);
                // Own-courier orders count at the reseller's own sale price.
                $tally($date, 'sales', $order->buyerTotal());
            });

        ResellerCommission::query()
            ->where('customer_id', $this->reseller()->getKey())
            ->where('status', ResellerCommission::STATUS_PAYABLE)
            ->where('payable_at', '>=', $previousStart)
            ->get(['amount', 'payable_at'])
            ->each(function (ResellerCommission $commission) use ($tally): void {
                if ($commission->payable_at !== null) {
                    $tally($commission->payable_at->toDateString(), 'commission', (float) $commission->amount);
                }
            });

        $card = function (string $metric) use ($totals, $days): array {
            $current = $totals['current'][$metric];
            $previous = $totals['previous'][$metric];

            return [
                'value' => $metric === 'orders' ? (int) $current : round($current, 2),
                // No percentage when there is nothing to compare with.
                'delta' => $previous > 0 ? (int) round(($current - $previous) / $previous * 100) : null,
                'spark' => array_map($metric === 'orders' ? intval(...) : floatval(...), array_column($days, $metric)),
            ];
        };

        $todayKey = $today->toDateString();
        $last7 = array_slice($days, -7, 7, true);

        return [
            'orders' => $card('orders'),
            'sales' => $card('sales'),
            'commission' => $card('commission'),
            // Phase 1: today's figures come from the same tally loop above
            // (accounted statuses, order_date, buyerTotal) - no extra query.
            'today' => [
                'orders' => (int) ($days[$todayKey]['orders'] ?? 0),
                'sales' => round((float) ($days[$todayKey]['sales'] ?? 0), 2),
            ],
            'last7' => [
                'labels' => array_keys($last7),
                'sales' => array_map(floatval(...), array_column($last7, 'sales')),
                'total' => round(array_sum(array_column($last7, 'sales')), 2),
            ],
        ];
    }

    /**
     * How many of this reseller's orders are in each live stage, in the order
     * a parcel moves through them, plus the closed ones.
     *
     * @return array{steps: array<string, int>, closed: array<string, int>}
     */
    public function pipeline(): array
    {
        $counts = array_fill_keys([
            Order::STAGE_CONFIRMED, Order::STAGE_PROCESSING, Order::STAGE_SHIPPING, Order::STAGE_COMPLETED,
            Order::STATUS_CANCELLED, Order::STATUS_RETURNED,
        ], 0);

        $this->reseller()->resellerOrders()->toBase()
            ->selectRaw('status, delivery_status, count(*) as total')
            ->groupBy('status', 'delivery_status')
            ->get()
            ->each(function (object $row) use (&$counts): void {
                $stage = (new Order)->forceFill(['status' => $row->status, 'delivery_status' => $row->delivery_status])->workflowStage();

                if (array_key_exists($stage, $counts)) {
                    $counts[$stage] += (int) $row->total;
                }
            });

        return [
            'steps' => array_intersect_key($counts, array_flip([
                Order::STAGE_CONFIRMED, Order::STAGE_PROCESSING, Order::STAGE_SHIPPING, Order::STAGE_COMPLETED,
            ])),
            'closed' => array_filter(array_intersect_key($counts, array_flip([Order::STATUS_CANCELLED, Order::STATUS_RETURNED]))),
        ];
    }

    /** @return Collection<int, Order> */
    public function recentOrders(): Collection
    {
        return $this->reseller()->resellerOrders()
            ->with(['customer', 'items.product'])
            ->latest('order_date')
            ->latest('id')
            ->limit(5)
            ->get();
    }

    /** The first product's photo and name for an order row, with how many other lines it has. */
    public function orderSummary(Order $order): array
    {
        $first = $order->items->first();
        $product = $first?->product;
        $path = $product ? ($product->image ?: Arr::first($product->gallery_images ?? [])) : null;

        return [
            'name' => $product ? $product->name.($first->variant_label ? ' ('.$first->variant_label.')' : '') : '—',
            'image' => $product ? CompanyMedia::filamentPublicUrl($path, $product) : null,
            'more' => max(0, $order->items->count() - 1),
        ];
    }

    /**
     * A turned-down applicant asks again, without leaving the portal (they are signed in, so the public application
     * form would only send them back here). The application goes to pending and staff are told, like a new one.
     */
    public function reapplyAction(): Action
    {
        return Action::make('reapply')
            ->label(__('Apply again'))
            ->visible(fn (): bool => $this->reseller()->reseller_status === 'rejected')
            ->modalHeading(__('Apply again'))
            ->fillForm(fn (): array => ['business_name' => $this->reseller()->business_name])
            ->schema([
                TextInput::make('business_name')
                    ->label(__('Business name'))
                    ->required()
                    ->maxLength(255),
                Textarea::make('note')
                    ->label(__('Note (optional)'))
                    ->maxLength(1000),
            ])
            ->action(function (array $data): void {
                abort_unless(app(ResellerApplicationService::class)->applyAgain($this->reseller(), $data['business_name'], $data['note'] ?? null), 403);

                Notification::make()->success()->title(__('Your application has been sent again.'))->send();
            });
    }

    /**
     * The company's notice for resellers (Reseller Settings → Portal
     * announcement), or null when it is off or empty.
     */
    /**
     * The store's training and tips links (Reseller Settings). Only web addresses are ever linked.
     *
     * @return list<array{title: string, url: string}>
     */
    public function trainingLinks(): array
    {
        return static::trainingLinksOf($this->company()?->storefrontSetting);
    }

    /**
     * The same, for the StorX panel's API too.
     *
     * @return list<array{title: string, url: string}>
     */
    public static function trainingLinksOf(?StorefrontSetting $setting): array
    {
        return collect($setting?->reseller_training_links ?? [])
            ->filter(fn ($link): bool => filled($link['title'] ?? null) && preg_match('#^https?://#i', (string) ($link['url'] ?? '')) === 1)
            ->values()
            ->all();
    }

    public function announcement(): ?string
    {
        return static::announcementOf($this->company()?->storefrontSetting);
    }

    /** The same, for the StorX panel's API too. */
    public static function announcementOf(?StorefrontSetting $setting): ?string
    {
        if (! $setting || ! $setting->reseller_announcement_enabled || blank($setting->reseller_announcement)) {
            return null;
        }

        return trim((string) $setting->reseller_announcement);
    }

    /**
     * The first things a new reseller sets up, each with whether it is done and
     * where to do it. The checklist disappears once everything is done.
     *
     * @return list<array{key: string, label: string, hint: string, done: bool, state: string, url: string}>
     */
    public function firstSteps(): array
    {
        $reseller = $this->reseller();
        $store = ResellerStoreSetup::states($reseller);

        $steps = [
            ['store-name', __('Name your store'), __('Your customers see this name, not ours.'), filled($reseller->reseller_store_name), MyStore::getUrl()],
            ['header', __('Set up your store header'), __('Your store name and logo, shown at the top of every page.'), $store['header'] === ResellerStoreSetup::DONE, MyStore::getUrl(), $store['header']],
            ['footer', __('Set up your store footer'), __('A few lines about you, and your WhatsApp or phone, shown at the bottom of every page.'), $store['footer'] === ResellerStoreSetup::DONE, MyStore::getUrl(), $store['footer']],
            ['company-address', __('Add your company address'), __('Shown on your store\'s About us and Privacy policy pages.'), filled($reseller->reseller_company_address), MyStore::getUrl()],
            ['look', __('Add a banner and your colour'), __('A banner and welcome text above your products, in your own colour.'), $store['look'] === ResellerStoreSetup::DONE, MyStore::getUrl(), $store['look']],
            ['products', __('Add products to your store'), __('Pick what you sell and set your prices.'), $reseller->resellerProducts()->where('is_active', true)->exists(), Products::getUrl()],
            ['payout-account', __('Add a payout account'), __('This is where your profit is sent when you withdraw.'), $reseller->resellerPayoutAccounts()->exists(), PayoutAccounts::getUrl()],
            ['first-order', __('Get your first order'), __('Share your store link, or create an order yourself.'), $reseller->resellerOrders()->exists(), CreateOrder::getUrl()],
        ];

        // state: done = green, partial = yellow (started), none = red (not touched yet).
        return array_map(fn (array $step): array => [
            'key' => $step[0],
            'label' => $step[1],
            'hint' => $step[2],
            'done' => $step[3],
            'state' => $step[3] ? ResellerStoreSetup::DONE : ($step[5] ?? ResellerStoreSetup::NONE),
            'url' => $step[4],
        ], $steps);
    }

    /** The store set-up reminder (header, footer, look) is due: something is not done and "later" was not pressed today. */
    public function storeSetupReminderDue(): bool
    {
        return ResellerStoreSetup::reminderDue($this->reseller());
    }

    /** "Remind me later": hides the reminder for a day. The red steps in the list stay. */
    public function snoozeStoreSetup(): void
    {
        ResellerStoreSetup::snooze($this->reseller());
    }

    /**
     * The products this reseller sold the most pieces of in the last 30 days,
     * from their own orders only (cancelled, returned and draft orders do not
     * count). A product that no longer exists is left out.
     *
     * @return list<array{name: string, image: ?string, pieces: int}>
     */
    public function bestSellers(): array
    {
        $ownOrderIds = $this->reseller()->resellerOrders()
            ->whereIn('status', Order::ACCOUNTED_STATUSES)
            ->whereDate('order_date', '>=', LocalTime::now()->subDays(29)->toDateString())
            ->select('orders.id');

        $totals = OrderItem::query()
            ->whereIn('order_id', $ownOrderIds)
            ->selectRaw('product_id, SUM(quantity) as pieces')
            ->groupBy('product_id')
            ->orderByDesc('pieces')
            ->orderBy('product_id')
            ->limit(5)
            ->pluck('pieces', 'product_id');

        if ($totals->isEmpty()) {
            return [];
        }

        $products = Product::query()->whereIn('id', $totals->keys())->get()->keyBy('id');

        return $totals
            ->map(function ($pieces, $productId) use ($products): ?array {
                /** @var Product|null $product */
                $product = $products->get($productId);

                if (! $product) {
                    return null;
                }

                $path = $product->image ?: Arr::first($product->gallery_images ?? []);

                return [
                    'name' => $product->name,
                    'image' => CompanyMedia::filamentPublicUrl($path, $product),
                    'pieces' => (int) $pieces,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * What sold best across the whole store in the last 30 days, so a reseller knows what to put in theirs. Only
     * products they can sell, in order of sales, and never how many: the store's sales volume is not theirs to see.
     *
     * @return list<array{name: string, image: ?string, inStore: bool, url: string}>
     */
    public function storeBestSellers(): array
    {
        $reseller = $this->reseller();
        $company = $this->company();

        if (! $company || ! $reseller->isApprovedReseller()) {
            return [];
        }

        // The same ranking for every reseller of the company, so it is added up once in a while, not on every visit.
        $ranked = Cache::remember('reseller-store-best-sellers:'.$company->getKey(), now()->addMinutes(30), fn (): array => OrderItem::query()
            ->whereIn('order_id', Order::query()
                ->where('orders.company_id', $company->getKey())
                ->whereIn('status', Order::ACCOUNTED_STATUSES)
                ->whereDate('order_date', '>=', LocalTime::now()->subDays(29)->toDateString())
                ->select('orders.id'))
            ->selectRaw('product_id, SUM(quantity) as pieces')
            ->groupBy('product_id')
            ->orderByDesc('pieces')
            ->orderBy('product_id')
            ->limit(40)
            ->pluck('product_id')
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->all());

        if ($ranked === []) {
            return [];
        }

        $rate = ResellerBuyingRate::for($reseller);
        // The same products the Products page offers, so none leads to an empty search.
        $products = Product::query()
            ->where('company_id', $company->getKey())
            ->whereIn('id', $ranked)
            ->where('is_active', true)
            ->where('status', Product::STATUS_AVAILABLE)
            ->availableToBuy()
            ->with('variants')
            ->get()
            ->keyBy(fn (Product $product): int => (int) $product->getKey());
        $mine = $reseller->resellerProducts()->where('is_active', true)->pluck('product_id')->map(fn ($id): int => (int) $id)->all();

        return collect($ranked)
            ->map(fn (int $id): ?Product => $products->get($id))
            ->filter(fn (?Product $product): bool => $product !== null && ($product->has_variants
                ? $product->variants->where('is_active', true)->contains(fn ($variant): bool => $variant->setRelation('product', $product)->resellerCost($rate) !== null)
                : ResellerPricing::basePrice($product, $rate) !== null))
            ->take(6)
            ->map(fn (Product $product): array => [
                'name' => $product->name,
                'image' => CompanyMedia::filamentPublicUrl($product->image ?: Arr::first($product->gallery_images ?? []), $product),
                'inStore' => in_array((int) $product->getKey(), $mine, true),
                'url' => Products::getUrl(['search' => $product->sku ?: $product->name]),
            ])
            ->values()
            ->all();
    }

    /**
     * Products the reseller has in their store that a buyer cannot order right now because the stock ran out.
     *
     * @return list<string> their names
     */
    public function soldOutInStore(): array
    {
        $reseller = $this->reseller();
        $company = $this->company();

        if (! $company || ! $reseller->isApprovedReseller()) {
            return [];
        }

        $mine = $reseller->resellerProducts()->where('is_active', true)->pluck('product_id');

        if ($mine->isEmpty()) {
            return [];
        }

        $products = fn () => Product::query()
            ->where('company_id', $company->getKey())
            ->whereIn('id', $mine)
            ->where('is_active', true)
            ->where('status', Product::STATUS_AVAILABLE);

        return $products()
            ->whereNotIn('id', $products()->availableToBuy()->select('products.id'))
            ->orderBy('name')
            ->pluck('name')
            ->all();
    }

    public function hasStoreSlug(): bool
    {
        return filled($this->reseller()->reseller_slug);
    }

    public function storeUrl(): ?string
    {
        return $this->reseller()->resellerStoreUrl();
    }

    /** The store link as a QR code, for printing on a card or showing a walk-in customer. */
    /**
     * The team leader program on the home page: a leader's figures, or how far the reseller is from applying.
     * Null while the program is not theirs to see.
     *
     * @return array{leads: bool, members: int, earned: float, pending: float, held: float, delivered: int, required: int}|null
     */
    public function teamCard(): ?array
    {
        if (! ReferralTeam::canAccess()) {
            return null;
        }

        $reseller = $this->reseller();
        $leads = $reseller->hasLeaderRate();
        $leaders = app(ResellerTeamLeaderService::class);
        $money = $leads ? app(ResellerTeamService::class)->balances($reseller) : ['pending' => 0.0, 'earned' => 0.0, 'held' => 0.0];

        return [
            'leads' => $leads,
            'members' => $leads ? app(ResellerTeamOverviewService::class)->members($reseller)->where('reseller_status', 'approved')->count() : 0,
            ...$money,
            'delivered' => $leads ? 0 : $leaders->delivered($reseller),
            'required' => $leads ? 0 : $leaders->required($reseller),
        ];
    }

    public function storeQrCode(): ?string
    {
        $url = $this->storeUrl();

        return $url ? QrCodeSvg::dataUri($url) : null;
    }

    /** The reseller picked a subdomain that is not reachable yet (My store shows the countdown). */
    public function subdomainIsSettingUp(): bool
    {
        $reseller = $this->reseller();

        return filled($reseller->reseller_subdomain) && ! $reseller->resellerSubdomainIsReady();
    }
}
