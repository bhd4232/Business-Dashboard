<?php

namespace App\Filament\Reseller\Pages;

use App\Filament\Reseller\Concerns\ForApprovedResellers;
use App\Filament\Reseller\Support\TransactionIdHint;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\DuplicateOrderService;
use App\Services\ExternalCourierFraudService;
use App\Services\ResellerCommissionService;
use App\Services\ResellerOrderPlacementService;
use App\Services\ResellerOwnCourierService;
use App\Services\StorefrontCheckoutPolicyService;
use App\Support\BanglaDigits;
use App\Support\CompanyMedia;
use App\Support\FraudCheckReport;
use App\Support\InfoTip;
use App\Support\MoneyFormatter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Reseller portal: an approved reseller places an order for their own
 * customer. The rules (own store's products only, own price never below the
 * base price, cash on delivery, the store's delivery charge) live in
 * ResellerOrderPlacementService, which mirrors the storefront checkout.
 *
 * Typing the customer's phone runs the courier fraud check and shows the
 * same card as the admin order form (filament.fraud-check.compact).
 *
 * Or the reseller sends it with their own courier: they give their parcel ID
 * and pay the full amount in advance, and the store packs the parcel with
 * that ID (ResellerOwnCourierService).
 */
class CreateOrder extends Page
{
    use ForApprovedResellers;

    /** Phase 3: staff may handle orders/customers for their owner. */
    public static function canAccess(array $parameters = []): bool
    {
        return static::canAccessAsStaff();
    }

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPlusCircle;

    /** In the menu right after the dashboard (owner-approved design, 2026-11-06), as well as the button on the Orders page. */
    protected static ?int $navigationSort = 2;

    public static function getNavigationLabel(): string
    {
        return __('Create order');
    }

    protected string $view = 'filament.reseller.pages.create-order';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array<string, mixed>|null courier fraud check for */
    public ?array $fraudResult = null;

    public ?string $fraudPhone = null;

    /** @var array{key: string, order: ?Order}|null what earlierOrder() found in this request */
    protected ?array $earlierOrderFor = null;

    public function getTitle(): string
    {
        return __('Create order');
    }

    public function getHeading(): string|Htmlable
    {
        $plain = ! $this->isOwnCourier() && ! $this->isZeroCondition();

        return InfoTip::heading(__('Create order'), $plain ? __("Send your customer's order through the store") : null);
    }

    /** Which kind of order this is, when it is paid in advance. */
    public function getSubheading(): ?string
    {
        return match (true) {
            $this->isOwnCourier() => __('Own courier · advance payment'),
            $this->isZeroCondition() => __('Zero condition · advance payment'),
            default => null,
        };
    }

    public function mount(): void
    {
        $this->form->fill([
            'delivery_method' => 'store',
            'items' => [['product_id' => null, 'variant_id' => null, 'quantity' => 1, 'price' => null]],
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $service = app(ResellerOrderPlacementService::class);
        $reseller = $this->reseller();
        $products = $service->catalog($reseller)->keyBy('id');
        $paymentMethods = app(ResellerOwnCourierService::class)->paymentMethods($reseller->company)->keyBy('id');
        // The send-money numbers plus the store's active online gateway.
        $paymentOptions = app(ResellerOwnCourierService::class)->paymentOptions($reseller->company);
        $ownCourier = fn (Get $get): bool => $get('delivery_method') === 'own';
        // Own courier or zero condition: paid in advance at the store's price.
        $prepaid = fn (Get $get): bool => in_array($get('delivery_method'), ['own', 'zero'], true);
        // Own courier and something left to send after the reseller's deposit.
        $mustPay = fn (Get $get): bool => $prepaid($get) && ($this->summary()['to_send'] ?? 1) > 0;
        $online = fn (Get $get): bool => $get('payment_method_id') === ResellerOwnCourierService::ONLINE;
        // Zero condition only: pay what the deposit does not cover from the reseller's earnings.
        $fromBalance = fn (Get $get): bool => $get('delivery_method') === 'zero' && $get('payment_method_id') === ResellerOwnCourierService::BALANCE;
        $mustEnterPayment = fn (Get $get): bool => $mustPay($get) && ! $online($get) && ! $fromBalance($get);
        // The variation a line has chosen; null for a product without variations.
        $lineVariant = fn (Get $get): ?ProductVariant => ($product = $products->get((int) $get('product_id'))) && $product->has_variants
            ? $product->activeVariants->firstWhere('id', (int) $get('variant_id'))
            : null;
        $hasVariants = fn (Get $get): bool => (bool) $products->get((int) $get('product_id'))?->has_variants;
        // Sold out: no stock to order. A pre-order product is never stock-checked (as in the service).
        $soldOut = fn (Product $product): bool => ! $product->is_preorder
            && ($product->has_variants
                ? $product->activeVariants->every(fn (ProductVariant $variant): bool => (int) $variant->stock <= 0)
                : (int) $product->stock <= 0);
        // Units available on a line, or null when it is not stock-checked or not yet chosen.
        $lineStock = function (Get $get) use ($products, $lineVariant): ?int {
            $product = $products->get((int) $get('product_id'));

            if (! $product || $product->is_preorder) {
                return null;
            }

            if ($product->has_variants) {
                $variant = $lineVariant($get);

                return $variant ? (int) $variant->stock : null;
            }

            return (int) $product->stock;
        };
        // Lowest price allowed on a line, or null when the price is fixed.
        $minPrice = function (Get $get) use ($products, $service, $reseller, $lineVariant, $hasVariants): ?float {
            $product = $products->get((int) $get('product_id'));

            if (! $product || ($hasVariants($get) && ! $lineVariant($get))) {
                return null;
            }

            $variant = $lineVariant($get);
            $base = $service->basePrice($reseller, $product, $variant);

            // A simple product with no wholesale rate is charged at the normal
            // (suggested) price, and the reseller may sell it above that. A
            // variation with no price of its own still cannot be priced.
            if ($base === null && ! $product->has_variants) {
                $base = $service->suggestedPrice($product);
            }

            return in_array($get('../../delivery_method'), ['own', 'zero'], true)
                ? round($base ?? $service->suggestedPrice($product, $variant) ?? 0.0, 2)
                : $base;
        };

        // Store price and profit of one line, shown under it on a phone (store delivery only).
        $lineHint = function (Get $get) use ($products, $service, $reseller, $lineVariant, $hasVariants): HtmlString {
            $product = $products->get((int) $get('product_id'));

            // The store's price and the profit are the reseller's own money: their staff do not see it.
            if ($this->isStaff() || ! $product || in_array($get('../../delivery_method'), ['own', 'zero'], true) || ($hasVariants($get) && ! $lineVariant($get))) {
                return new HtmlString('');
            }

            $base = $service->basePrice($reseller, $product, $lineVariant($get));

            if ($base === null && ! $product->has_variants) {
                $base = $service->suggestedPrice($product);
            }

            $price = (float) $get('price');

            if ($base === null || $price <= 0) {
                return new HtmlString('');
            }

            $profit = round(($price - $base) * max(1, (int) $get('quantity')), 2);

            return new HtmlString('<div class="rp-lc rp-lc-hint text-xs text-gray-500 dark:text-gray-400" data-line-hint>'.__('Store price :amount · Profit on this item :profit', [
                'amount' => e(MoneyFormatter::screenCurrency($base, $this->currency())),
                'profit' => '<b class="text-success-700 dark:text-success-400">'.e(MoneyFormatter::screenCurrency($profit, $this->currency())).'</b>',
            ]).'</div>');
        };
        // The - and + buttons of a line's quantity.
        $stepper = fn (string $name, Heroicon $icon, int $by): Action => Action::make($name)
            ->icon($icon)
            ->color('gray')
            ->label($by < 0 ? __('Less') : __('More'))
            ->action(function (Get $get, Set $set) use ($by): void {
                $set('quantity', max(1, (int) $get('quantity') + $by));
            });

        return $schema
            ->statePath('data')
            ->components([
                Section::make(BanglaDigits::number(1).' · '.__('Delivery method'))
                    ->schema([
                        Radio::make('delivery_method')
                            ->hiddenLabel()
                            ->options([
                                'store' => __('The store delivers'),
                                'own' => __('My own courier'),
                                'zero' => __('Zero condition'),
                            ])
                            ->descriptions([
                                'store' => __('Cash on delivery. The store collects the money from your customer and makes your profit payable.'),
                                'own' => __('I pay the full amount in advance and send the parcel with my own courier.'),
                                'zero' => __('My customer already paid. I pay the store price and the delivery charge in advance and the store delivers with nothing to collect.'),
                            ])
                            ->extraAttributes(['class' => 'rp-radio-cards rp-radio-cards-row'])
                            ->disableOptionWhen(fn (string $value): bool => in_array($value, ['own', 'zero'], true) && $paymentOptions === [])
                            // info-tip:keep (notice: tells the reseller why the option is unavailable)
                            ->helperText($paymentOptions === [] ? __('Own courier and zero condition orders are not available yet: the store has no payment method set up.') : null)
                            ->default('store')
                            ->required()
                            ->live()
                            ->columnSpanFull(),
                        TextInput::make('courier_name')
                            ->label(__('Courier name'))
                            ->placeholder(__('For example Pathao, Steadfast'))
                            ->maxLength(100)
                            ->visible($ownCourier),
                        TextInput::make('parcel_id')
                            ->label(__('Parcel ID'))
                            ->infoTip(__('The parcel or consignment ID from your courier. The store puts it on the package.'))
                            ->required($ownCourier)
                            ->maxLength(100)
                            ->visible($ownCourier),
                    ])
                    ->columns(2),

                Section::make(BanglaDigits::number(2).' · '.__('Customer'))
                    ->schema([
                        TextInput::make('name')
                            ->label(__('Customer name'))
                            ->placeholder(__('Full name'))
                            ->required()
                            ->maxLength(255),
                        TextInput::make('phone')
                            ->label(__('Phone'))
                            ->tel()
                            ->prefix('+88')
                            ->placeholder('01XXXXXXXXX')
                            ->extraFieldWrapperAttributes(['class' => 'rp-phone-field'])
                            ->infoTip(__('An 11 digit mobile number'))
                            ->required()
                            ->maxLength(40)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (?string $state, Set $set): void {
                                $set('separate_order', false);
                                $this->checkCourierFraud($state);
                                $this->fillFromPastOrder($state);
                            }),
                        Html::make(fn (): HtmlString => $this->fraudCheckCard())
                            ->columnSpanFull(),
                        Textarea::make('address')
                            ->label(__('Delivery address'))
                            ->placeholder(__('House, road, area, district'))
                            ->required()
                            ->maxLength(1000)
                            ->rows(3)
                            ->live(onBlur: true)
                            ->columnSpan(['default' => 'full', 'md' => 1]),
                        Textarea::make('note')
                            ->label(__('Note (optional)'))
                            ->placeholder(__('Any instruction for the courier'))
                            ->maxLength(1000)
                            ->rows(3)
                            ->columnSpan(['default' => 'full', 'md' => 1]),
                    ])
                    ->columns(2),

                Section::make(fn (Get $get): HtmlString => new HtmlString(
                    BanglaDigits::number(3).' · '.e(__('Products')).' <span class="rp-count-chip">'.e(trans_choice(':count item|:count items', $count = count($get('items') ?? []), ['count' => BanglaDigits::number($count)])).'</span>'
                ))
                    ->extraAttributes(['class' => 'rp-lines-section'])
                    ->headerActions([
                        // Large screens: the add button sits in the card's header (the phone has it under the lines).
                        Action::make('addLine')
                            ->label(__('Add another product'))
                            ->icon(Heroicon::OutlinedPlus)
                            ->color('gray')
                            ->extraAttributes(['class' => 'hidden lg:inline-flex'])
                            ->action(function (Get $get, Set $set): void {
                                $items = $get('items') ?? [];
                                $items[(string) Str::uuid()] = ['product_id' => null, 'variant_id' => null, 'quantity' => 1, 'price' => null];
                                $set('items', $items);
                            }),
                    ])
                    ->schema([
                        // Large screens: column titles over the lines.
                        Html::make(fn (): HtmlString => new HtmlString(
                            '<div class="rp-lines-head" aria-hidden="true"><span></span><span>'.e(__('Product')).'</span><span>'.e(__('Option')).'</span><span>'.e(__('Quantity')).'</span><span>'.e(__('Your price')).'</span><span class="text-end">'.e(__('Store price')).'</span><span class="text-end">'.e(__('Profit')).'</span><span></span></div>'
                        ))->columnSpanFull(),
                        Repeater::make('items')
                            ->hiddenLabel()
                            ->addActionLabel(__('Add another product'))
                            ->addAction(fn (Action $action): Action => $action->icon(Heroicon::OutlinedPlus)->color('gray')->extraAttributes(['class' => 'rp-add-line']))
                            ->reorderable(false)
                            ->deleteAction(fn (Action $action): Action => $action
                                ->label(__('Remove'))
                                ->link()
                                ->icon(Heroicon::OutlinedXMark)
                                ->color('danger')
                                ->extraAttributes(['class' => 'rp-remove-line']))
                            ->minItems(1)
                            ->live()
                            ->extraAttributes(['class' => 'rp-lines'])
                            ->schema([
                                // The chosen product's photo (or an empty square) before its name.
                                Html::make(fn (Get $get): HtmlString => new HtmlString($this->lineThumb($products->get((int) $get('product_id')), $lineVariant($get)))),
                                Select::make('product_id')
                                    ->hiddenLabel()
                                    ->placeholder(__('Choose a product'))
                                    ->options(fn (): array => $products->mapWithKeys(fn (Product $product): array => [
                                        $product->getKey() => $product->name.' ('.($soldOut($product) ? __('Out of stock') : __('Stock').': '.(int) $product->stock).')',
                                    ])->all())
                                    ->disableOptionWhen(fn (string $value): bool => ($product = $products->get((int) $value)) !== null && $soldOut($product))
                                    ->searchable()
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(function (Set $set, ?string $state) use ($products, $service, $reseller): void {
                                        $product = $products->get((int) $state);
                                        // A product with variations is priced once an option is chosen.
                                        $set('variant_id', null);
                                        $set('price', $product && ! $product->has_variants ? $service->defaultPrice($reseller, $product) : null);
                                    })
                                    ->extraFieldWrapperAttributes(['class' => 'rp-lc rp-lc-product']),
                                Select::make('variant_id')
                                    ->label(__('Option'))
                                    ->options(fn (Get $get): array => ($product = $products->get((int) $get('product_id'))) && $product->has_variants
                                        ? $product->activeVariants->mapWithKeys(fn (ProductVariant $variant): array => [
                                            $variant->getKey() => ($variant->label() ?: ($variant->sku ?: '#'.$variant->getKey())).' ('.((int) $variant->stock <= 0 && ! $product->is_preorder ? __('Out of stock') : __('Stock').': '.(int) $variant->stock).')',
                                        ])->all()
                                        : [])
                                    ->disableOptionWhen(function (string $value, Get $get) use ($products): bool {
                                        $product = $products->get((int) $get('product_id'));
                                        $variant = $product?->activeVariants->firstWhere('id', (int) $value);

                                        return $product && $variant && ! $product->is_preorder && (int) $variant->stock <= 0;
                                    })
                                    ->visible($hasVariants)
                                    ->required($hasVariants)
                                    ->live()
                                    ->afterStateUpdated(function (Set $set, Get $get, ?string $state) use ($products, $service, $reseller): void {
                                        $product = $products->get((int) $get('product_id'));
                                        $variant = $product?->activeVariants->firstWhere('id', (int) $state);
                                        $set('price', $product && $variant ? $service->defaultPrice($reseller, $product, $variant) : null);
                                    })
                                    ->extraFieldWrapperAttributes(['class' => 'rp-lc rp-lc-option']),
                                TextInput::make('quantity')
                                    ->label(__('Quantity'))
                                    ->numeric()
                                    ->minValue(1)
                                    ->default(1)
                                    ->required()
                                    ->prefixAction($stepper('quantityLess', Heroicon::Minus, -1))
                                    ->suffixAction($stepper('quantityMore', Heroicon::Plus, 1))
                                    ->extraInputAttributes(['class' => 'text-center'])
                                    // Warn before submitting when the quantity is more than the store has.
                                    ->hint(fn (Get $get): ?string => ($stock = $lineStock($get)) !== null && (int) $get('quantity') > $stock
                                        ? __('Only :count in stock.', ['count' => $stock])
                                        : null)
                                    ->hintColor('danger')
                                    ->live(onBlur: true)
                                    ->extraFieldWrapperAttributes(['class' => 'rp-lc rp-lc-qty']),
                                TextInput::make('price')
                                    ->label(fn (Get $get): string => in_array($get('../../delivery_method'), ['own', 'zero'], true) ? __("Your customer's price") : __('Your price'))
                                    ->numeric()
                                    ->prefix(MoneyFormatter::symbol($this->currency()))
                                    ->minValue(fn (Get $get): ?float => $minPrice($get))
                                    // With the store's delivery a product without a wholesale rate
                                    // has its normal price as the floor; with their own courier the
                                    // reseller always sets the price their customer sees.
                                    ->disabled(fn (Get $get): bool => $minPrice($get) === null)
                                    ->dehydrated()
                                    // info-tip:keep (live value: the lowest price allowed for the chosen product)
                                    ->helperText(fn (Get $get): ?string => ($min = $minPrice($get)) !== null
                                        ? __('At least :amount.', ['amount' => MoneyFormatter::screenNumber($min)])
                                        : null)
                                    ->live(onBlur: true)
                                    ->extraFieldWrapperAttributes(['class' => 'rp-lc rp-lc-price']),
                                // Large screens: the store's price and the profit as two cells; phones get the one-line hint below.
                                Html::make(fn (Get $get): HtmlString => new HtmlString($this->lineStorePrice($get, $products, $service, $reseller, $lineVariant, $hasVariants))),
                                Html::make(fn (Get $get): HtmlString => new HtmlString($this->lineProfit($get, $products, $service, $reseller, $lineVariant, $hasVariants))),
                                Html::make($lineHint),
                            ])
                            ->columns(1),
                    ]),

                // Asked only when the reseller already ordered one of these products for this phone number today
                // (owner request 2026-12-25).
                Group::make([
                    Callout::make(__('You may be placing this order twice'))
                        ->status('danger')
                        ->description(fn (): string => __('You already placed order :number for this customer today with the same product.', ['number' => $this->earlierOrder()?->order_number])),
                    Checkbox::make('separate_order')
                        ->label(__('This is a separate order')),
                ])
                    ->visible(fn (): bool => $this->earlierOrder() !== null),

                Section::make(BanglaDigits::number(4).' · '.__('Advance payment'))
                    ->infoTip(fn (Get $get): string => $get('delivery_method') === 'zero'
                        ? __('Send the full amount shown in the order summary, then enter the payment details. The store sends the parcel after checking the payment.')
                        : __('Send the full amount shown in the order summary, then enter the payment details. The store packs the parcel after checking the payment.'))
                    ->visible($mustPay)
                    ->schema([
                        Select::make('payment_method_id')
                            ->label(__('Paid to'))
                            ->options(fn (Get $get): array => $get('delivery_method') === 'zero' && ($this->summary()['to_send'] ?? 0) <= max(0.0, app(ResellerCommissionService::class)->balances($reseller)['available'])
                                ? [ResellerOwnCourierService::BALANCE => __('My balance (deposit, then earnings)')] + $paymentOptions
                                : $paymentOptions)
                            ->required($mustPay)
                            ->live()
                            // info-tip:keep (live payment instructions: the amount or the store's own account details)
                            ->helperText(fn (Get $get): ?string => $fromBalance($get)
                                ? __(':amount is taken from your balance now and a voucher is made. Nothing to send.', [
                                    'amount' => MoneyFormatter::screenCurrency((float) ($this->summary()['to_send'] ?? 0), $this->currency()),
                                ])
                                : ($online($get)
                                ? __('You will go to the secure payment page to pay :amount. The store packs the parcel once the payment is confirmed.', [
                                    'amount' => MoneyFormatter::screenCurrency((float) ($this->summary()['to_send'] ?? 0), $this->currency()),
                                ])
                                : $paymentMethods->get((int) $get('payment_method_id'))?->instructions))
                            ->columnSpanFull(),
                        TextInput::make('sender')
                            ->label(__('Paid from (number or account)'))
                            ->required($mustEnterPayment)
                            ->visible(fn (Get $get): bool => ! $online($get) && ! $fromBalance($get))
                            ->maxLength(40),
                        TransactionIdHint::on(TextInput::make('transaction_id'), $reseller)
                            ->label(__('Transaction ID'))
                            ->required($mustEnterPayment)
                            ->visible(fn (Get $get): bool => ! $online($get) && ! $fromBalance($get))
                            ->maxLength(100),
                        self::amountSentField(fn (): float => (float) ($this->summary()['to_send'] ?? 0), $this->currency())
                            ->visible(fn (Get $get): bool => ! $online($get) && ! $fromBalance($get)),
                    ])
                    ->columns(2),
            ]);
    }

    /** The chosen product's photo as a 44px square (an empty square before one is chosen). */
    protected function lineThumb(?Product $product, ?ProductVariant $variant = null): string
    {
        $url = null;

        if ($product) {
            // The chosen option's own photo, else the product's.
            $path = Arr::first($variant?->images ?? []) ?: $product->image ?: Arr::first($product->gallery_images ?? []);
            $url = CompanyMedia::filamentPublicUrl($path, $product);
        }

        return '<span class="rp-lc rp-lc-thumb rp-thumb">'.($url ? '<img src="'.e($url).'" alt="'.e((string) $product?->name).'">' : '').'</span>';
    }

    /** The store's price of a line, for the large-screen table (blank until the line can be priced). */
    protected function lineStorePrice(Get $get, $products, $service, $reseller, \Closure $lineVariant, \Closure $hasVariants): string
    {
        $base = $this->lineBasePrice($get, $products, $service, $reseller, $lineVariant, $hasVariants);

        return $base === null ? '<div class="rp-lc rp-lc-store"></div>' : '<div class="rp-lc rp-lc-store tabular-nums">'.e(MoneyFormatter::screenCurrency($base * max(1, (int) $get('quantity')), $this->currency())).'</div>';
    }

    /** What the reseller makes on a line (store delivery), for the large-screen table. */
    protected function lineProfit(Get $get, $products, $service, $reseller, \Closure $lineVariant, \Closure $hasVariants): string
    {
        $base = $this->lineBasePrice($get, $products, $service, $reseller, $lineVariant, $hasVariants);
        $price = (float) $get('price');

        if ($base === null || $price <= 0) {
            return '<div class="rp-lc rp-lc-profit"></div>';
        }

        return '<div class="rp-lc rp-lc-profit"><b class="tabular-nums text-success-700 dark:text-success-400">'.e(MoneyFormatter::screenCurrency(round(($price - $base) * max(1, (int) $get('quantity')), 2), $this->currency())).'</b></div>';
    }

    protected function lineBasePrice(Get $get, $products, $service, $reseller, \Closure $lineVariant, \Closure $hasVariants): ?float
    {
        $product = $products->get((int) $get('product_id'));

        if (! $product || in_array($get('../../delivery_method'), ['own', 'zero'], true) || ($hasVariants($get) && ! $lineVariant($get))) {
            return null;
        }

        $base = $service->basePrice($reseller, $product, $lineVariant($get));

        // A simple product with no wholesale rate sells at its normal price.
        return $base ?? ($product->has_variants ? null : $service->suggestedPrice($product));
    }

    /**
     * Live totals for the summary box, or null while the form is not complete
     * enough to price (a half-filled line must not break the page).
     *
     * @return array<string, mixed>|null
     */
    public function summary(): ?array
    {
        $lines = collect($this->data['items'] ?? [])
            ->filter(fn ($line): bool => is_array($line) && filled($line['product_id'] ?? null))
            ->all();

        if ($lines === []) {
            return null;
        }

        try {
            return app(ResellerOrderPlacementService::class)->quote($this->reseller(), $lines, (string) ($this->data['address'] ?? ''), $this->isOwnCourier(), $this->isZeroCondition());
        } catch (ValidationException) {
            return null;
        }
    }

    /**
     * "Amount sent": blank means exactly what is owed; more goes to the
     * reseller's deposit once the store verifies it (owner rule, 2026-10-06).
     *
     * @param  \Closure(): float  $owed
     */
    public static function amountSentField(\Closure $owed, string $currency): TextInput
    {
        return TextInput::make('amount')
            ->label(__('Amount sent'))
            ->numeric()
            ->minValue(fn (): float => $owed())
            ->placeholder(fn (): string => MoneyFormatter::screenNumber($owed()))
            ->infoTip(fn (): string => __('Leave empty if you sent exactly :amount. If you sent more, the extra goes to your deposit and pays your next orders.', [
                'amount' => MoneyFormatter::screenCurrency($owed(), $currency),
            ]))
            ->columnSpanFull();
    }

    /**
     * Runs when the phone field loses focus: the same courier fraud check
     * as the admin order form, on the store's courier accounts. Always from
     * the 24h cache when there is one — resellers get no cache-skipping
     * refresh (see FraudChecker).
     */
    public function checkCourierFraud(?string $phone): void
    {
        $phone = trim((string) $phone);

        if (! preg_match(FraudChecker::PHONE_PATTERN, $phone)) {
            $this->fraudResult = null;
            $this->fraudPhone = null;

            return;
        }

        $service = app(ExternalCourierFraudService::class);
        $this->fraudPhone = $service->normalizePhone($phone);
        $this->fraudResult = $service->checkByPhone($this->fraudPhone, (int) $this->reseller()->company_id);
    }

    /**
     * A buyer this reseller has sent to before: the empty name and address boxes are filled from that order. Only the
     * reseller's own orders are looked at, and never a buyer who is a reseller account themselves.
     */
    public function fillFromPastOrder(?string $phone): void
    {
        $policies = app(StorefrontCheckoutPolicyService::class);

        if ($policies->normalizeLocalPhone((string) $phone) === null) {
            return;
        }

        $order = Order::query()
            ->where('reseller_customer_id', $this->reseller()->getKey())
            ->whereHas('customer', fn (Builder $buyer) => $buyer->whereIn('phone', $policies->phoneVariants((string) $phone))->where('reseller_status', 'none'))
            ->with('customer')
            ->latest('id')
            ->first();

        if (! $order) {
            return;
        }

        $filled = false;

        foreach (['name' => $order->deliveryName(), 'address' => $order->deliveryAddress()] as $field => $value) {
            if (blank($this->data[$field] ?? null) && filled($value)) {
                $this->data[$field] = $value;
                $filled = true;
            }
        }

        if ($filled) {
            Notification::make()->info()->title(__('Filled from your earlier order'))->send();
        }
    }

    protected function fraudCheckCard(): HtmlString
    {
        if ($this->fraudResult === null || $this->fraudPhone === null) {
            return new HtmlString('');
        }

        return new HtmlString(view('filament.fraud-check.compact', [
            'report' => new FraudCheckReport($this->fraudResult, $this->fraudPhone, (int) $this->reseller()->company_id),
            'fullReportUrl' => FraudChecker::getUrl(['phone' => $this->fraudPhone], panel: 'reseller'),
            'storeData' => false,
        ])->render());
    }

    public function isOwnCourier(): bool
    {
        return ($this->data['delivery_method'] ?? 'store') === 'own';
    }

    /** The customer already paid: the reseller pays in advance and the store delivers with nothing to collect. */
    public function isZeroCondition(): bool
    {
        return ($this->data['delivery_method'] ?? 'store') === 'zero';
    }

    /** The order this reseller already placed today for the typed phone number with one of the chosen products. */
    protected function earlierOrder(): ?Order
    {
        $phone = trim((string) ($this->data['phone'] ?? ''));
        $lines = array_values(array_filter((array) ($this->data['items'] ?? []), fn ($line): bool => is_array($line) && filled($line['product_id'] ?? null)));

        if ($phone === '' || $lines === []) {
            return null;
        }

        // The form asks for it several times while it is drawn.
        $key = md5($phone.json_encode(array_map(fn (array $line): array => [$line['product_id'], $line['variant_id'] ?? null], $lines)));

        if (($this->earlierOrderFor['key'] ?? null) !== $key) {
            $this->earlierOrderFor = ['key' => $key, 'order' => app(DuplicateOrderService::class)->resellerOrderToday($this->reseller(), $phone, $lines)];
        }

        return $this->earlierOrderFor['order'];
    }

    public function create(): void
    {
        $data = $this->form->getState();

        $order = app(ResellerOrderPlacementService::class)->place($this->reseller(), [
            'name' => trim($data['name']),
            'phone' => trim($data['phone']),
            'address' => trim($data['address']),
            'note' => $data['note'] ?? null,
        ], $data['items'], $this->isOwnCourier() ? [
            'courier_name' => $data['courier_name'] ?? null,
            'parcel_id' => (string) ($data['parcel_id'] ?? ''),
            'payment_method_id' => $data['payment_method_id'] ?? null,
            'sender' => (string) ($data['sender'] ?? ''),
            'transaction_id' => (string) ($data['transaction_id'] ?? ''),
            'amount' => $data['amount'] ?? null,
        ] : null, $this->isZeroCondition() ? [
            'payment_method_id' => $data['payment_method_id'] ?? null,
            'sender' => (string) ($data['sender'] ?? ''),
            'transaction_id' => (string) ($data['transaction_id'] ?? ''),
            'amount' => $data['amount'] ?? null,
        ] : null, separate: (bool) ($data['separate_order'] ?? false));

        // Paying online: on to the gateway's page; the order waits for its confirmation.
        $onlinePayment = ($this->isOwnCourier() || $this->isZeroCondition()) ? app(ResellerOwnCourierService::class)->pendingOnlinePayment($order) : null;

        Notification::make()
            ->title($onlinePayment
                ? __('Order :number was created. Finish the payment to send it to the store.', ['number' => $order->order_number])
                : ($this->isOwnCourier()
                    ? __('Order :number was created. The store will check your payment and pack the parcel.', ['number' => $order->order_number])
                    : ($this->isZeroCondition()
                        ? __('Order :number was created. The store will check your payment and send the parcel.', ['number' => $order->order_number])
                        : __('Order :number was created. The store will review it.', ['number' => $order->order_number])))
            )
            ->success()
            ->send();

        $this->redirect($onlinePayment?->payload['payment_url'] ?? Orders::getUrl());
    }
}
