<?php

namespace App\Filament\Reseller\Pages;

use App\Filament\Reseller\Concerns\ForApprovedResellers;
use App\Filament\Reseller\Support\TransactionIdHint;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\ResellerOrderPlacementService;
use App\Services\ResellerOwnCourierService;
use App\Support\MoneyFormatter;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * Reseller portal: the reseller changes their order (owner rules,
 * 2026-11-08) -- their customer's details, any product (add, remove, a new
 * quantity), their customer's price and, for an own-courier order, the
 * courier and parcel ID -- on any delivery method, until the courier is
 * booked (an own-courier order: until the store packs the parcel). On an
 * order paid in advance a higher total asks only for the extra and a lower
 * one credits the verified surplus to the reseller's deposit. Staff cannot
 * change an own-courier order's items (OrderForm). The rules live in
 * ResellerOrderPlacementService::updateOrder().
 */
class EditOrder extends Page
{
    use ForApprovedResellers;

    /** Phase 3: staff may handle orders/customers for their owner. */
    public static function canAccess(array $parameters = []): bool
    {
        return static::canAccessAsStaff();
    }

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'orders/{record}/edit';

    protected string $view = 'filament.reseller.pages.edit-order';

    #[Locked]
    public int $orderId;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array{key: string, summary: array<string, float>|null}|null summary() of this request, by form lines */
    protected ?array $summaryCache = null;

    public static function getRelativeRouteName(Panel $panel): string
    {
        return 'orders.edit';
    }

    /** The name at the top of the portal; without it the class name shows, in English. */
    public static function getNavigationLabel(): string
    {
        return __('Edit order');
    }

    public function getTitle(): string
    {
        return __('Change order :number', ['number' => $this->order()->order_number]);
    }

    public function mount(int|string $record): void
    {
        $order = $this->reseller()->resellerOrders()->whereKey((int) $record)->first();

        abort_unless($order instanceof Order && $order->source === Order::SOURCE_RESELLER_PORTAL, 404);

        $this->orderId = (int) $order->getKey();

        if (! app(ResellerOwnCourierService::class)->canEdit($order)) {
            Notification::make()
                ->title(__('This order can no longer be changed: the store has already booked the courier or packed the parcel.'))
                ->warning()
                ->send();
            $this->redirect(Orders::getUrl());

            return;
        }

        $order->load(['customer', 'items']);

        $this->form->fill([
            'name' => $order->deliveryName(),
            'phone' => $order->customer?->phone,
            'address' => $order->deliveryAddress(),
            'delivery_method' => app(ResellerOrderPlacementService::class)->currentMethod($order),
            'courier_name' => $order->reseller_courier_name,
            'parcel_id' => $order->reseller_parcel_id,
            'items' => $order->items->map(fn (OrderItem $item): array => [
                'item_id' => $item->getKey(),
                'product_id' => $item->product_id,
                'variant_id' => $item->product_variant_id,
                'quantity' => (int) $item->quantity,
                'price' => $item->buyerUnitPrice(),
            ])->all(),
        ]);
    }

    public function order(): Order
    {
        return $this->reseller()->resellerOrders()->with('items.product')->findOrFail($this->orderId);
    }

    public function form(Schema $schema): Schema
    {
        $service = app(ResellerOrderPlacementService::class);
        $reseller = $this->reseller();
        $order = $this->order();
        $items = $order->items->keyBy('id');
        $catalog = $service->catalog($reseller)->keyBy('id');
        // Products already on the order stay listed even if they have left the store since.
        $productNames = $catalog->mapWithKeys(fn (Product $product): array => [
            $product->getKey() => $product->name.' ('.__('Stock').': '.(int) $product->stock.')',
        ])->union($items->mapWithKeys(fn (OrderItem $item): array => [
            $item->product_id => $item->product?->name ?? __('Product'),
        ]))->all();
        // The delivery method the form is set to (the order's own until the reseller picks another).
        $method = $this->method();
        $prepaid = $method !== 'store';
        $ownCourier = $method === 'own';
        $paymentMethods = app(ResellerOwnCourierService::class)->paymentMethods($reseller->company)->keyBy('id');
        // The send-money numbers plus the store's active online gateway.
        $paymentOptions = app(ResellerOwnCourierService::class)->paymentOptions($reseller->company);
        $existing = fn (Get $get): ?OrderItem => filled($get('item_id')) ? $items->get((int) $get('item_id')) : null;
        // The variation a new line has chosen; null for a product without variations.
        $lineVariant = fn (Get $get): ?ProductVariant => ($product = $catalog->get((int) $get('product_id'))) && $product->has_variants
            ? $product->activeVariants->firstWhere('id', (int) $get('variant_id'))
            : null;
        $hasVariants = fn (Get $get): bool => $existing($get) ? $existing($get)->product_variant_id !== null : (bool) $catalog->get((int) $get('product_id'))?->has_variants;
        // Lowest customer price on a line: the store price it was or will be charged at (a store-delivered order: the base price it was sold at).
        $minPrice = function (Get $get) use ($existing, $catalog, $service, $reseller, $lineVariant, $hasVariants, $prepaid, $order): ?float {
            if ($item = $existing($get)) {
                if ($prepaid) {
                    // The store price it is (or will be) charged at.
                    return (float) ($item->reseller_base_price ?? $item->unit_price);
                }

                // Back to store delivery from an order paid in advance: today's base price.
                return $order->isResellerPrepaid()
                    ? $service->basePrice($reseller, $item->product, $item->productVariant)
                    : ($item->reseller_base_price !== null ? (float) $item->reseller_base_price : null);
            }

            $product = $catalog->get((int) $get('product_id'));

            if (! $product || ($hasVariants($get) && ! $lineVariant($get))) {
                return null;
            }

            $variant = $lineVariant($get);

            return round($service->basePrice($reseller, $product, $variant) ?? $service->suggestedPrice($product, $variant) ?? 0.0, 2);
        };
        $owesExtra = fn (): bool => ($this->summary()['to_send'] ?? 0) > 0;
        // A store-delivered line that was sold before its product got a base
        // price keeps the price it was sold at; new lines can be priced.
        $priceLocked = function (Get $get) use ($existing, $catalog, $prepaid, $hasVariants, $service, $reseller, $order): bool {
            if ($prepaid) {
                return false;
            }

            if ($item = $existing($get)) {
                return $order->isResellerPrepaid()
                    ? $service->basePrice($reseller, $item->product, $item->productVariant) === null
                    : $item->reseller_base_price === null;
            }

            return false;
        };
        // The - and + buttons of a line's quantity; a line never goes below one piece.
        $stepper = fn (string $name, Heroicon $icon, int $by, \Closure $existing): Action => Action::make($name)
            ->icon($icon)
            ->color('gray')
            ->label($by < 0 ? __('Less') : __('More'))
            ->action(function (Get $get, Set $set) use ($by, $existing): void {
                $set('quantity', max(1, (int) $get('quantity') + $by));
            });

        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('Delivery method'))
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
                            ->disableOptionWhen(fn (string $value): bool => in_array($value, ['own', 'zero'], true) && $paymentOptions === [] && ! $order->isResellerPrepaid())
                            ->required()
                            ->live()
                            ->columnSpanFull(),
                    ]),

                Section::make(__('Customer'))
                    ->schema([
                        TextInput::make('name')
                            ->label(__('Customer name'))
                            ->required()
                            ->maxLength(255),
                        TextInput::make('phone')
                            ->label(__('Phone'))
                            ->tel()
                            ->required()
                            ->maxLength(40),
                        Textarea::make('address')
                            ->label(__('Delivery address'))
                            ->required()
                            ->maxLength(1000)
                            ->rows(2)
                            ->columnSpanFull(),
                    ])
                    ->columns(2),

                Section::make(__('Courier'))
                    ->visible(fn (): bool => $this->method() === 'own')
                    ->schema([
                        TextInput::make('courier_name')
                            ->label(__('Courier name'))
                            ->maxLength(100),
                        TextInput::make('parcel_id')
                            ->label(__('Parcel ID'))
                            ->infoTip(__('The parcel or consignment ID from your courier. The store puts it on the package.'))
                            ->required()
                            ->maxLength(100),
                    ])
                    ->columns(2),

                Section::make(__('Products'))
                    ->infoTip($prepaid
                        ? __('You can add or remove products, change quantities and change your customer\'s prices. The order must keep at least one product.')
                        : __('You can add or remove products, change quantities and change your prices. The order must keep at least one product.'))
                    ->schema([
                        Repeater::make('items')
                            ->hiddenLabel()
                            ->addActionLabel(__('Add product'))
                            ->minItems(1)
                            ->live()
                            ->schema([
                                Hidden::make('item_id'),
                                Select::make('product_id')
                                    ->label(__('Product'))
                                    ->options($productNames)
                                    ->searchable()
                                    ->required()
                                    ->live()
                                    ->disabled(fn (Get $get): bool => $existing($get) !== null)
                                    ->dehydrated()
                                    ->afterStateUpdated(function (Set $set, ?string $state) use ($catalog, $service, $reseller): void {
                                        $product = $catalog->get((int) $state);
                                        // A product with variations is priced once an option is chosen.
                                        $set('variant_id', null);
                                        $set('price', $product && ! $product->has_variants ? $service->defaultPrice($reseller, $product) : null);
                                    })
                                    ->columnSpanFull(),
                                Select::make('variant_id')
                                    ->label(__('Option'))
                                    ->options(function (Get $get) use ($existing, $catalog): array {
                                        if ($item = $existing($get)) {
                                            return $item->product_variant_id ? [$item->product_variant_id => $item->variant_label ?: '#'.$item->product_variant_id] : [];
                                        }

                                        $product = $catalog->get((int) $get('product_id'));

                                        return $product?->has_variants
                                            ? $product->activeVariants->mapWithKeys(fn (ProductVariant $variant): array => [
                                                $variant->getKey() => ($variant->label() ?: ($variant->sku ?: '#'.$variant->getKey())).' ('.__('Stock').': '.(int) $variant->stock.')',
                                            ])->all()
                                            : [];
                                    })
                                    ->visible($hasVariants)
                                    ->required($hasVariants)
                                    ->live()
                                    ->disabled(fn (Get $get): bool => $existing($get) !== null)
                                    ->dehydrated()
                                    ->afterStateUpdated(function (Set $set, Get $get, ?string $state) use ($catalog, $service, $reseller): void {
                                        $product = $catalog->get((int) $get('product_id'));
                                        $variant = $product?->activeVariants->firstWhere('id', (int) $state);
                                        $set('price', $product && $variant ? $service->defaultPrice($reseller, $product, $variant) : null);
                                    })
                                    ->columnSpanFull(),
                                TextInput::make('quantity')
                                    ->label(__('Quantity'))
                                    ->numeric()
                                    ->minValue(1)
                                    ->default(1)
                                    ->required()
                                    ->prefixAction($stepper('quantityLess', Heroicon::Minus, -1, $existing))
                                    ->suffixAction($stepper('quantityMore', Heroicon::Plus, 1, $existing))
                                    ->extraInputAttributes(['class' => 'text-center'])
                                    ->live(onBlur: true)
                                    ->columnSpan(1),
                                TextInput::make('price')
                                    ->label($prepaid ? __("Your customer's price") : __('Your price'))
                                    ->numeric()
                                    ->disabled($priceLocked)
                                    ->dehydrated()
                                    ->minValue(fn (Get $get): ?float => $minPrice($get))
                                    // info-tip:keep (live value: the lowest price allowed for the chosen product)
                                    ->helperText(fn (Get $get): ?string => ! $priceLocked($get) && ($min = $minPrice($get)) !== null
                                        ? __('At least :amount.', ['amount' => MoneyFormatter::screenNumber($min)])
                                        : null)
                                    ->live(onBlur: true)
                                    ->columnSpan(1),
                            ])
                            ->columns(2),
                    ]),

                Section::make(__('Lower total'))
                    // info-tip:keep (live money value: the exact amount that goes to the earnings and to the deposit)
                    ->description(fn (): string => $this->lowerTotalText())
                    ->visible(fn (): bool => ($this->summary()['credit_now'] ?? 0) > 0)
                    ->schema([]),

                Section::make(__('Payment for the extra'))
                    // info-tip:keep (live money instruction: the exact extra amount to send)
                    ->description(fn (): string => __('The new total is higher. Send only the extra :amount, then enter the payment details. The store checks it before packing the parcel.', [
                        'amount' => MoneyFormatter::screenCurrency((float) ($this->summary()['to_send'] ?? 0), $this->currency()),
                    ]))
                    ->visible($owesExtra)
                    ->schema([
                        Select::make('payment_method_id')
                            ->label(__('Paid to'))
                            ->options(fn (): array => $paymentOptions)
                            ->required($owesExtra)
                            ->live()
                            // info-tip:keep (live payment instructions: the amount or the store's own account details)
                            ->helperText(fn (Get $get): ?string => $get('payment_method_id') === ResellerOwnCourierService::ONLINE
                                ? __('You will go to the secure payment page to pay :amount. The store packs the parcel once the payment is confirmed.', [
                                    'amount' => MoneyFormatter::screenCurrency((float) ($this->summary()['to_send'] ?? 0), $this->currency()),
                                ])
                                : $paymentMethods->get((int) $get('payment_method_id'))?->instructions)
                            ->columnSpanFull(),
                        TextInput::make('sender')
                            ->label(__('Paid from (number or account)'))
                            ->required(fn (Get $get): bool => $owesExtra() && $get('payment_method_id') !== ResellerOwnCourierService::ONLINE)
                            ->visible(fn (Get $get): bool => $get('payment_method_id') !== ResellerOwnCourierService::ONLINE)
                            ->maxLength(40),
                        TransactionIdHint::on(TextInput::make('transaction_id'), $this->reseller(), $this->order())
                            ->label(__('Transaction ID'))
                            ->required(fn (Get $get): bool => $owesExtra() && $get('payment_method_id') !== ResellerOwnCourierService::ONLINE)
                            ->visible(fn (Get $get): bool => $get('payment_method_id') !== ResellerOwnCourierService::ONLINE)
                            ->maxLength(100),
                        CreateOrder::amountSentField(fn (): float => (float) ($this->summary()['to_send'] ?? 0), $this->currency())
                            ->visible(fn (Get $get): bool => $get('payment_method_id') !== ResellerOwnCourierService::ONLINE),
                    ])
                    ->columns(2),
            ]);
    }

    /** The delivery method the form is set to: store, own or zero. */
    public function method(): string
    {
        $chosen = $this->data['delivery_method'] ?? null;

        return in_array($chosen, ['store', 'own', 'zero'], true)
            ? $chosen
            : app(ResellerOrderPlacementService::class)->currentMethod($this->order());
    }

    /**
     * Live totals after the change, or null while a line is not complete
     * enough to price.
     *
     * @return array<string, float>|null
     */
    public function summary(): ?array
    {
        $lines = collect($this->data['items'] ?? [])
            ->filter(fn ($line): bool => is_array($line) && (filled($line['item_id'] ?? null) || filled($line['product_id'] ?? null)))
            ->all();

        if ($lines === []) {
            return null;
        }

        $key = md5(json_encode([$lines, $this->data['address'] ?? null, $this->method()]));

        if (($this->summaryCache['key'] ?? null) === $key) {
            return $this->summaryCache['summary'];
        }

        try {
            $summary = app(ResellerOrderPlacementService::class)->quoteEdit($this->reseller(), $this->order(), $lines, filled($this->data['address'] ?? null) ? trim((string) $this->data['address']) : null, $this->method());
        } catch (ValidationException) {
            $summary = null;
        }

        $this->summaryCache = ['key' => $key, 'summary' => $summary];

        return $summary;
    }

    /** Where the money of a lowered order goes: back to the earnings it was paid from, the rest to the deposit. */
    protected function lowerTotalText(): string
    {
        $summary = $this->summary() ?? [];
        $earnings = (float) ($summary['credit_earnings'] ?? 0);
        $deposit = round((float) ($summary['credit_now'] ?? 0) - $earnings, 2);
        $money = fn (float $amount): string => MoneyFormatter::screenCurrency($amount, $this->currency());

        return match (true) {
            $earnings <= 0 => __('The new total is lower. :amount goes to your deposit. It can pay your other orders but cannot be withdrawn.', ['amount' => $money($deposit)]),
            $deposit <= 0 => __('The new total is lower. :amount goes back to your earnings.', ['amount' => $money($earnings)]),
            default => __('The new total is lower. :earnings goes back to your earnings and :deposit goes to your deposit. The deposit can pay your other orders but cannot be withdrawn.', ['earnings' => $money($earnings), 'deposit' => $money($deposit)]),
        };
    }

    public function save(): void
    {
        $data = $this->form->getState();

        app(ResellerOrderPlacementService::class)->updateOrder($this->reseller(), $this->order(), [
            'name' => trim($data['name']),
            'phone' => trim($data['phone']),
            'address' => trim($data['address']),
        ], $data['items'], [
            'courier_name' => $data['courier_name'] ?? null,
            'parcel_id' => (string) ($data['parcel_id'] ?? ''),
        ], [
            'payment_method_id' => $data['payment_method_id'] ?? null,
            'sender' => (string) ($data['sender'] ?? ''),
            'transaction_id' => (string) ($data['transaction_id'] ?? ''),
            'amount' => $data['amount'] ?? null,
        ], $data['delivery_method'] ?? null);

        $onlinePayment = app(ResellerOwnCourierService::class)->pendingOnlinePayment($this->order());

        Notification::make()
            ->title($onlinePayment
                ? __('Order :number was updated. Finish the payment for the extra.', ['number' => $this->order()->order_number])
                : __('Order :number was updated.', ['number' => $this->order()->order_number]))
            ->success()
            ->send();

        $this->redirect($onlinePayment?->payload['payment_url'] ?? Orders::getUrl());
    }
}
