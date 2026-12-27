<?php

namespace App\Filament\Resources\Orders\Schemas;

use App\Filament\Forms\Components\CustomerSourceSelect;
use App\Filament\Forms\Components\CustomerTypeSelect;
use App\Filament\Forms\Components\EmailInput;
use App\Filament\Forms\Components\PhoneInput;
use App\Filament\Pages\FraudChecker;
use App\Filament\Resources\Orders\Support\OrderFormData;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Warehouse;
use App\Services\CompanyContext;
use App\Services\ExternalCourierFraudService;
use App\Services\OrderAutofill\OrderAutofillService;
use App\Services\OrderPopupDraftService;
use App\Services\ResellerOrderAssignmentService;
use App\Services\ShippingFeeService;
use App\Support\FraudCheckReport;
use App\Support\LocalTime;
use App\Support\MoneyFormatter;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;
use RuntimeException;

class OrderForm
{
    /**
     * Every input that feeds Total amount / Due amount recalculates this many
     * milliseconds after typing stops. They used to recalculate only on blur
     * (`live(onBlur: true)`), but on a phone the keyboard is usually dismissed
     * without the field losing focus, so a typed Shipping Fee never reached
     * the Total amount (owner report, 2026-10-10).
     */
    public const TOTALS_DEBOUNCE_MS = 500;

    private const NOTE_SECTION = 'zz-order-note';

    /**
     * The new-order and edit-order pages (owner request 2026-11-05, redesign; simplified 2026-12-27): a main column
     * (customer, one line per item, delivery, "More options", note) and a side column that stays in view on a wide
     * screen (totals, payment, live summary). The edit page also has a header card with
     * the live status and totals; on a new order it only repeated the form. Field names and saving rules are the same
     * as before; only the layout changed. The Save button stays in the page header on a wide screen; on a phone the Save / Cancel row sticks
     * to the bottom (`SummarisesOrderForm`, CSS `.zz-pe-*` in theme.css, shared with the Edit purchase page).
     */
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                // "Fill with AI" (owner request 2026-11-02): paste the customer's message, the form fills itself.
                // Shown on a new order once a super admin has switched the tool on (Integrations → AI Integration).
                Actions::make([
                    Action::make('fillWithAi')
                        ->label(__('Fill with AI'))
                        ->icon('heroicon-o-sparkles')
                        ->color('info')
                        ->modalHeading(__('Fill the order from a customer message'))
                        ->modalDescription(__('Paste the message the customer sent. The AI reads the customer, products, advance and note and puts them on this form. Nothing is saved until you press Create, so check everything first.'))
                        ->modalSubmitActionLabel(__('Read and fill'))
                        ->modalWidth('2xl')
                        ->schema([
                            Textarea::make('message')
                                ->label(__('Customer message'))
                                ->rows(8)
                                ->required()
                                ->maxLength(OrderAutofillService::MAX_MESSAGE_LENGTH)
                                ->placeholder(__('Paste the WhatsApp / Messenger message here: name, phone, address, products...')),
                            Toggle::make('create_customer')
                                ->label(__('Create a new customer if this phone number is not in the system'))
                                ->default(true),
                        ])
                        ->action(fn (array $data, Get $get, Set $set, $livewire) => self::fillWithAi($data, $get, $set, $livewire)),
                ])
                    ->key('aiFill')
                    ->visible(fn (string $operation): bool => $operation === 'create'
                        && app(OrderAutofillService::class)->isConfigured(app(CompanyContext::class)->company()))
                    ->columnSpanFull(),

                View::make('filament.orders.form-head')
                    ->visible(fn (string $operation): bool => $operation !== 'create')
                    ->columnSpanFull(),

                Grid::make(['default' => 1, 'lg' => 3])
                    ->columnSpanFull()
                    ->schema([
                        Group::make(self::mainSections())
                            ->columnSpan(['default' => 1, 'lg' => 2])
                            ->extraAttributes(['class' => 'zz-pe-main']),

                        Group::make(self::sideSections())
                            ->columnSpan(['default' => 1, 'lg' => 1])
                            ->extraAttributes(['class' => 'zz-pe-side']),
                    ]),
            ]);
    }

    /**
     * @return array<int, Component>
     */
    protected static function mainSections(): array
    {
        return [
            Section::make(__('Customer'))
                ->icon('heroicon-o-user')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card zz-pf-customer'])
                ->schema([
                    Select::make('customer_id')
                        ->label(__('Customer'))
                        ->relationship('customer', 'name', fn ($query) => $query->where('is_active', true))
                        ->searchable(['name', 'phone'])
                        ->getOptionLabelFromRecordUsing(fn (Customer $record): string => $record->phone
                            ? "{$record->name} ({$record->phone})"
                            : $record->name)
                        ->createOptionForm([
                            TextInput::make('name')
                                ->label(__('Customer Name'))
                                ->required()
                                ->maxLength(255),

                            PhoneInput::make(required: true),

                            CustomerTypeSelect::make(),

                            CustomerSourceSelect::make(),

                            EmailInput::make(),

                            Textarea::make('address')
                                ->label(__('Address'))
                                ->rows(3)
                                ->columnSpanFull(),
                        ])
                        ->createOptionUsing(function (array $data): int {
                            return Customer::query()->create([
                                'name' => $data['name'],
                                'phone' => $data['phone'],
                                'email' => $data['email'] ?? null,
                                'address' => $data['address'] ?? null,
                                'customer_type' => $data['customer_type'] ?? 'regular',
                                'customer_source' => $data['customer_source'] ?? null,
                                'is_active' => true,
                            ])->getKey();
                        })
                        ->live()
                        ->required()
                        ->afterStateUpdated(function (Get $get, Set $set, $state): void {
                            $customer = Customer::find($state);

                            if ($customer) {
                                $set('customer_name', $customer->name);
                            }

                            self::setShippingFee($get, $set, $customer);
                            self::runExternalCourierFraudCheck($set, $customer, bypassCache: false);
                        }),

                    Hidden::make('customer_name'),

                    // The chosen customer, shown under the picker as a compact card with the address copied with one click
                    // (owner request 2026-11-10; card restyle 2026-11-13).
                    Html::make(fn (Get $get): HtmlString => new HtmlString(view('filament.orders.form-customer-address', [
                        'customer' => filled($get('customer_id')) ? Customer::query()->find($get('customer_id')) : null,
                    ])->render())),

                    // Only an order that holds its own address (the phone belongs to an account that signs in,
                    // see OrderBuyerService): the courier gets this one, so staff can correct it here.
                    Textarea::make('delivery_address')
                        ->label(__('Delivery address of this order'))
                        ->infoTip(__('Typed on the order form with this customer\'s phone number. The parcel goes to this address, not to the address on the customer\'s record.'))
                        ->rows(2)
                        ->maxLength(1000)
                        ->visible(fn (?Order $record, Get $get): bool => filled($record?->delivery_address) && (int) $get('customer_id') === (int) $record->customer_id),

                    Flex::make([
                        Actions::make([
                            Action::make('checkExternalCourierFraud')
                                ->label(__('Courier Fraud Check'))
                                ->icon('heroicon-o-shield-exclamation')
                                ->color('warning')
                                ->action(function (Get $get, Set $set): void {
                                    $customer = Customer::find($get('customer_id'));

                                    if (! $customer?->phone) {
                                        Notification::make()
                                            ->title(__('Select a customer with a phone number first'))
                                            ->warning()
                                            ->send();

                                        return;
                                    }

                                    self::runExternalCourierFraudCheck($set, $customer, bypassCache: true);
                                }),
                        ])->grow(false),

                        Html::make(function (Get $get): HtmlString {
                            $result = $get('external_fraud_result');
                            $customer = Customer::find($get('customer_id'));

                            if (! is_array($result) || ! $customer?->phone) {
                                return new HtmlString('');
                            }

                            $phone = app(ExternalCourierFraudService::class)->normalizePhone($customer->phone);

                            return new HtmlString(view('filament.fraud-check.compact', [
                                'report' => new FraudCheckReport($result, $phone, (int) (app(CompanyContext::class)->id() ?? $customer->company_id)),
                                'fullReportUrl' => FraudChecker::canAccess() ? FraudChecker::getUrl(['phone' => $phone], panel: 'admin') : null,
                                'storeData' => true,
                            ])->render());
                        }),
                    ])
                        // Stacks the button above the result (full width on
                        // its own line) below tablet width — a button plus
                        // a 5-column courier table never fit side by side
                        // on a phone; still sits inline next to the button
                        // from tablet width up ($fromBreakpoint's normal
                        // "from-md" contract: flex-col below md, flex-row
                        // from md up — see vendor/filament/schemas' flex.css).
                        ->from('md')
                        ->verticallyAlignCenter()
                        ->columnSpanFull(),

                    Hidden::make('external_fraud_result')
                        ->dehydrated(false),
                ])
                ->columns(1),

            Section::make(__('Items'))
                ->icon('heroicon-o-cube')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card zz-pf-items'])
                ->infoTip(fn (?Order $record): ?string => $record?->reseller_own_courier
                    ? __('The reseller sends this order with their own courier and has paid for these items in advance, so only the reseller can add or change items, from the reseller portal.')
                    : null)
                ->schema([
                    Repeater::make('items')
                        ->label(__('Items'))
                        ->relationship()
                        ->hiddenLabel()
                        // Owner rule (2026-10-06): staff never add or change
                        // items on an own-courier order; a disabled repeater
                        // is not saved either.
                        ->disabled(fn (?Order $record): bool => (bool) $record?->reseller_own_courier)
                        ->schema([
                            // One cell of the item row: the product, and under it the variation when it has one.
                            Group::make([
                                Select::make('product_id')
                                    ->label(__('Product'))
                                    ->hiddenLabel()
                                    // Active products only, except the one this line already
                                    // has: an old order's product may have been switched off
                                    // (a Nuport import creates its missing products inactive),
                                    // and its name must still show on the edit page.
                                    ->relationship('product', 'name', fn ($query, ?OrderItem $record) => $query->where(
                                        fn ($products) => $products
                                            ->where('is_active', true)
                                            ->when($record?->product_id, fn ($products, $productId) => $products->orWhere($products->getModel()->getQualifiedKeyName(), $productId)),
                                    ))
                                    ->getOptionLabelFromRecordUsing(fn (Product $record): string => OrderFormData::productLabel($record))
                                    ->searchable(['name', 'sku'])
                                    ->live()
                                    ->required()
                                    // Admin-only tag: nothing the customer sees shows it.
                                    // info-tip:keep (a badge label for an upsell line, not an instruction)
                                    ->belowContent(Text::make(__('Upsell'))
                                        ->badge()
                                        ->color('success')
                                        ->visible(fn (?OrderItem $record): bool => (bool) $record?->is_upsell))
                                    ->afterStateUpdated(function (Get $get, Set $set, $state): void {
                                        $product = Product::find($state);

                                        if (! $product) {
                                            return;
                                        }

                                        $unitPrice = $product->selling_price;

                                        $set('product_variant_id', null);
                                        $set('variant_label', null);
                                        $set('unit_price', $unitPrice);
                                        $set('subtotal', (int) ($get('quantity') ?? 0) * $unitPrice);
                                        self::setOrderTotalsFromRepeater($get, $set);
                                    }),

                                Select::make('product_variant_id')
                                    ->label(__('Variation'))
                                    ->hiddenLabel()
                                    ->placeholder(__('Variation'))
                                    ->options(function (Get $get): array {
                                        $product = Product::query()->with('activeVariants')->find($get('product_id'));

                                        if (! $product?->has_variants) {
                                            return [];
                                        }

                                        return $product->activeVariants
                                            ->mapWithKeys(fn (ProductVariant $variant): array => [
                                                $variant->getKey() => $variant->label().' (stock: '.(int) $variant->stock.')',
                                            ])
                                            ->all();
                                    })
                                    ->visible(fn (Get $get): bool => (bool) Product::query()->whereKey($get('product_id'))->value('has_variants'))
                                    ->required(fn (Get $get): bool => (bool) Product::query()->whereKey($get('product_id'))->value('has_variants'))
                                    ->live()
                                    ->afterStateUpdated(function (Get $get, Set $set, $state): void {
                                        $variant = ProductVariant::query()->find($state);

                                        if (! $variant) {
                                            $set('variant_label', null);

                                            return;
                                        }

                                        $set('variant_label', $variant->label());
                                        $set('unit_price', $variant->effectiveSalePrice());
                                        $set('subtotal', (int) ($get('quantity') ?? 0) * $variant->effectiveSalePrice());
                                        self::setOrderTotalsFromRepeater($get, $set);
                                    }),
                            ])->dense(),

                            Hidden::make('variant_label'),

                            TextInput::make('quantity')->label(__('Quantity'))
                                ->integer()
                                ->minValue(1)
                                ->default(1)
                                ->required()
                                ->live(debounce: self::TOTALS_DEBOUNCE_MS)
                                ->afterStateUpdated(function (Get $get, Set $set): void {
                                    self::setItemSubtotal($get, $set);
                                    self::setOrderTotalsFromRepeater($get, $set);
                                }),

                            TextInput::make('unit_price')->label(__('Unit price'))
                                ->numeric()
                                ->prefix('৳')
                                ->minValue(0)
                                ->required()
                                ->live(debounce: self::TOTALS_DEBOUNCE_MS)
                                ->afterStateUpdated(function (Get $get, Set $set): void {
                                    self::setItemSubtotal($get, $set);
                                    self::setOrderTotalsFromRepeater($get, $set);
                                }),

                            TextInput::make('subtotal')->label(__('Subtotal'))
                                ->numeric()
                                ->prefix('৳')
                                ->readOnly(),
                        ])
                        // One line per product (owner approved 2026-12-27); on a narrow screen the line stacks
                        // with quantity and price side by side (theme.css, .zz-pf-items).
                        ->table([
                            TableColumn::make(__('Product'))->markAsRequired(),
                            TableColumn::make(__('Quantity'))->width('6.5rem'),
                            TableColumn::make(__('Unit price'))->width('9rem'),
                            TableColumn::make(__('Subtotal'))->width('9rem'),
                        ])
                        ->compact()
                        ->defaultItems(1)
                        // An item added after the order was created is an
                        // upsell (owner request, 2026-10-05).
                        ->mutateRelationshipDataBeforeCreateUsing(fn (array $data, string $operation): array => $operation === 'edit'
                            ? [...$data, 'is_upsell' => true]
                            : $data)
                        ->addActionLabel(__('Add item'))
                        ->reorderable(false)
                        ->live()
                        ->afterStateUpdated(fn (Get $get, Set $set) => self::setOrderTotals($get, $set))
                        ->columnSpanFull(),

                    // Several variations of one variable product in one go (owner request 2026-12-12).
                    Actions::make([self::addVariationsAction()])
                        ->key('addVariations')
                        ->visible(fn (?Order $record): bool => ! $record?->reseller_own_courier)
                        ->columnSpanFull(),

                    View::make('filament.orders.form-items-strip')
                        ->columnSpanFull(),
                ])
                ->columns(1),

            Section::make(__('Delivery'))
                ->extraAttributes(['class' => 'zz-pv zz-pf-card zz-pf-invoice'])
                ->icon('heroicon-o-truck')
                ->schema([
                    Select::make('status')
                        ->label(__('Order Status'))
                        ->options(Order::translated(Order::STATUSES))
                        ->default('draft')
                        ->required()
                        ->live()
                        ->disabled(fn (?Order $record): bool => (bool) $record?->exists)
                        ->infoTip(fn (?Order $record): string => $record?->exists
                            ? __('Use Change status to follow the controlled workflow.')
                            : __('Controls invoice, stock, accounts, and sales reporting.')),

                    // Owner request 2026-11-06: most orders go by courier, but some customers pay in advance and take an
                    // instant rider (Pathao Parcel, Lalamove, Uber Parcel) and some collect from the office. Those need no
                    // courier provider, no booking, no shipping fee and no COD.
                    Select::make('delivery_method')
                        ->label(__('How is it delivered?'))
                        ->options(fn (): array => collect(Order::DELIVERY_METHODS)->map(fn (string $label): string => __($label))->all())
                        ->default(Order::DELIVERY_COURIER)
                        ->required()
                        ->native(false)
                        ->live()
                        ->disabled(fn (?Order $record): bool => (bool) $record?->exists && ! $record->canChangeDeliveryMethod())
                        ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                            if (($state ?? Order::DELIVERY_COURIER) === Order::DELIVERY_COURIER) {
                                $customerId = $get('customer_id');
                                self::setShippingFee($get, $set, filled($customerId) ? Customer::query()->find($customerId) : null);

                                return;
                            }

                            $set('shipping_zone', null);
                            $set('shipping_fee', 0);
                            $set('courier_provider_id', null);
                            $set('delivery_status', CourierBooking::STATUS_NOT_BOOKED);
                            self::setOrderTotals($get, $set);
                        })
                        ->infoTip(fn (?Order $record): string => $record?->exists && ! $record->canChangeDeliveryMethod()
                            ? __('The delivery method cannot change once a courier is booked or the order is handed over.')
                            : __('Courier books a parcel as before. Instant delivery (Pathao Parcel, Lalamove, Uber Parcel) and Office pickup need no courier and no COD.')),

                    Select::make('instant_service')
                        ->label(__('Instant service'))
                        ->options(fn (): array => collect(Order::INSTANT_SERVICES)->map(fn (string $label): string => __($label))->all())
                        ->native(false)
                        ->placeholder(__('Choose the service'))
                        ->visible(fn (Get $get): bool => $get('delivery_method') === Order::DELIVERY_INSTANT)
                        ->required(fn (Get $get): bool => $get('delivery_method') === Order::DELIVERY_INSTANT),

                    TextInput::make('delivery_reference')
                        ->label(fn (Get $get): string => $get('delivery_method') === Order::DELIVERY_PICKUP ? __('Who will collect it?') : __('Rider name / phone / tracking'))
                        ->maxLength(191)
                        ->visible(fn (Get $get): bool => in_array($get('delivery_method'), [Order::DELIVERY_INSTANT, Order::DELIVERY_PICKUP], true))
                        ->infoTip(__('Optional. You can also fill this when you mark the order handed over.')),

                    Select::make('courier_provider_id')
                        ->visible(fn (Get $get): bool => ($get('delivery_method') ?? Order::DELIVERY_COURIER) === Order::DELIVERY_COURIER)
                        ->label(__('Courier'))
                        // The order's own courier stays listed when it is switched off
                        // (such as the courier an imported Nuport parcel was made with),
                        // or saving the order would fail on "The selected courier is invalid".
                        ->options(fn (?Order $record): array => CourierProvider::query()
                            ->where('company_id', app(CompanyContext::class)->id())
                            ->where(fn ($providers) => $providers->where('is_active', true)
                                ->when($record?->courier_provider_id, fn ($providers, $providerId) => $providers->orWhere('id', $providerId)))
                            ->orderBy('name')
                            ->get()
                            ->mapWithKeys(fn (CourierProvider $provider): array => [
                                $provider->getKey() => $provider->name.($provider->is_default ? ' (Default)' : ''),
                            ])
                            ->all())
                        ->placeholder(__('None'))
                        ->native(false)
                        ->infoTip(__('Pre-selects which courier "Book courier" defaults to. Pre-filled from the default courier on new orders; change it anytime before booking.')),
                ])
                ->columns(['default' => 1, 'md' => 3]),

            // What is rarely changed stays closed (owner approved 2026-12-27); the heading says what is set.
            // A mistake inside opens it by itself.
            Section::make(fn (Get $get): HtmlString => self::moreOptionsHeading($get))
                ->extraAttributes(['class' => 'zz-pv zz-pf-card zz-pf-invoice zz-pf-more'])
                ->icon('heroicon-o-adjustments-horizontal')
                ->schema([
                    TextInput::make('order_number')
                        ->label(__('Invoice Number'))
                        ->default(fn (): string => Order::nextOrderNumber())
                        ->required()
                        // The phone "Create New Order" popup keeps a draft of itself under this very number while it is
                        // filled in (OrderPopupDraftService); that draft is replaced by the order made on Create.
                        ->unique(ignoreRecord: true, modifyRuleUsing: function (Unique $rule, $livewire): Unique {
                            $draftId = is_object($livewire) && property_exists($livewire, 'autosavedOrderId')
                                ? app(OrderPopupDraftService::class)->find($livewire->autosavedOrderId)?->getKey()
                                : null;

                            return $draftId ? $rule->ignore($draftId) : $rule;
                        })
                        ->maxLength(255),

                    DatePicker::make('order_date')
                        ->label(__('Sale Date'))
                        ->default(now())
                        ->required(),

                    Select::make('warehouse_id')
                        ->label(__('Fulfillment warehouse'))
                        ->options(function (?Order $record): array {
                            $companyId = app(CompanyContext::class)->id();

                            return Warehouse::query()
                                ->where('company_id', $companyId)
                                ->where(fn ($query) => $query
                                    ->where('is_active', true)
                                    ->when($record?->warehouse_id, fn ($query, $warehouseId) => $query->orWhere('id', $warehouseId)))
                                ->orderByDesc('is_default')
                                ->orderBy('sort_order')
                                ->orderBy('name')
                                ->get()
                                ->mapWithKeys(fn (Warehouse $warehouse): array => [
                                    $warehouse->getKey() => $warehouse->name.($warehouse->is_default ? ' ('.__('Default').')' : ''),
                                ])
                                ->all();
                        })
                        ->default(fn (): ?int => Warehouse::defaultIdForCompany(app(CompanyContext::class)->id()))
                        ->searchable()
                        ->native(false)
                        ->required()
                        ->infoTip(__('The warehouse this order takes its stock from. Changing it on a saved order moves the booked sale to the newly chosen warehouse.')),

                    // Owner request 2026-11-05: staff can give the order to a reseller; it then
                    // appears in that reseller's own portal with the profit booked in their Earnings.
                    Select::make('reseller_customer_id')
                        ->label(__('Assign to reseller'))
                        ->options(fn (?Order $record): array => app(ResellerOrderAssignmentService::class)->resellers()
                            ->when($record?->reseller_customer_id, fn ($resellers, $resellerId) => $resellers->orWhere('id', $resellerId))
                            ->orderBy('name')
                            ->get()
                            ->mapWithKeys(fn (Customer $reseller): array => [$reseller->getKey() => app(ResellerOrderAssignmentService::class)->label($reseller)])
                            ->all())
                        ->searchable()
                        ->placeholder(__('Not assigned'))
                        ->native(false)
                        ->visible(fn (): bool => (bool) app(CompanyContext::class)->company()?->reseller_module_enabled)
                        // On the edit page staff can still give the order to a reseller, move it or take it back
                        // while it is not finished; the profit is re-booked for the new owner.
                        ->disabled(fn (string $operation, ?Order $record): bool => $operation !== 'create'
                            && $record?->exists
                            && ! app(ResellerOrderAssignmentService::class)->canChangeReseller($record))
                        ->infoTip(fn (string $operation, ?Order $record): string => match (true) {
                            $operation === 'create' => __('The order goes to this reseller\'s dashboard, and the profit (your price minus what the reseller pays the store) is added to their earnings once it is delivered.'),
                            $record && app(ResellerOrderAssignmentService::class)->canChangeReseller($record) => __('Changing the reseller moves this order, and its profit, to the new reseller\'s dashboard. Clear it to take the order back from the reseller.'),
                            default => __('The reseller can no longer be changed: the order was placed from the reseller portal, or it is already delivered, cancelled or returned.'),
                        }),

                    Select::make('delivery_status')
                        ->visible(fn (Get $get): bool => ($get('delivery_method') ?? Order::DELIVERY_COURIER) === Order::DELIVERY_COURIER)
                        ->label(__('Delivery Status'))
                        ->options(Order::translated(Order::DELIVERY_STATUSES))
                        ->default('not_booked')
                        ->required()
                        ->disabled(fn (?Order $record): bool => (bool) $record?->exists)
                        ->infoTip(fn (?Order $record): string => $record?->exists
                            ? __('Use Change status or courier actions to update delivery progress.')
                            : __('Controls courier progress shown on storefront tracking.')),
                ])
                ->columns(['default' => 1, 'md' => 2])
                ->collapsible()
                ->collapsed(),

            self::courierParcelSection(),

            Section::make(__('Note'))
                ->id(self::NOTE_SECTION)
                ->extraAttributes(['class' => 'zz-pv zz-pf-card zz-pf-note'])
                ->icon('heroicon-o-pencil-square')
                ->schema([
                    Textarea::make('note')
                        ->label(__('Note'))
                        ->hiddenLabel()
                        ->rows(3)
                        ->columnSpanFull(),
                ])
                ->collapsible()
                ->collapsed(fn (?Order $record): bool => blank($record?->note)),
        ];
    }

    /**
     * The parcel a staff member entered by hand at the courier (owner request 2026-11-10): Parcel ID, Tracking ID and
     * tracking link are recorded on the order's manual booking, so the order, the list and the PDF carry them. Shown
     * on the edit page of an order that goes by courier and has no courier-API booking (CourierService::recordManualParcel).
     */
    protected static function courierParcelSection(): Section
    {
        return Section::make(__('Courier parcel (entered by hand)'))
            ->icon('heroicon-o-truck')
            ->infoTip(__('Booked the parcel on the courier\'s own website or app? Write its Parcel ID, Tracking ID and tracking link here so the order keeps the record. Parcels booked with Steadfast or another connected courier fill these by themselves.'))
            ->visible(fn (?Order $record): bool => $record !== null
                && $record->usesCourier()
                && ($record->latestCourierBooking === null || $record->latestCourierBooking->provider?->driver === CourierProvider::DRIVER_MANUAL))
            ->schema([
                Select::make('manual_courier_provider_id')
                    ->label(__('Courier'))
                    // Active manual couriers, plus the one the booking already has (it may be switched off by now).
                    ->options(fn (?Order $record): array => CourierProvider::query()
                        ->where('driver', CourierProvider::DRIVER_MANUAL)
                        ->where(fn ($providers) => $providers
                            ->where('is_active', true)
                            ->when($record?->latestCourierBooking?->courier_provider_id, fn ($providers, $id) => $providers->orWhere('id', $id)))
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->dehydrated(false),
                TextInput::make('manual_parcel_id')
                    ->label(__('Parcel ID'))
                    ->maxLength(255)
                    ->dehydrated(false),
                TextInput::make('manual_tracking_id')
                    ->label(__('Tracking ID'))
                    ->maxLength(255)
                    ->dehydrated(false),
                TextInput::make('manual_tracking_link')
                    ->label(__('Tracking link'))
                    ->url()
                    ->maxLength(1000)
                    ->columnSpanFull()
                    ->dehydrated(false),
            ])
            ->columns(['default' => 1, 'md' => 3])
            ->collapsible();
    }

    /**
     * @return array<int, Component>
     */
    protected static function sideSections(): array
    {
        return [
            Section::make(__('Totals'))
                ->icon('heroicon-o-calculator')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card zz-pf-totals'])
                ->schema([
                    // Worked out by setOrderTotals() and shown in the Payment card's summary; kept as hidden
                    // state so they are saved with the order.
                    Hidden::make('subtotal'),
                    Hidden::make('total_amount'),

                    TextInput::make('discount')->label(__('Discount'))
                        ->numeric()
                        ->prefix('৳')
                        ->default(0)
                        ->minValue(0)
                        ->required()
                        // Owner rule 2026-11-18: on a reseller's order the discount is the reseller's, so at most their profit.
                        ->infoTip(function (Get $get, ?Order $record): ?string {
                            $max = app(ResellerOrderAssignmentService::class)->maxDiscount($record, $get('reseller_customer_id') ?? $record?->reseller_customer_id, (array) ($get('items') ?? []));

                            return $max === null ? null : __('This is a reseller\'s order, so the discount comes out of the reseller\'s profit, never from the store: at most ৳:max.', ['max' => MoneyFormatter::screenNumber($max)]);
                        })
                        ->rules([fn (Get $get, ?Order $record): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get, $record): void {
                            $max = app(ResellerOrderAssignmentService::class)->maxDiscount($record, $get('reseller_customer_id') ?? $record?->reseller_customer_id, (array) ($get('items') ?? []));

                            if ($max !== null && (float) $value > $max + 0.004) {
                                $fail(__('The discount cannot be more than the reseller\'s profit on this order (৳:max): it comes out of the reseller\'s profit, never from the store.', ['max' => MoneyFormatter::screenNumber($max)]));
                            }
                        }])
                        ->live(debounce: self::TOTALS_DEBOUNCE_MS)
                        ->afterStateUpdated(fn (Get $get, Set $set) => self::setOrderTotals($get, $set)),

                    TextInput::make('vat')->label(__('VAT'))
                        ->numeric()
                        ->prefix('৳')
                        ->default(0)
                        ->minValue(0)
                        ->required()
                        ->live(debounce: self::TOTALS_DEBOUNCE_MS)
                        ->afterStateUpdated(fn (Get $get, Set $set) => self::setOrderTotals($get, $set)),

                    Hidden::make('shipping_zone'),

                    TextInput::make('shipping_fee')
                        ->label(__('Shipping Fee'))
                        ->columnSpanFull()
                        ->numeric()
                        ->prefix('৳')
                        ->default(0)
                        ->minValue(0)
                        ->required()
                        ->live(debounce: self::TOTALS_DEBOUNCE_MS)
                        // An instant rider or a pickup carries no shipping fee (the customer pays the rider directly).
                        ->readOnly(fn (Get $get): bool => ($get('delivery_method') ?? Order::DELIVERY_COURIER) !== Order::DELIVERY_COURIER)
                        // info-tip:keep (a detected value)
                        ->helperText(fn (Get $get): ?string => match (true) {
                            ($get('delivery_method') ?? Order::DELIVERY_COURIER) !== Order::DELIVERY_COURIER => __('No shipping fee: the customer pays the rider directly, or collects from the office.'),
                            (bool) $get('shipping_zone') => __('Auto-detected zone: :zone. Adjust if needed.', ['zone' => ucfirst($get('shipping_zone'))]),
                            default => __('Could not detect a zone from the customer address — set manually if needed.'),
                        })
                        ->afterStateUpdated(fn (Get $get, Set $set) => self::setOrderTotals($get, $set)),

                    // Set when a reseller's own-courier order is placed
                    // (per-piece packaging charge); shown only on those.
                    TextInput::make('packaging_fee')
                        ->label(__('Packaging charge'))
                        ->columnSpanFull()
                        ->numeric()
                        ->prefix('৳')
                        ->readOnly()
                        ->dehydrated(false)
                        ->visible(fn (Get $get): bool => (float) ($get('packaging_fee') ?? 0) > 0),
                ])
                ->columns(2),

            // Its own section so a new person sees where the advance /
            // payment goes (owner request 2026-10-23): it used to sit
            // among the totals as a plain "Paid Amount".
            Section::make(__('Payment'))
                ->infoTip(__('Enter the advance or payment the customer has already paid. The courier is asked to collect only the due amount.'))
                ->icon('heroicon-o-banknotes')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card zz-pf-payment'])
                ->schema([
                    TextInput::make('paid_amount')
                        ->label(__('Advance / paid amount'))
                        ->numeric()
                        ->prefix('৳')
                        ->default(0)
                        ->minValue(0)
                        ->required()
                        ->live(debounce: self::TOTALS_DEBOUNCE_MS)
                        ->afterStateUpdated(fn (Get $get, Set $set) => self::setOrderTotals($get, $set))
                        // Once the order exists, paid_amount is the sum of the Payments
                        // History ledger (OrderPayment rows, recomputed by
                        // Order::recalculatePaidAmount()). The field can be typed on edit
                        // too (owner request 2026-11-05), but its value is never written to
                        // the order directly: dehydrated(false) keeps a stale copy from the
                        // time the page was loaded from overwriting what the ledger just
                        // recalculated, and EditOrder hands a changed value to
                        // OrderPaidAmountService, which adds or lowers ledger rows. Still a
                        // normal saved field at creation time, which auto-seeds the first
                        // ledger row (see Order::booted()'s `created` hook).
                        ->dehydrated(fn (string $operation): bool => $operation !== 'edit')
                        ->infoTip(fn (string $operation): string => $operation === 'edit'
                            ? __('You can change the advance here: a higher amount adds a payment, a lower amount takes the difference off the latest payments. Every payment is listed in Payments History below.')
                            : __('Money received so far. Leave 0 if nothing is paid yet; you can add more payments later from the order.')),

                    // Which account the customer paid into (Cash, bKash,
                    // bank…). Not an order column: CreateOrder hands it to
                    // the first Payments History row, which posts the money
                    // into that account's ledger so finance updates itself.
                    Select::make('payment_account_id')
                        ->label(__('Payment Method'))
                        ->options(fn (): array => OrderPayment::accountOptions())
                        ->searchable()
                        ->native(false)
                        ->dehydrated(false)
                        // On edit it only appears when the advance is raised: that new money needs an account.
                        ->visible(fn (string $operation, Get $get, ?Order $record): bool => $operation === 'create'
                            || (float) ($get('paid_amount') ?? 0) > self::ledgerTotal($record))
                        ->required(fn (string $operation, Get $get, ?Order $record): bool => OrderPayment::accountOptions() !== []
                            && (float) ($get('paid_amount') ?? 0) > ($operation === 'create' ? 0 : self::ledgerTotal($record)))
                        ->infoTip(__('The account the paid amount was received into. Its balance updates automatically.')),

                    // Shown in the summary below. Always derived (from total_amount and the real, ledger-
                    // synced paid_amount) by OrderWorkflowService::sync() right after every save, on both
                    // create and edit -- never the client-computed value sitting in the form when submitted,
                    // which can be stale for the same reason paid_amount is above.
                    Hidden::make('due_amount')
                        ->dehydrated(false),

                    View::make('filament.orders.form-summary')
                        ->columnSpanFull(),
                ])
                // Never collapsible: the whole point is that it is always in view.
                ->columns(1),
        ];
    }

    /** "More options", followed by the invoice number, sale date and warehouse that are set inside it. */
    protected static function moreOptionsHeading(Get $get): HtmlString
    {
        $date = $get('order_date');
        $warehouse = filled($get('warehouse_id')) ? Warehouse::query()->whereKey($get('warehouse_id'))->value('name') : null;

        $summary = collect([$get('order_number'), filled($date) ? LocalTime::date(Carbon::parse($date)) : null, $warehouse])
            ->filter()
            ->implode(' · ');

        return new HtmlString(e(__('More options')).($summary === '' ? '' : ' <span class="zz-pf-more-sum">'.e($summary).'</span>'));
    }

    /** What the order's Payments History already adds up to (0 for an order that is not saved yet). */
    protected static function ledgerTotal(?Order $record): float
    {
        return $record?->exists ? (float) $record->payments()->sum('amount') : 0.0;
    }

    /**
     * Puts what the AI read from a customer's message on the form: the customer (matched by phone, or created when
     * the staff member left that on), the products at their catalog price, the advance and the note. The totals,
     * the shipping zone and the courier fraud check follow the same path as choosing the customer by hand. A
     * summary says what was filled and what needs a person; nothing is saved until the order is created.
     *
     * @param  array{message?: string, create_customer?: bool}  $data
     */
    protected static function fillWithAi(array $data, Get $get, Set $set, object $livewire): void
    {
        $service = app(OrderAutofillService::class);

        try {
            $result = $service->read(app(CompanyContext::class)->company(), (string) ($data['message'] ?? ''));
        } catch (RuntimeException $exception) {
            Notification::make()->title(__('Could not fill the form'))->body($exception->getMessage())->danger()->send();

            return;
        }

        $notes = [];
        $warnings = $result['warnings'];
        $customerId = $result['customer']['id'];
        $created = false;

        if ($customerId === null && $result['customer']['is_new'] && ($data['create_customer'] ?? true)) {
            $customerId = $service->createCustomer($result['customer'])->getKey();
            $created = true;
        }

        $customer = $customerId ? Customer::query()->find($customerId) : null;

        if ($customer !== null && ! $customer->is_active) {
            $warnings[] = __(':name is an inactive customer, so they were not selected. Switch the customer on first.', ['name' => $customer->name]);
            $customer = null;
        }

        if ($customer !== null) {
            $set('customer_id', $customer->getKey());
            $set('customer_name', $customer->name);
            self::setShippingFee($get, $set, $customer);
            self::runExternalCourierFraudCheck($set, $customer, bypassCache: false);
            $notes[] = $created
                ? __('Customer: :name (new customer created)', ['name' => $customer->name])
                : __('Customer: :name (found by phone)', ['name' => $customer->name]);
        } elseif ($result['customer']['phone'] !== null) {
            $notes[] = __('Customer: :name, :phone is not in the system yet. Use the + next to Customer to add them.', ['name' => $result['customer']['name'] ?: '—', 'phone' => $result['customer']['phone']]);
        }

        if ($result['items'] !== []) {
            $set('items', collect($result['items'])->mapWithKeys(fn (array $item): array => [(string) Str::uuid() => [
                'product_id' => $item['product_id'],
                'product_variant_id' => $item['variant_id'],
                'variant_label' => $item['variant_label'],
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'subtotal' => $item['quantity'] * $item['unit_price'],
            ]])->all());
            $notes[] = __('Products: :count added at the catalog price', ['count' => count($result['items'])]);
        }

        if ($result['advance'] !== null) {
            $set('paid_amount', $result['advance']);

            if ($result['payment_account_id'] !== null) {
                $set('payment_account_id', $result['payment_account_id']);
            }

            $notes[] = __('Advance: ৳:amount', ['amount' => rtrim(rtrim(number_format($result['advance'], 2, '.', ''), '0'), '.')]);

            if ($result['payment_account_id'] === null && OrderPayment::accountOptions() !== []) {
                $warnings[] = __('Choose the Payment Method for the advance.');
            }
        }

        if ($result['note'] !== null) {
            $current = trim((string) $get('note'));
            $set('note', $current !== '' ? $current."\n".$result['note'] : $result['note']);
            // The closed Note card opens, so what was written gets checked.
            $livewire->dispatch('open-section', id: self::NOTE_SECTION);
            $notes[] = __('Note added');
        }

        self::setOrderTotals($get, $set);

        $lines = [...$notes, ...array_map(fn (string $warning): string => '⚠ '.$warning, $warnings)];

        Notification::make()
            ->title($warnings === [] ? __('Form filled. Check it, then press Create.') : __('Form filled. Please check the points below.'))
            ->body(new HtmlString(collect($lines)->map(fn (string $line): string => e($line))->implode('<br>')))
            ->color($warnings === [] ? 'success' : 'warning')
            ->icon($warnings === [] ? 'heroicon-o-check-circle' : 'heroicon-o-exclamation-triangle')
            ->persistent($warnings !== [])
            ->send();
    }

    /**
     * "Add several variations": pick a variable product, type a quantity for each variation it has, and one line per
     * variation with a quantity is added to the order (a variation that is already on the order gets the quantity
     * added to its line). The lines are ordinary order items, priced like a single pick (the variation's selling price).
     */
    protected static function addVariationsAction(): Action
    {
        return Action::make('addVariations')
            ->label(__('Add several variations'))
            ->icon('heroicon-o-squares-plus')
            ->color('gray')
            ->modalHeading(__('Add variations of one product'))
            ->modalSubmitActionLabel(__('Add to the order'))
            ->modalWidth('2xl')
            ->schema([
                Select::make('product_id')
                    ->label(__('Variable product'))
                    ->options(fn (): array => Product::query()
                        ->where('is_active', true)
                        ->where('has_variants', true)
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (Set $set, $state): void {
                        $variants = $state
                            ? ProductVariant::query()->where('product_id', $state)->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
                            : collect();

                        $set('variations', $variants->map(fn (ProductVariant $variant): array => [
                            'variant_id' => $variant->getKey(),
                            'label' => $variant->label().' ('.__('stock').': '.(int) $variant->stock.')',
                            'quantity' => null,
                        ])->values()->all());
                    }),

                Repeater::make('variations')
                    ->hiddenLabel()
                    ->addable(false)
                    ->deletable(false)
                    ->reorderable(false)
                    ->visible(fn (Get $get): bool => filled($get('product_id')))
                    ->itemLabel(fn (array $state): string => (string) ($state['label'] ?? ''))
                    ->schema([
                        Hidden::make('variant_id'),
                        Hidden::make('label'),
                        TextInput::make('quantity')
                            ->label(__('Quantity'))
                            ->integer()
                            ->minValue(0)
                            ->placeholder('0'),
                    ]),
            ])
            ->action(function (array $data, Get $get, Set $set): void {
                $product = Product::query()->find($data['product_id'] ?? null);
                $picked = collect($data['variations'] ?? [])->filter(fn (array $row): bool => (int) ($row['quantity'] ?? 0) > 0);

                if (! $product || $picked->isEmpty()) {
                    Notification::make()->title(__('Type a quantity for at least one variation.'))->warning()->send();

                    return;
                }

                $variants = ProductVariant::query()
                    ->where('product_id', $product->getKey())
                    ->whereIn('id', $picked->pluck('variant_id')->all())
                    ->get()
                    ->keyBy('id');

                // The empty line a new form starts with is replaced by the first variation.
                $items = collect($get('items') ?? [])
                    ->reject(fn (array $item): bool => blank($item['product_id'] ?? null))
                    ->all();

                foreach ($picked as $row) {
                    $variant = $variants->get($row['variant_id']);

                    if (! $variant) {
                        continue;
                    }

                    $quantity = (int) $row['quantity'];
                    $existing = collect($items)->search(fn (array $item): bool => (int) ($item['product_variant_id'] ?? 0) === (int) $variant->getKey());

                    if ($existing !== false) {
                        $items[$existing]['quantity'] = (int) ($items[$existing]['quantity'] ?? 0) + $quantity;
                        $items[$existing]['subtotal'] = $items[$existing]['quantity'] * (float) ($items[$existing]['unit_price'] ?? 0);

                        continue;
                    }

                    $price = (float) $variant->effectiveSalePrice();

                    $items[(string) Str::uuid()] = [
                        'product_id' => $product->getKey(),
                        'product_variant_id' => $variant->getKey(),
                        'variant_label' => $variant->label(),
                        'quantity' => $quantity,
                        'unit_price' => $price,
                        'subtotal' => $quantity * $price,
                    ];
                }

                $set('items', $items);
                self::setOrderTotals($get, $set);
            });
    }

    protected static function setItemSubtotal(Get $get, Set $set): void
    {
        $set('subtotal', (int) ($get('quantity') ?? 0) * (float) ($get('unit_price') ?? 0));
    }

    protected static function setOrderTotalsFromRepeater(Get $get, Set $set): void
    {
        self::setOrderTotals($get, $set, '../../');
    }

    protected static function setOrderTotals(Get $get, Set $set, string $prefix = ''): void
    {
        $items = $get($prefix.'items') ?? [];
        $subtotal = collect($items)
            ->sum(fn (array $item): float => (int) ($item['quantity'] ?? 0) * (float) ($item['unit_price'] ?? 0));
        $total = max(
            $subtotal
            - (float) ($get($prefix.'discount') ?? 0)
            + (float) ($get($prefix.'vat') ?? 0)
            + (float) ($get($prefix.'shipping_fee') ?? 0)
            + (float) ($get($prefix.'packaging_fee') ?? 0),
            0
        );
        $due = max($total - (float) ($get($prefix.'paid_amount') ?? 0), 0);

        $set($prefix.'subtotal', $subtotal);
        $set($prefix.'total_amount', $total);
        $set($prefix.'due_amount', $due);
    }

    protected static function setShippingFee(Get $get, Set $set, ?Customer $customer): void
    {
        $company = app(CompanyContext::class)->company();

        if (! $customer || ! $company) {
            return;
        }

        // An instant rider or a pickup has no shipping fee, whoever the customer is.
        if (($get('delivery_method') ?? Order::DELIVERY_COURIER) !== Order::DELIVERY_COURIER) {
            $set('shipping_zone', null);
            $set('shipping_fee', 0);
            self::setOrderTotals($get, $set);

            return;
        }

        $result = app(ShippingFeeService::class)->feeFor($customer->address, $company);

        $set('shipping_zone', $result['zone']);
        $set('shipping_fee', $result['fee']);
        self::setOrderTotals($get, $set);
    }

    /**
     * Shared by both the manual "Courier Fraud Check" button and the
     * automatic check that runs when a customer is selected. The automatic
     * path uses the 24h cache (bypassCache: false) so switching between
     * customers while building an order never spams the courier portals.
     */
    protected static function runExternalCourierFraudCheck(Set $set, ?Customer $customer, bool $bypassCache): void
    {
        if (! $customer?->phone) {
            return;
        }

        $result = app(ExternalCourierFraudService::class)->checkByPhone(
            $customer->phone,
            app(CompanyContext::class)->id() ?? $customer->company_id,
            $customer->getKey(),
            bypassCache: $bypassCache,
        );

        $set('external_fraud_result', $result);
    }
}
