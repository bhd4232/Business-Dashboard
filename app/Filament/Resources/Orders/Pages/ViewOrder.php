<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\Actions\ChangeOrderWorkflowAction;
use App\Filament\Resources\Orders\Actions\CourierBookingFeedback;
use App\Filament\Resources\Orders\Actions\DeliveryMethodActions;
use App\Filament\Resources\Orders\Actions\EmailCustomerAction;
use App\Filament\Resources\Orders\Actions\PayFromResellerBalanceAction;
use App\Filament\Resources\Orders\Actions\PutReturnedGoodsBackInStockAction;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Schemas\OrderInfolist;
use App\Filament\Resources\StorefrontPayments\StorefrontPaymentResource;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\CustomerRiskProfile;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\StorefrontPayment;
use App\Services\AuditLogService;
use App\Services\CompanyContext;
use App\Services\CourierService;
use App\Services\CustomerCreditService;
use App\Services\CustomerRiskService;
use App\Services\DuplicateOrderService;
use App\Services\OrderSummaryCardService;
use App\Services\PaymentTransactionCheckService;
use App\Services\ResellerCommissionService;
use App\Services\ResellerOwnCourierService;
use App\Services\ShortShipmentService;
use App\Support\MoneyFormatter;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Resources\RelationManagers\RelationManagerConfiguration;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use App\Support\Lang;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        // Nuport's per-order "Logs" tab narrates a "viewed by X" line
        // every time staff open the order; AuditLogService::record()
        // already accepts an arbitrary action string, so this needs no
        // schema change. Deduped per user per order for 5 minutes so a
        // Livewire refresh or accidental double-open doesn't spam the
        // activity feed built from these rows (OrderActivityFeedService).
        $cacheKey = 'order-viewed-log:'.$this->record->getKey().':'.(Auth::id() ?? 'guest');

        if (! Cache::has($cacheKey)) {
            Cache::put($cacheKey, true, now()->addMinutes(5));
            app(AuditLogService::class)->record('viewed', $this->record);
        }
    }

    /**
     * Two layouts of the same order (owner request 2026-11-04): a phone gets the card layout with a bottom action bar
     * (`filament.orders.mobile-view`), a wide screen gets the header with one action row, a main column (items, totals,
     * the payments / costs / history tabs, activity) and a side column that stays in view (`filament.orders.desktop-*`).
     * CSS shows the one that fits, as one grid on a wide screen; the relation managers (payments, costs, history) are
     * rendered once and shared. The old infolist (OrderInfolist) is no longer drawn on this page.
     */
    public function content(Schema $schema): Schema
    {
        if ($this->hasCombinedRelationManagerTabsWithContent()) {
            return parent::content($schema);
        }

        return $schema->components([
            View::make('filament.orders.mobile-view'),
            Group::make([View::make('filament.orders.desktop-head')])->extraAttributes(['class' => 'zz-og zz-og-head']),
            Group::make([View::make('filament.orders.desktop-main')])->extraAttributes(['class' => 'zz-og zz-og-main']),
            Group::make([View::make('filament.orders.desktop-side')])->extraAttributes(['class' => 'zz-og zz-og-side']),
            Group::make([$this->getRelationManagersContentComponent()])->extraAttributes(['class' => 'zz-og-rm']),
            Group::make([View::make('filament.orders.desktop-activity')])->extraAttributes(['class' => 'zz-og zz-og-act']),
        ]);
    }

    /**
     * The order's ledgers used to sit behind Filament's relation-manager tabs.
     * They are now stacked as separate sections (owner request 2026-11-13), so
     * Payments History, Associated Costs, Extra shipments and Status History
     * are all visible without switching a tab.
     */
    public function getRelationManagersContentComponent(): Component
    {
        $managers = $this->getCachedRelationManagers();
        $ownerRecord = $this->getRecord();
        $managerLivewireData = ['ownerRecord' => $ownerRecord, 'pageClass' => static::class];

        if ($activeLocale = (property_exists($this, 'activeLocale') ? $this->activeLocale : null)) {
            $managerLivewireData['activeLocale'] = $activeLocale;
        }

        return Group::make(
            collect($managers)
                ->map(function ($manager) use ($managerLivewireData): Livewire {
                    $normalizedManagerClass = $this->normalizeRelationManagerClass($manager);
                    $managerProperties = $manager instanceof RelationManagerConfiguration
                        ? [...$manager->relationManager::getDefaultProperties(), ...$manager->getProperties()]
                        : $manager::getDefaultProperties();

                    // Relation managers are lazy by default. Their `lazy`
                    // property must be removed from the child data too, not
                    // only switched off on the schema component.
                    unset($managerProperties['lazy']);

                    return Livewire::make(
                        $normalizedManagerClass,
                        [
                            ...$managerLivewireData,
                            ...$managerProperties,
                        ],
                    )
                        ->key($normalizedManagerClass)
                        // Relation managers are lazy by default. The old tabs only
                        // mounted the active one; these sections are all visible,
                        // so render each one instead of leaving a "Loading..." card.
                        ->lazy(false);
                })
                ->values()
                ->all(),
        )->extraAttributes(['class' => 'zz-ov-relations']);
    }

    /** @var Collection<int, Order>|null worked out once per request */
    protected ?Collection $duplicates = null;

    /** @return Collection<int, Order> the orders this one looks like (same buyer, day and product) */
    public function duplicateOrders(): Collection
    {
        return $this->duplicates ??= app(DuplicateOrderService::class)->othersOfOne($this->record);
    }

    public function canMarkNotDuplicate(): bool
    {
        return (bool) auth()->user()?->canPerformModelAbility('update', $this->record);
    }

    /**
     * The header actions the signed-in user can use right now, for the phone layout's bottom bar and "More" sheet and the wide layout's action row and ⋯ menu.
     * They are the page's own actions (same rules, same pop-ups); the layout only draws them differently.
     *
     * @return array<string, array{name: string, label: string, icon: ?string, color: string, url: ?string, newTab: bool}>
     */
    public function mobileActions(): array
    {
        $actions = [];

        foreach ($this->getCachedHeaderActions() as $action) {
            if (! $action instanceof Action || in_array($action->getName(), ['previousOrder', 'nextOrder'], true) || ! $action->isVisible()) {
                continue;
            }

            $color = $action->getColor();

            $actions[$action->getName()] = [
                'name' => $action->getName(),
                'label' => (string) $action->getLabel(),
                'icon' => match (true) {
                    is_string($action->getIcon()) => $action->getIcon(),
                    $action->getIcon() instanceof \BackedEnum => str_starts_with((string) $action->getIcon()->value, 'heroicon-') ? (string) $action->getIcon()->value : 'heroicon-'.$action->getIcon()->value,
                    $action->getName() === 'edit' => 'heroicon-o-pencil-square',
                    default => null,
                },
                'color' => is_string($color) ? $color : 'gray',
                'url' => $action->getUrl(),
                'newTab' => $action->shouldOpenUrlInNewTab(),
            ];
        }

        return $actions;
    }

    public function previousOrderUrl(): ?string
    {
        $id = $this->previousOrderId();

        return $id === null ? null : OrderResource::getUrl('view', ['record' => $id]);
    }

    public function nextOrderUrl(): ?string
    {
        $id = $this->nextOrderId();

        return $id === null ? null : OrderResource::getUrl('view', ['record' => $id]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('previousOrder')
                ->label(__('Previous'))
                ->icon('heroicon-o-chevron-left')
                ->iconButton()
                ->color('gray')
                ->visible(fn (): bool => $this->previousOrderId() !== null)
                ->url(fn (): string => OrderResource::getUrl('view', ['record' => $this->previousOrderId()])),
            Action::make('nextOrder')
                ->label(__('Next'))
                ->icon('heroicon-o-chevron-right')
                ->iconButton()
                ->color('gray')
                ->visible(fn (): bool => $this->nextOrderId() !== null)
                ->url(fn (): string => OrderResource::getUrl('view', ['record' => $this->nextOrderId()])),
            ChangeOrderWorkflowAction::make(),
            ...DeliveryMethodActions::make(),
            EmailCustomerAction::make(),
            PutReturnedGoodsBackInStockAction::make(),
            ...$this->resellerOwnCourierActions(),
            $this->payFromCustomerCreditAction(),
            Action::make('bookCourier')
                ->label(__('Book courier'))
                ->icon('heroicon-o-truck')
                ->visible(fn (): bool => $this->canBookCourier())
                ->schema($this->courierBookingForm())
                ->fillForm(fn (): array => app(CourierService::class)->bookingFormDefaults($this->record, 'manual'))
                ->action(function (Action $action, array $data): void {
                    CourierBookingFeedback::book($action, fn (): CourierBooking => app(CourierService::class)->createManualBooking($this->record, $data));
                    $this->record->refresh();
                }),
            Action::make('bookSteadfast')
                ->label(__('Book Steadfast'))
                ->icon('heroicon-o-truck')
                ->color('warning')
                ->visible(fn (): bool => $this->canBookCourier() && CourierProvider::query()
                    ->where('driver', CourierProvider::DRIVER_STEADFAST)
                    ->where('is_active', true)
                    ->exists())
                ->schema($this->steadfastBookingForm())
                ->fillForm(fn (): array => app(CourierService::class)->bookingFormDefaults($this->record, 'steadfast'))
                ->action(function (Action $action, array $data): void {
                    $provider = CourierProvider::query()->findOrFail($data['courier_provider_id']);
                    CourierBookingFeedback::book($action, fn (): CourierBooking => app(CourierService::class)->createSteadfastBooking($this->record, $provider, $data));
                    $this->record->refresh();
                }),
            Action::make('markDelivered')
                ->label(__('Mark delivered'))
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn (): bool => filled($this->record->latestCourierBooking) && ! in_array($this->record->delivery_status, [
                    CourierBooking::STATUS_DELIVERED,
                    CourierBooking::STATUS_RETURNED,
                    CourierBooking::STATUS_CANCELLED,
                ], true))
                ->requiresConfirmation()
                ->modalDescription(__('Only when the customer has received the parcel. This moves the order to Delivered without asking the courier.'))
                ->action(function (Action $action): void {
                    CourierBookingFeedback::run($action, fn () => app(CourierService::class)->updateStatus($this->record->latestCourierBooking, CourierBooking::STATUS_DELIVERED, 'Marked delivered from order detail.'), __('Marked delivered'));
                    $this->record->refresh();
                }),
            Action::make('markReturned')
                ->label(__('Mark returned'))
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('danger')
                ->visible(fn (): bool => filled($this->record->latestCourierBooking) && ! in_array($this->record->delivery_status, [
                    CourierBooking::STATUS_DELIVERED,
                    CourierBooking::STATUS_RETURNED,
                    CourierBooking::STATUS_CANCELLED,
                ], true))
                ->requiresConfirmation()
                ->action(function (Action $action): void {
                    CourierBookingFeedback::run($action, fn () => app(CourierService::class)->updateStatus($this->record->latestCourierBooking, CourierBooking::STATUS_RETURNED, 'Marked returned from order detail.'), __('Marked returned'));
                    $this->record->refresh();
                }),
            $this->courierAmountAction(),
            Action::make('notDuplicate')
                ->label(__('Not a duplicate'))
                ->icon('heroicon-o-check')
                ->color('gray')
                ->visible(fn (): bool => $this->canMarkNotDuplicate() && $this->duplicateOrders()->isNotEmpty())
                ->requiresConfirmation()
                ->modalDescription(fn (): string => __('The mark is taken off this order and off :orders. It comes back only if the same buyer orders the same product again that day.', ['orders' => $this->duplicateOrders()->pluck('order_number')->implode(', ')]))
                ->action(function (): void {
                    app(DuplicateOrderService::class)->markSeparate($this->record, auth()->id());
                    $this->duplicates = null;
                    Notification::make()->success()->title(__('Marked as a separate order'))->send();
                }),
            Action::make('courierLots')
                ->label(__('Number of lots'))
                ->icon('heroicon-o-squares-2x2')
                ->color('gray')
                ->visible(fn (): bool => $this->hasLiveBooking() && OrderResource::canEdit($this->record))
                ->modalDescription(__('The courier is not told about this change: tell the courier yourself if the parcel is already booked with them.'))
                ->schema([
                    TextInput::make('total_lot')->label(__('Total lot'))
                        ->numeric()
                        ->integer()
                        ->minValue(1)
                        ->maxValue(100)
                        ->required(),
                ])
                ->fillForm(fn (): array => ['total_lot' => $this->record->latestCourierBooking->lotCount()])
                ->action(function (array $data): void {
                    app(CourierService::class)->changeLotCount($this->record->latestCourierBooking, (int) $data['total_lot']);
                    $this->record->refresh();
                    Notification::make()->title(__('Number of lots saved'))->success()->send();
                }),
            Action::make('lotStickers')
                ->label(__('Lot stickers'))
                ->icon('heroicon-o-tag')
                ->color('gray')
                ->visible(fn (): bool => $this->hasLiveBooking() && $this->record->latestCourierBooking->lotCount() > 1)
                ->url(fn (): string => route('orders.lot-stickers', ['order' => $this->record, 'print' => 1]))
                ->openUrlInNewTab(),
            $this->shortShipmentAction(),
            Action::make('orderSummaryCard')
                ->label(__('Order summary card'))
                ->icon('heroicon-o-share')
                ->color('gray')
                ->modalHeading(__('Order summary card'))
                ->modalWidth('lg')
                ->modalContent(fn () => view('filament.orders.summary-card', [
                    'card' => app(OrderSummaryCardService::class)->build($this->record),
                    'pdfUrl' => route('orders.summary-card.pdf', ['order' => $this->record]),
                ]))
                ->modalSubmitAction(false)
                ->modalCancelActionLabel(__('Close')),
            Action::make('orderSummaryCardPdf')
                ->label(__('Order summary card (PDF)'))
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->url(fn () => route('orders.summary-card.pdf', ['order' => $this->record]))
                ->openUrlInNewTab(),
            Action::make('print')
                ->label(__('Print'))
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->url(fn () => route('orders.print', ['order' => $this->record, 'print' => 1]))
                ->openUrlInNewTab(),
            EditAction::make(),
        ];
    }

    /** A parcel that is booked with a courier and not cancelled or failed. */
    protected function hasLiveBooking(): bool
    {
        $booking = $this->record->latestCourierBooking;

        return $booking !== null && ! in_array($booking->status, [CourierBooking::STATUS_CANCELLED, CourierBooking::STATUS_FAILED], true);
    }

    /**
     * The courier still has the amount it was booked with (items added, a payment came in, a discount was given).
     * For our own manual delivery the app changes it; for a courier company staff change it with the courier (their
     * APIs have no call for it) and confirm here, so the booking and the activity show what the courier really has.
     */
    protected function courierAmountAction(): Action
    {
        $mismatch = fn (): ?array => app(CourierService::class)->codMismatch($this->record);

        return Action::make('courierAmountUpdated')
            ->label(fn (): string => ($mismatch()['automatic'] ?? false) ? __('Update courier amount') : __('Courier amount updated'))
            ->icon('heroicon-o-banknotes')
            ->color('warning')
            ->visible(fn (): bool => $mismatch() !== null && (Auth::user()?->hasPermission('sales.update') ?? false))
            ->modalHeading(__('Change the amount the courier collects'))
            ->modalDescription(function () use ($mismatch): string {
                $found = $mismatch();

                return $found === null ? '' : OrderInfolist::codMismatchMessage($this->record)
                    .' '.($found['automatic']
                        ? __('This delivery is our own, so the amount is changed here.')
                        : __('Press the button only after the courier has the new amount: the courier companies take the amount when the parcel is booked and the app cannot change it for them.'));
            })
            ->schema([
                Textarea::make('note')
                    ->label(__('Note (who at the courier agreed)'))
                    ->rows(2)
                    ->maxLength(500),
            ])
            ->modalSubmitActionLabel(__('Save the new amount'))
            ->action(function (array $data) use ($mismatch): void {
                $found = $mismatch();

                if ($found === null) {
                    Notification::make()->info()->title(__('The courier already has the right amount.'))->send();

                    return;
                }

                app(CourierService::class)->recordCodChange(
                    $found['booking'],
                    $found['needed'],
                    filled($data['note'] ?? null) ? 'COD changed with the courier: '.trim((string) $data['note']) : null,
                );
                $this->record->refresh();

                Notification::make()->success()->title(__('Courier amount saved'))->send();
            });
    }

    /**
     * Fewer pieces went out than were ordered and the customer confirmed it (video call / unboxing video): the order
     * is cut down to the pieces sent and the new amount for the courier is worked out and shown (ShortShipmentService).
     */
    protected function shortShipmentAction(): Action
    {
        $service = fn (): ShortShipmentService => app(ShortShipmentService::class);

        return Action::make('shortShipment')
            ->label(__('Fewer pieces sent'))
            ->icon('heroicon-o-scale')
            ->color('gray')
            ->visible(fn (): bool => (Auth::user()?->hasPermission('sales.update') ?? false) && $service()->allowedFor($this->record))
            ->modalHeading(__('Cut the order down to the pieces sent'))
            ->modalDescription(__('Use this when fewer pieces went out than were ordered and the customer confirmed it on a video call or from the unboxing video. Enter the pieces that were really sent. The order, the customer\'s due and the stock follow, and the new amount for the courier to collect is worked out below.'))
            ->schema(function () use ($service): array {
                $this->record->loadMissing('items.product');
                $fields = [];

                foreach ($this->record->items as $item) {
                    $fields[] = TextInput::make('sent.'.$item->getKey())
                        ->label(trim(($item->product?->name ?? __('Item')).($item->variant_label ? ' ('.$item->variant_label.')' : '')))
                        // info-tip:keep (live value: what was ordered)
                        ->helperText(__('Ordered :quantity at :price each', [
                            'quantity' => $item->quantity,
                            'price' => MoneyFormatter::screenCurrency((float) $item->unit_price, $this->record->company?->currency ?: 'BDT'),
                        ]))
                        ->numeric()
                        ->integer()
                        ->minValue(0)
                        ->maxValue((int) $item->quantity)
                        ->default((int) $item->quantity)
                        ->required()
                        ->live(onBlur: true);
                }

                return [
                    ...$fields,
                    Placeholder::make('short_result')
                        ->label(__('Amount for the courier to collect'))
                        ->content(function (Get $get) use ($service): HtmlString {
                            $preview = $service()->preview($this->record, (array) ($get('sent') ?? []));
                            $currency = $this->record->company?->currency ?: 'BDT';
                            $money = fn (float $amount): string => e(MoneyFormatter::screenCurrency($amount, $currency));

                            if ($preview['missing_pieces'] === 0) {
                                return new HtmlString('<span>'.e(__('Every piece is marked as sent, so nothing changes.')).'</span>');
                            }

                            return new HtmlString(
                                '<div><strong>'.$money($preview['new_cod']).'</strong> '
                                .e(__('(now :current, minus :missing for :pieces piece(s) left out)', [
                                    'current' => MoneyFormatter::screenCurrency($preview['current_cod'], $currency),
                                    'missing' => MoneyFormatter::screenCurrency($preview['missing_value'], $currency),
                                    'pieces' => $preview['missing_pieces'],
                                ])).'</div>'
                            );
                        }),
                    Textarea::make('note')
                        ->label(__('How the customer confirmed'))
                        ->placeholder(__('For example: video call on 1 Nov, the customer showed what arrived'))
                        ->required()
                        ->rows(2)
                        ->maxLength(500),
                ];
            })
            ->modalSubmitActionLabel(__('Cut the order down'))
            ->action(function (array $data) use ($service): void {
                try {
                    $applied = $service()->apply($this->record, (array) ($data['sent'] ?? []), (string) ($data['note'] ?? ''));
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title(collect($exception->errors())->flatten()->implode(' '))->send();

                    return;
                }

                $this->record->refresh();
                $currency = $this->record->company?->currency ?: 'BDT';
                $booking = $this->record->latestCourierBooking;
                $live = $booking && in_array($booking->status, CourierBooking::ACTIVE_STATUSES, true);

                Notification::make()
                    ->success()
                    ->title(__('The order now matches the pieces sent'))
                    ->body($live
                        ? __('Tell the courier (tracking :tracking) to collect :amount, then press "Courier amount updated".', [
                            'tracking' => $booking->tracking_id ?: '—',
                            'amount' => MoneyFormatter::screenCurrency($applied['new_cod'], $currency),
                        ])
                        : __('The amount to collect is now :amount.', ['amount' => MoneyFormatter::screenCurrency($applied['new_cod'], $currency)]))
                    ->persistent($live)
                    ->send();
            });
    }

    /**
     * PaymentsRelationManager dispatches this after every add/edit/delete of
     * a payment row. The infolist reads straight off $this->record, so a
     * refresh here is enough to show the ledger-recalculated paid_amount/
     * due_amount right away instead of only on the next full page load.
     */
    #[On('order-payment-updated')]
    public function refreshPaymentTotals(): void
    {
        $this->record->refresh();
    }

    protected function courierBookingForm(bool $includeProvider = true): array
    {
        $this->record->loadMissing('customer');

        $schema = [
            Placeholder::make('risk_notice')
                ->label(__('Customer Risk Check'))
                ->content(function (): string {
                    $profile = app(CustomerRiskService::class)->evaluateCustomer($this->record->customer, $this->record);

                    return "{$profile->risk_score}/100 — ".(Lang::map(CustomerRiskProfile::LEVELS)[$profile->risk_level] ?? $profile->risk_level);
                }),
            TextInput::make('tracking_id')
                ->label(__('Tracking ID'))
                ->infoTip(__('Leave blank to auto-generate a manual tracking ID.'))
                ->maxLength(255),
            TextInput::make('parcel_id')
                ->label(__('Parcel ID'))
                ->maxLength(255),
            TextInput::make('tracking_link')
                ->label(__('Tracking link'))
                ->url()
                ->maxLength(1000),
            // Prefilled by the action's ->fillForm() from
            // CourierService::bookingFormDefaults() — the single source of
            // truth for recipient + COD defaults.
            TextInput::make('recipient_name')->label(__('Recipient name'))
                ->required()
                ->maxLength(255),
            TextInput::make('recipient_phone')->label(__('Recipient phone'))
                ->tel()
                ->maxLength(255),
            Textarea::make('recipient_address')->label(__('Recipient address'))
                ->rows(3),
            TextInput::make('cod_amount')->label(__('COD amount'))
                ->numeric()
                ->prefix('৳')
                ->minValue(0)
                // info-tip:keep (a computed amount)
                ->helperText(fn (): string => app(CourierService::class)->codHelperText($this->record)),
            TextInput::make('total_lot')->label(__('Total lot'))
                ->infoTip(__('How many separate cartons or packets the courier picks up for this order, not the number of pieces inside. Normally 1.'))
                ->numeric()
                ->integer()
                ->minValue(1)
                ->maxValue(100),
            Textarea::make('note')->label(__('Note'))
                ->rows(2),
        ];

        if (! $includeProvider) {
            return $schema;
        }

        return [
            Select::make('courier_provider_id')
                ->label(__('Custom Provider'))
                ->options(fn (): array => CourierProvider::query()
                    ->where('driver', CourierProvider::DRIVER_MANUAL)
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all())
                ->placeholder(__('Default Custom'))
                ->native(false),
            ...$schema,
        ];
    }

    protected function steadfastBookingForm(): array
    {
        return [
            Select::make('courier_provider_id')
                ->label(__('Steadfast Provider'))
                ->options(fn (): array => CourierProvider::query()
                    ->where('driver', CourierProvider::DRIVER_STEADFAST)
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all())
                ->required()
                ->native(false),
            ...$this->courierBookingForm(includeProvider: false),
            TextInput::make('alternative_phone')->label(__('Alternative phone'))
                ->tel()
                ->maxLength(255),
            // recipient_email + delivery_type are prefilled by the action's
            // ->fillForm() (CourierService::bookingFormDefaults()).
            TextInput::make('recipient_email')->label(__('Recipient email'))
                ->email()
                ->maxLength(255),
            TextInput::make('item_description')->label(__('Item description'))
                ->maxLength(255),
            Select::make('delivery_type')->label(__('Delivery type'))
                ->options([
                    0 => 'Home Delivery',
                    1 => 'Point Delivery / Hub Pickup',
                ])
                ->native(false),
        ];
    }

    /**
     * The customer paid more than an earlier order's total; staff may use that credit for this order (owner request
     * 2026-12-17). Never automatic: staff choose the amount, at most the credit and at most what is still due.
     */
    protected function payFromCustomerCreditAction(): Action
    {
        $credit = app(CustomerCreditService::class);

        return Action::make('payFromCustomerCredit')
            ->label(__('Pay from customer credit'))
            ->icon('heroicon-o-wallet')
            ->color('success')
            ->visible(fn (): bool => $credit->usableOn($this->record) > 0)
            ->modalHeading(__('Pay this order from the customer\'s credit?'))
            ->modalDescription(fn (): string => __('The customer has :credit credit (paid above earlier orders). This order still has :due due.', [
                'credit' => \App\Support\BanglaDigits::numberFormat($credit->balance($this->record->customer_id), 2),
                'due' => \App\Support\BanglaDigits::numberFormat((float) $this->record->due_amount, 2),
            ]))
            ->fillForm(fn (): array => ['amount' => $credit->usableOn($this->record)])
            ->schema([
                TextInput::make('amount')
                    ->label(__('Amount'))
                    ->numeric()
                    ->prefix('৳')
                    ->minValue(0.01)
                    ->maxValue(fn (): float => $credit->usableOn($this->record))
                    ->required(),
            ])
            ->action(function (array $data, Action $action) use ($credit): void {
                try {
                    $credit->useOnOrder($this->record, (float) $data['amount']);
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->title(__('Could not pay from the customer credit'))
                        ->body(collect($exception->errors())->flatten()->implode(' '))
                        ->danger()
                        ->send();
                    $action->halt();

                    return;
                }

                Notification::make()->title(__('Paid from the customer credit'))->success()->send();
                $this->record->refresh();
                $this->dispatch('order-payment-updated');
            });
    }

    /**
     * A reseller's own-courier order: check their advance payment, then mark
     * the parcel packed with their parcel ID (ResellerOwnCourierService).
     *
     * @return array<int, Action>
     */
    protected function resellerOwnCourierActions(): array
    {
        // The oldest payment still waiting: the first advance, then the
        // extra the reseller sent after raising the total (one at a time).
        $pendingPayment = fn (): ?StorefrontPayment => $this->record->isResellerPrepaid()
            ? $this->record->resellerAdvancePayments()
                ->where('status', StorefrontPayment::STATUS_PENDING)
                // An online payment is confirmed by the gateway, never by hand.
                ->whereNotIn('gateway', array_keys(ResellerOwnCourierService::ONLINE_GATEWAYS))
                ->first()
            : null;

        return [
            Action::make('verifyResellerPayment')
                ->label(__('Verify reseller payment'))
                ->icon('heroicon-o-check-badge')
                ->color('success')
                ->visible(fn (): bool => $pendingPayment() !== null)
                ->modalDescription(function () use ($pendingPayment): ?string {
                    $payment = $pendingPayment();

                    return $payment ? __(':amount to :method from :sender, transaction :transaction.', [
                        'amount' => \App\Support\BanglaDigits::numberFormat((float) $payment->amount, 2),
                        'method' => $payment->paymentMethod?->name ?? __('Manual'),
                        'sender' => $payment->payment_method,
                        'transaction' => $payment->transaction_id,
                    ]) : null;
                })
                ->fillForm(fn (): array => ['amount_received' => (float) $pendingPayment()?->amount])
                ->schema([
                    StorefrontPaymentResource::repeatedTransactionCallout(fn (): ?string => ($payment = $pendingPayment()) ? app(PaymentTransactionCheckService::class)->warning($payment) : null),
                    // What really arrived; anything above the order's total goes
                    // to the reseller's deposit (owner rule, 2026-10-06).
                    TextInput::make('amount_received')
                        ->label(__('Amount received'))
                        ->numeric()
                        ->minValue(0.01)
                        ->required()
                        ->infoTip(__('Change it if a different amount arrived. Anything above the order total goes to the reseller\'s deposit for their next orders.')),
                    Select::make('account_id')
                        ->label(__('Received into'))
                        ->options(fn (): array => OrderPayment::accountOptions())
                        ->visible(fn (): bool => OrderPayment::accountOptions() !== [])
                        ->required(fn (): bool => OrderPayment::accountOptions() !== [])
                        ->native(false),
                ])
                ->action(function (array $data) use ($pendingPayment): void {
                    if ($payment = $pendingPayment()) {
                        app(ResellerOwnCourierService::class)->verifyPayment(
                            $payment,
                            isset($data['account_id']) ? (int) $data['account_id'] : null,
                            isset($data['amount_received']) ? (float) $data['amount_received'] : null,
                        );
                    }
                    $this->record->refresh();
                }),
            PayFromResellerBalanceAction::make(),
            Action::make('takeCostFromResellerBalance')
                ->label(__('Take store cost from reseller balance'))
                ->icon('heroicon-o-wallet')
                ->color('warning')
                ->visible(fn (): bool => app(ResellerOwnCourierService::class)->canTakeCostFromBalance($this->record))
                ->requiresConfirmation()
                ->modalHeading(__('Take the store cost of this order from the reseller\'s balance?'))
                ->modalDescription(function (): string {
                    $service = app(ResellerOwnCourierService::class);
                    $reseller = $this->record->reseller;
                    $cost = $service->storeCost($this->record);

                    return __('Takes :total (the reseller\'s price of the products :products plus the delivery charge :delivery) from the reseller\'s deposit first, then from their earnings, and makes a voucher. The order stays cash on delivery. The amount is given back when the order is delivered (the reseller\'s margin is paid as usual), cancelled or returned. Deposit :deposit, earnings :earnings.', [
                        'total' => \App\Support\BanglaDigits::numberFormat($cost['total'], 2),
                        'products' => \App\Support\BanglaDigits::numberFormat($cost['products'], 2),
                        'delivery' => \App\Support\BanglaDigits::numberFormat($cost['delivery'], 2),
                        'deposit' => \App\Support\BanglaDigits::numberFormat($reseller ? $service->spendableDeposit($reseller) : 0, 2),
                        'earnings' => \App\Support\BanglaDigits::numberFormat($reseller ? max(0.0, app(ResellerCommissionService::class)->balances($reseller)['available']) : 0, 2),
                    ]);
                })
                ->action(function (Action $action): void {
                    try {
                        $voucher = app(ResellerOwnCourierService::class)->takeCostFromBalance($this->record, auth()->id());
                    } catch (ValidationException $exception) {
                        Notification::make()
                            ->title(__('Could not take the cost from the reseller\'s balance'))
                            ->body(collect($exception->errors())->flatten()->implode(' '))
                            ->danger()
                            ->send();
                        $action->halt();

                        return;
                    }

                    Notification::make()
                        ->title(__('Cost taken from the reseller\'s balance'))
                        ->body(__('Voucher :number is now in the reseller\'s portal.', ['number' => $voucher->voucher_number]))
                        ->success()
                        ->send();
                    $this->record->refresh();
                }),
            Action::make('rejectResellerPayment')
                ->label(__('Reject reseller payment'))
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->visible(fn (): bool => $pendingPayment() !== null)
                ->requiresConfirmation()
                ->modalDescription(__('The reseller will see the payment as rejected and can send it again.'))
                ->action(function () use ($pendingPayment): void {
                    if ($payment = $pendingPayment()) {
                        app(ResellerOwnCourierService::class)->rejectPayment($payment);
                    }
                    $this->record->refresh();
                }),
            Action::make('markParcelPacked')
                ->label(__('Mark parcel packed'))
                ->icon('heroicon-o-archive-box')
                ->color('primary')
                ->visible(fn (): bool => app(ResellerOwnCourierService::class)->canMarkPacked($this->record))
                ->requiresConfirmation()
                ->modalDescription(fn (): string => __('Put parcel ID :parcel on the package before marking it packed.', ['parcel' => $this->record->reseller_parcel_id]))
                ->action(function (Action $action): void {
                    try {
                        app(ResellerOwnCourierService::class)->markPacked($this->record);
                    } catch (ValidationException $exception) {
                        // e.g. not enough stock to confirm the order: say why, never "nothing happened".
                        Notification::make()
                            ->title(__('Could not mark the parcel packed'))
                            ->body(collect($exception->errors())->flatten()->implode(' '))
                            ->danger()
                            ->send();
                        $action->halt();
                    }

                    Notification::make()->title(__('Parcel marked packed'))->success()->send();
                    $this->record->refresh();
                }),
        ];
    }

    protected function canBookCourier(): bool
    {
        // A live courier booking, not the Delivery status field, decides (see Order::courierBookingBlocker()).
        return app(CompanyContext::class)->hasCompany()
            && (int) app(CompanyContext::class)->id() === (int) $this->record->company_id
            && $this->record->courierBookingBlocker() === null;
    }

    /**
     * Nuport's `< >` arrows next to the order number, so staff can page
     * through orders without going back to the list. Id-based rather than
     * tied to whatever sort/filter the list table happened to have —
     * CompanyScope (BelongsToCompany) already keeps this scoped to the
     * current company like every other Order query.
     */
    protected function previousOrderId(): ?int
    {
        return Order::query()
            ->where('id', '<', $this->record->getKey())
            ->orderByDesc('id')
            ->value('id');
    }

    protected function nextOrderId(): ?int
    {
        return Order::query()
            ->where('id', '>', $this->record->getKey())
            ->orderBy('id')
            ->value('id');
    }
}
