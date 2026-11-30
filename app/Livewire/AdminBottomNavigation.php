<?php

namespace App\Livewire;

use App\Filament\Pages\EmailInbox;
use App\Filament\Pages\EmailInboxSettings;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Purchases\PurchaseResource;
use App\Models\Expense;
use App\Models\Order;
use App\Models\Product;
use App\Models\Purchase;
use App\Services\CompanyContext;
use App\Services\CompanySettingsService;
use App\Services\OrderPopupDraftService;
use App\Services\OrderStockCheckService;
use App\Support\CompanySwitcher;
use App\Support\MailApp;
use App\Support\ModuleGuard;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard;
use Filament\Resources\Resource;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

/**
 * The phone-width bottom bar of the admin panel (owner request 2026-11-01).
 *
 * It takes over from the header's navigation icons below the large
 * breakpoint, where the sidebar is hidden: Dashboard and the company switch on
 * the left, a raised "+" in the middle, Orders and Products on the right.
 * The "+" opens a small menu — create an order, add a product, a purchase or
 * an expense — and each choice opens the real create form in a popup, so the
 * form is filled in right where the user is, without leaving the page.
 *
 * The popups reuse each resource's own form schema and the same rules as its
 * Create page (order: stock check + first payment account; product: stock
 * from the form), so a record made here is the same record the page makes.
 */
class AdminBottomNavigation extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions {
        callMountedAction as protected callMountedActionWithoutReporting;
        mountAction as protected mountActionWithoutDraftReset;
    }
    use InteractsWithSchemas;

    private const PANEL = 'admin';

    /** Which tab is the page being viewed (dashboard / orders / products), fixed when the page loads. */
    public string $activeTab = '';

    /**
     * The draft order the open "Create New Order" popup keeps saved (owner request 2026-11-28; OrderPopupDraftService).
     * Locked: the browser can never point it at another order.
     */
    #[Locked]
    public ?int $autosavedOrderId = null;

    /** What the saved draft held when it was last written, so the popup saves again only when something changed. */
    #[Locked]
    public string $autosavedOrderFingerprint = '';

    public function mount(): void
    {
        $this->activeTab = ModuleGuard::run('admin.bottom-navigation.active-tab', fn (): string => $this->resolveActiveTab(), '');
    }

    public function render(): View
    {
        $data = ModuleGuard::run(
            'admin.bottom-navigation',
            fn (): array => $this->viewData(),
            ['hidden' => true],
        );

        return view('filament.partials.admin-bottom-navigation', $data);
    }

    /**
     * @return array<string, mixed>
     */
    protected function viewData(): array
    {
        if (MailApp::isRequest()) {
            return $this->mailViewData();
        }

        $tabs = [
            'dashboard' => [
                'label' => __('Dashboard'),
                'icon' => 'heroicon-o-home',
                'url' => Dashboard::getUrl(panel: self::PANEL),
                'visible' => true,
            ],
            'orders' => [
                'label' => __('Orders'),
                'icon' => 'heroicon-o-clipboard-document-list',
                'url' => OrderResource::getUrl('index', panel: self::PANEL),
                'visible' => OrderResource::canViewAny(),
            ],
            'products' => [
                'label' => __('Products'),
                'icon' => 'heroicon-o-cube',
                'url' => ProductResource::getUrl('index', panel: self::PANEL),
                'visible' => ProductResource::canViewAny(),
            ],
        ];

        $quickActions = array_values(array_filter([
            ['name' => 'createOrder', 'label' => __('Create New Order'), 'icon' => 'heroicon-o-shopping-cart', 'allowed' => OrderResource::canCreate()],
            ['name' => 'createProduct', 'label' => __('Add New Product'), 'icon' => 'heroicon-o-cube', 'allowed' => ProductResource::canCreate()],
            ['name' => 'createPurchase', 'label' => __('Add New Purchase'), 'icon' => 'heroicon-o-shopping-bag', 'allowed' => PurchaseResource::canCreate()],
            ['name' => 'createExpense', 'label' => __('Add New Expense'), 'icon' => 'heroicon-o-receipt-percent', 'allowed' => ExpenseResource::canCreate()],
        ], fn (array $action): bool => $action['allowed']));

        return [
            'hidden' => false,
            'tabs' => $tabs,
            'activeTab' => $this->activeTab,
            'quickActions' => $quickActions,
            ...$this->companyData(),
            'moreGroups' => $this->moreNavigation(),
        ];
    }

    /**
     * What the company switch needs, shared by the ERP bar and ZamZam Mail's: the switcher data (null when the user has
     * one company only), each company's name and favicon, and the current one's name, favicon and initial.
     *
     * @return array<string, mixed>
     */
    protected function companyData(): array
    {
        $company = CompanySwitcher::for(auth()->user());
        $companySettings = app(CompanySettingsService::class);
        $currentCompany = app(CompanyContext::class)->company();

        $companyOptions = [];
        $selectedFavicon = null;

        if ($company) {
            foreach ($company['companies'] as $option) {
                $favicon = $companySettings->faviconUrl($option);
                $optionData = [
                    'id' => (string) $option->getKey(),
                    'name' => $option->name,
                    'favicon' => $favicon,
                    'initial' => mb_strtoupper(mb_substr($option->name, 0, 1)),
                ];

                $companyOptions[] = $optionData;

                if ($company['selected'] === (string) $option->getKey()) {
                    $selectedFavicon = $favicon;
                }
            }
        } else {
            $selectedFavicon = $companySettings->faviconUrl($currentCompany);
        }

        $selectedName = $company['selectedName'] ?? $currentCompany?->name ?? __('Select company');
        $selectedIsAll = ($company['selected'] ?? null) === 'all';
        $companyInitial = $selectedIsAll
            ? null
            : mb_strtoupper(mb_substr($selectedName, 0, 1));

        return [
            'company' => $company,
            'companyOptions' => $companyOptions,
            'selectedName' => $selectedName,
            'selectedIsAll' => $selectedIsAll,
            'selectedFavicon' => $selectedFavicon,
            'companyInitial' => $companyInitial,
        ];
    }

    /**
     * Navigation groups for the More sheet, already filtered by Filament's
     * authorization rules. A group -> page -> child item shape keeps the sheet
     * useful without turning it into a second sidebar.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function moreNavigation(): array
    {
        $groups = [];
        $general = [];
        $generalIndex = 0;

        foreach (filament()->getNavigation() as $groupIndex => $group) {
            $groupLabel = $this->translated(trim(strip_tags((string) ($group->getLabel() ?: ''))));
            $groupItems = [];

            foreach ($group->getItems() as $item) {
                $itemLabel = $this->translated(trim(strip_tags((string) $item->getLabel())));
                $children = $this->navigationItemChildren($item);

                // Filament returns one ungrouped navigation list for the admin
                // panel; its cluster items are the real menu groups (CRM, Sales,
                // Finance, ...). Promote those items to level 1 instead of
                // showing one flat "General" list.
                if ($groupLabel === '' && $children !== []) {
                    $groups[] = $this->moreGroupData(
                        key: 'group-'.$groupIndex.'-'.$generalIndex++,
                        label: $itemLabel,
                        icon: $this->iconName($item->getIcon(), 'heroicon-o-rectangle-group'),
                        active: $item->isActive(),
                        items: $children,
                    );

                    continue;
                }

                $itemData = $this->navigationItemData($item);

                if ($itemData !== null) {
                    $groupItems[] = $itemData;
                }
            }

            if ($groupLabel !== '' && $groupItems !== []) {
                $groups[] = $this->moreGroupData(
                    key: 'group-'.$groupIndex,
                    label: $groupLabel,
                    icon: $this->iconName($group->getIcon(), 'heroicon-o-rectangle-group'),
                    active: $group->isActive(),
                    items: $groupItems,
                );
            } elseif ($groupLabel === '') {
                $general = [...$general, ...$groupItems];
            }
        }

        if ($general !== []) {
            array_unshift($groups, $this->moreGroupData(
                key: 'group-general',
                label: __('General'),
                icon: 'heroicon-o-squares-2x2',
                active: false,
                items: $general,
            ));
        }

        return $groups;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    /** A menu name that the sidebar translates on screen (the sidebar view does it per item) reads the same here. */
    protected function translated(string $label): string
    {
        return $label === '' ? $label : __($label);
    }

    protected function moreGroupData(string $key, string $label, string $icon, bool $active, array $items): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'icon' => $icon,
            'active' => $active,
            'search' => mb_strtolower(implode(' ', array_filter([
                $label,
                ...array_map(fn (array $item): string => $item['search'], $items),
            ]))),
            'items' => $items,
        ];
    }

    protected function iconName(mixed $icon, string $fallback): string
    {
        $name = $icon instanceof \BackedEnum ? (string) $icon->value : $icon;

        if (! is_string($name) || $name === '') {
            return $fallback;
        }

        // Filament's Heroicon enum value is "o-…"/"s-…"; the icon component
        // needs the "heroicon-" set prefix.
        if (preg_match('/^[os]-/', $name) === 1) {
            return 'heroicon-'.$name;
        }

        return $name;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function navigationItemChildren(mixed $item): array
    {
        $children = [];

        foreach ($item->getChildItems() as $child) {
            $childData = $this->navigationItemData($child);

            if ($childData !== null) {
                $children[] = $childData;
            }
        }

        return $children;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function navigationItemData(mixed $item): ?array
    {
        $url = $item->getUrl();
        $children = $this->navigationItemChildren($item);

        if (blank($url) && $children === []) {
            return null;
        }

        $label = $this->translated(trim(strip_tags((string) $item->getLabel())));
        $badge = $item->getBadge();

        return [
            'label' => $label,
            'icon' => $this->iconName($item->getIcon(), 'heroicon-o-document-text'),
            'url' => blank($url) ? null : (string) $url,
            'active' => $item->isActive(),
            'badge' => filled($badge) ? (string) $badge : null,
            'badgeColor' => filled($badge) ? $item->getBadgeColor($badge) : null,
            'badgeTooltip' => filled($badge) ? $item->getBadgeTooltip($badge) : null,
            'newTab' => $item->shouldOpenUrlInNewTab(),
            'children' => $children,
            'search' => mb_strtolower($label.' '.implode(' ', array_map(fn (array $child): string => $child['search'], $children))),
        ];
    }

    /**
     * ZamZam Mail's bar: Inbox, Search, Compose and Settings, each only when the user may open it. Search and Compose
     * open the inbox with ?do=search / ?do=compose (EmailInbox::mount()).
     *
     * @return array<string, mixed>
     */
    protected function mailViewData(): array
    {
        $inbox = EmailInbox::getUrl(panel: self::PANEL);
        $canManage = auth()->user()?->hasPermission('crm.manage') ?? false;

        $tabs = array_filter([
            'inbox' => ['label' => __('Inbox'), 'icon' => 'heroicon-o-inbox', 'url' => $inbox, 'visible' => EmailInbox::canAccess()],
            'search' => ['label' => __('Search'), 'icon' => 'heroicon-o-magnifying-glass', 'url' => $inbox.'?do=search', 'visible' => EmailInbox::canAccess()],
            'compose' => ['label' => __('Compose'), 'icon' => 'heroicon-o-pencil-square', 'url' => $inbox.'?do=compose', 'visible' => $canManage],
            'settings' => ['label' => __('Settings'), 'icon' => 'heroicon-o-cog-6-tooth', 'url' => EmailInboxSettings::getUrl(panel: self::PANEL), 'visible' => EmailInboxSettings::canAccess()],
        ], fn (array $tab): bool => $tab['visible']);

        return [
            'hidden' => false,
            'mailMode' => true,
            'tabs' => $tabs,
            'activeTab' => $this->activeTab,
            'quickActions' => [],
            // The top bar's company dropdown is hidden on a phone, so the bar carries the switch (a fifth button and the
            // ERP bar's company sheet) for staff who work for more than one company.
            ...$this->companyData(),
        ];
    }

    protected function resolveActiveTab(): string
    {
        $current = rtrim(url()->current(), '/');

        if (MailApp::isRequest()) {
            return match (true) {
                $current === rtrim(EmailInboxSettings::getUrl(panel: self::PANEL), '/') => 'settings',
                $current === rtrim(EmailInbox::getUrl(panel: self::PANEL), '/') => match (request()->query('do')) {
                    'search' => 'search',
                    'compose' => 'compose',
                    default => 'inbox',
                },
                default => '',
            };
        }

        $isAt = fn (string $url): bool => $current === rtrim($url, '/')
            || str_starts_with($current, rtrim($url, '/').'/');

        return match (true) {
            $current === rtrim(Dashboard::getUrl(panel: self::PANEL), '/') => 'dashboard',
            $isAt(OrderResource::getUrl('index', panel: self::PANEL)) => 'orders',
            $isAt(ProductResource::getUrl('index', panel: self::PANEL)) => 'products',
            default => 'more',
        };
    }

    /**
     * An order's items are saved after the order itself, and a stock movement
     * rejected there raises its error under a key such as "quantity" that no
     * field of the form owns — so nothing showed and the save just seemed to do
     * nothing (the same trap ReportsStockErrors closes on the Create page).
     * Show those errors as a notification; errors that belong to a form field
     * stay on the field.
     */
    /** A freshly opened "Create New Order" popup starts a new draft; the one of the popup closed before is left in Orders. */
    public function mountAction(string $name, array $arguments = [], array $context = []): mixed
    {
        if ($name === 'createOrder') {
            $this->autosavedOrderId = null;
            $this->autosavedOrderFingerprint = '';
        }

        return $this->mountActionWithoutDraftReset($name, $arguments, $context);
    }

    /**
     * After every round trip: while the order popup is open and has a customer and a product, keep it saved as a
     * draft order, so closing the popup by mistake does not lose it. Never breaks the popup: a failure is reported
     * (Deploy Error Logs) and the popup carries on.
     */
    public function dehydrate(): void
    {
        if (($this->mountedActions[0]['name'] ?? null) !== 'createOrder') {
            return;
        }

        try {
            if (! OrderResource::canCreate()) {
                return;
            }

            $drafts = app(OrderPopupDraftService::class);
            $state = (array) ($this->mountedActions[0]['data'] ?? []);

            if (! $drafts->isReady($state)) {
                return;
            }

            $fingerprint = $drafts->fingerprint($state);

            if ($this->autosavedOrderId !== null && $fingerprint === $this->autosavedOrderFingerprint) {
                return;
            }

            $isFirstSave = $this->autosavedOrderId === null;
            $order = $drafts->save($state, $this->autosavedOrderId);

            if (! $order) {
                return;
            }

            $this->autosavedOrderId = (int) $order->getKey();
            $this->autosavedOrderFingerprint = $fingerprint;

            if ($isFirstSave) {
                Notification::make()
                    ->title(__('Saved as a draft'))
                    ->body(__('This order is saved as a draft while you fill it in. If you close this window, find it in Orders with the status Draft.'))
                    ->success()
                    ->send();
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    public function callMountedAction(array $arguments = []): mixed
    {
        try {
            return $this->callMountedActionWithoutReporting($arguments);
        } catch (ValidationException $exception) {
            $errors = $exception->errors();
            $fieldErrors = array_filter($errors, fn (string $key): bool => str_starts_with($key, 'mountedActions.'), ARRAY_FILTER_USE_KEY);

            if (count($fieldErrors) === count($errors)) {
                throw $exception;
            }

            Notification::make()
                ->title(__('The record could not be saved'))
                ->body(collect($errors)->flatten()->unique()->implode(' '))
                ->danger()
                ->persistent()
                ->send();

            if ($fieldErrors !== []) {
                $this->setErrorBag($fieldErrors);
            }

            return null;
        }
    }

    public function createOrderAction(): CreateAction
    {
        return $this->quickCreate('createOrder', Order::class, OrderResource::class)
            ->modalHeading(__('Create New Order'))
            ->modalSubmitActionLabel(__('Create Order'))
            ->successNotificationTitle(__('Order created'))
            // The order, its items and their stock movements are written by
            // separate model hooks; one failing must not leave half an order.
            ->databaseTransaction()
            ->before(function (Action $action): void {
                $this->haltWhenStockIsShort($action);
            })
            ->using(function (array $data, string $model): Model {
                // The popup's own draft goes first: the order made now is the real one, with the form's own data.
                app(OrderPopupDraftService::class)->discard($this->autosavedOrderId);
                $this->autosavedOrderId = null;
                $this->autosavedOrderFingerprint = '';

                /** @var Order $record */
                $record = new $model($data);

                // The "Payment Method" account is not an order column; hand it
                // to the order so its first Payments History row posts into it.
                $accountId = $this->mountedActionState()['payment_account_id'] ?? null;
                $record->initialPaymentAccountId = filled($accountId) ? (int) $accountId : null;
                $record->save();

                return $record;
            });
    }

    public function createProductAction(): CreateAction
    {
        $requestedStock = 0;

        return $this->quickCreate('createProduct', Product::class, ProductResource::class)
            ->modalHeading(__('Add New Product'))
            ->modalSubmitActionLabel(__('Add Product'))
            ->successNotificationTitle(__('Product added'))
            ->using(function (array $data, string $model) use (&$requestedStock): Model {
                // Same as CreateProduct: the sale price is the price, and the
                // stock typed in the form becomes an opening-stock movement
                // once the product (and its variants) exist.
                $data['price'] = $data['sale_price'];
                $requestedStock = (int) ($data['stock'] ?? 0);
                unset($data['stock']);

                $record = new $model($data);
                $record->save();

                return $record;
            })
            ->after(function (Model $record) use (&$requestedStock): void {
                /** @var Product $record */
                $record->setStockFromProductForm($requestedStock);
            });
    }

    public function createPurchaseAction(): CreateAction
    {
        return $this->quickCreate('createPurchase', Purchase::class, PurchaseResource::class)
            ->modalHeading(__('Add New Purchase'))
            ->modalSubmitActionLabel(__('Add Purchase'))
            ->successNotificationTitle(__('Purchase added'));
    }

    public function createExpenseAction(): CreateAction
    {
        return $this->quickCreate('createExpense', Expense::class, ExpenseResource::class)
            ->modalHeading(__('Add New Expense'))
            ->modalSubmitActionLabel(__('Add Expense'))
            ->successNotificationTitle(__('Expense added'))
            ->modalWidth(Width::FourExtraLarge);
    }

    /**
     * One popup per "+" menu entry: the resource's own create form, shown in a
     * modal. After saving, the user lands on that resource's list, as the
     * Create page does.
     *
     * @param  class-string<Model>  $model
     * @param  class-string<\Filament\Resources\Resource>  $resource
     */
    protected function quickCreate(string $name, string $model, string $resource): CreateAction
    {
        return CreateAction::make($name)
            ->model($model)
            ->authorize(fn (): bool => $resource::canCreate())
            ->createAnother(false)
            ->modalWidth(Width::SevenExtraLarge)
            // The resource forms branch on the operation ("create" shows the
            // payment account, "edit" locks fields); outside a Create page the
            // schema would otherwise report the Livewire class name.
            ->schema(fn (Schema $schema): Schema => $resource::form($schema->operation('create')))
            ->successRedirectUrl(fn (): string => $resource::getUrl('index', panel: self::PANEL));
    }

    /**
     * The state of the form in the open popup, as typed (not yet dehydrated).
     *
     * @return array<string, mixed>
     */
    protected function mountedActionState(): array
    {
        return $this->getMountedActionSchema()?->getRawState() ?? [];
    }

    /**
     * A confirmed / processing / completed order takes its items out of stock.
     * When any product is short, stop before saving and list them — the full
     * order form can also add the missing stock, this popup only reports it.
     */
    protected function haltWhenStockIsShort(Action $action): void
    {
        $state = $this->mountedActionState();

        if (! in_array($state['status'] ?? null, Order::ACCOUNTED_STATUSES, true)) {
            return;
        }

        $shortages = app(OrderStockCheckService::class)->shortages($state['items'] ?? []);

        if ($shortages === []) {
            return;
        }

        $lines = collect($shortages)
            ->map(fn (array $shortage): string => $shortage['name'].' — '.__('Ordered: :ordered · In stock: :available · Short by: :short', [
                'ordered' => $shortage['ordered'],
                'available' => $shortage['available'],
                'short' => $shortage['short'],
            ]))
            ->push(__('Lower the quantities, save the order as Draft, or use the full order form to add the missing stock.'))
            ->map(fn (string $line): string => e($line));

        Notification::make()
            ->title(__('Not enough stock'))
            ->body(new HtmlString($lines->implode('<br>')))
            ->danger()
            ->persistent()
            ->actions([
                Action::make('openFullOrderForm')
                    ->label(__('Open full order form'))
                    ->button()
                    ->url(OrderResource::getUrl('create', panel: self::PANEL)),
            ])
            ->send();

        $action->halt(shouldRollBackDatabaseTransaction: true);
    }
}
