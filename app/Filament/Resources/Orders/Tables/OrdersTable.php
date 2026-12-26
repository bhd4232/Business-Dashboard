<?php

namespace App\Filament\Resources\Orders\Tables;

use App\Filament\Resources\Orders\Actions\ChangeOrderWorkflowAction;
use App\Filament\Resources\Orders\Actions\CourierBookingFeedback;
use App\Filament\Resources\Orders\Actions\PayFromResellerBalanceAction;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Support\OrderListData;
use App\Livewire\OrderTrashTable;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\CustomerRiskProfile;
use App\Models\CustomerRiskReview;
use App\Models\Order;
use App\Services\CompanyContext;
use App\Services\CourierManager;
use App\Services\CourierService;
use App\Services\CustomerRiskService;
use App\Services\DuplicateOrderService;
use App\Services\OrderStatusWorkflowService;
use App\Services\ReportService;
use App\Support\Lang;
use App\Support\PhoneLinks;
use App\Support\TableRowFacts;
use App\Support\TypeToConfirmDelete;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Livewire as SchemaLivewire;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

class OrdersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['customer', 'items.product', 'items.productVariant', 'latestFraudCheck', 'latestRiskReview', 'latestCourierBooking.provider']))
            ->columns([
                // The columns follow the approved design (owner request 2026-11-06): the invoice with its date and
                // source under it, the customer with the phone and shortcuts under the name, what is in the order,
                // the total with what is owed under it, the status, and the delivery with the tracking under it.
                TextColumn::make('order_number')
                    ->label(__('Invoice'))
                    ->weight('bold')
                    ->description(fn (Order $record, $livewire): HtmlString => new HtmlString(
                        e(trim(($record->order_date?->localFormat('d M') ?? '').' · '.(__(Lang::map(Order::SOURCES)[$record->source ?? Order::SOURCE_ADMIN] ?? str($record->source)->headline()->toString())), ' ·'))
                        // The same buyer ordered the same product that day (owner request 2026-12-25).
                        .DuplicateOrderService::mark(self::duplicatesOf($record, $livewire), 'zz-ol-dup-chip')
                    ))
                    ->searchable()
                    ->sortable(),

                // Call and WhatsApp icons under the name: tapping them opens the phone's dialer / WhatsApp chat
                // directly. disabledClick() stops the row's "open order" link wrapping the icons.
                TextColumn::make('customer.name')
                    ->label(__('Customer'))
                    ->weight('semibold')
                    ->description(fn (Order $record): ?HtmlString => self::customerSubline($record))
                    ->disabledClick()
                    ->searchable()
                    ->sortable(),

                TextColumn::make('items_summary')
                    ->label(__('Items'))
                    ->state(fn (Order $record): string => OrderListData::itemsText($record))
                    ->placeholder('-')
                    ->wrap()
                    ->tooltip(fn (Order $record): ?string => OrderListData::itemsTooltip($record))
                    ->visibleFrom('md')
                    ->toggleable(),

                // Phone only: every item with its photo and piece count (owner request 2026-11-07). A computer shows the column above.
                TextColumn::make('items_visual')
                    ->label(__('Items'))
                    ->state(fn (Order $record): HtmlString => new HtmlString(view('filament.orders.list-items-visual', OrderListData::itemLines($record))->render()))
                    ->html()
                    ->hiddenFrom('md'),

                TextColumn::make('total_amount')
                    ->label(__('Amount'))
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->weight('bold')
                    ->alignEnd()
                    ->description(fn (Order $record): ?HtmlString => ($line = OrderListData::dueLine($record)) === null ? null : new HtmlString('<span class="zz-ol-due zz-ol-due-'.$line['tone'].'">'.e($line['text']).'</span>'))
                    ->visibleFrom('md')
                    ->sortable(),

                // Phone only: the same money as Total / Paid / Due side by side (phone design). A computer shows the column above.
                TextColumn::make('money_summary')
                    ->label(__('Amount'))
                    ->state(fn (Order $record): HtmlString => new HtmlString(view('filament.orders.list-money', ['order' => $record])->render()))
                    ->html()
                    ->hiddenFrom('md'),

                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __(Lang::map(Order::STATUSES)[$state] ?? str($state)->headline()->toString()))
                    ->color(fn (string $state): string => OrderListData::statusColor($state))
                    ->visibleFrom('md'),

                TextColumn::make('delivery_status')
                    ->label(__('Delivery'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state, Order $record): string => OrderListData::deliveryLabel($record))
                    ->color(fn (?string $state): string => OrderListData::deliveryColor($state))
                    // An instant rider or a pickup has no parcel ID: the line under the badge says how it is delivered.
                    // Otherwise the courier's name and the parcel ID the invoice prints; clicking the ID copies it.
                    ->description(fn (Order $record): ?HtmlString => match (true) {
                        ! $record->usesCourier() => new HtmlString(e($record->deliveryMethodLabel())),
                        ($courier = OrderListData::courierLine($record)) === null => null,
                        default => new HtmlString(view('filament.orders.list-courier-line', [...$courier, 'url' => self::trackingUrl($record)])->render()),
                    })
                    ->visibleFrom('md')
                    ->disabledClick()
                    ->sortable(),

                // Phone only: the order status, the courier status and the courier with its parcel ID on one row under
                // the invoice and date (owner request 2026-11-07). A computer shows the two badge columns above.
                TextColumn::make('phone_status_row')
                    ->label(__('Status'))
                    ->state(fn (Order $record): HtmlString => self::phoneStatusRow($record))
                    ->html()
                    ->disabledClick()
                    ->hiddenFrom('md'),

                // Still searchable (the search box finds a phone number or a tracking ID) but out of the way: the
                // phone sits under the name and the tracking under the delivery chip.
                TextColumn::make('customer.phone')
                    ->label(__('Phone'))
                    ->placeholder('-')
                    ->searchable()
                    ->copyable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('latestCourierBooking.provider_reference')
                    ->label(__('Parcel ID'))
                    ->placeholder('-')
                    ->searchable()
                    ->copyable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('latestCourierBooking.tracking_id')
                    ->label(__('Tracking ID'))
                    ->placeholder('-')
                    ->searchable()
                    ->copyable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('reseller.name')
                    ->label(__('Reseller'))
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('reseller_parcel_id')
                    ->label(__('Reseller parcel ID'))
                    ->placeholder('-')
                    ->searchable()
                    ->copyable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('order_date')
                    ->label(__('Sale Date'))
                    ->date()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('warehouse.name')
                    ->label(__('Fulfillment warehouse'))
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('source')
                    ->label(__('Source'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => __(Lang::map(Order::SOURCES)[$state ?? Order::SOURCE_ADMIN] ?? str($state)->headline()->toString()))
                    ->color(fn (?string $state): string => match ($state) {
                        Order::SOURCE_STOREFRONT => 'warning',
                        Order::SOURCE_OFFER => 'success',
                        Order::SOURCE_WOOCOMMERCE => 'info',
                        default => 'gray',
                    })
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('sales_channel')
                    ->label(__('Sales channel'))
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(fn (?string $state): string => Order::salesChannelLabel($state))
                    ->placeholder('-')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('paid_amount')->label(__('Paid amount'))
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('due_amount')->label(__('Due amount'))
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('latestFraudCheck.risk_level')
                    ->label(__('Risk'))
                    ->badge()
                    ->placeholder(__('Not checked'))
                    ->formatStateUsing(fn (?string $state): string => __(Lang::map(CustomerRiskProfile::LEVELS)[$state ?? ''] ?? 'Not checked'))
                    ->color(fn (?string $state): string => match ($state) {
                        'low' => 'success', 'medium' => 'warning', 'high', 'blacklisted' => 'danger', default => 'gray',
                    })
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('latestRiskReview.status')
                    ->label(__('Risk Review'))
                    ->badge()
                    ->placeholder(__('Not required'))
                    ->formatStateUsing(fn (?string $state): string => __(Lang::map(CustomerRiskReview::STATUSES)[$state ?? ''] ?? 'Not required'))
                    ->color(fn (?string $state): string => match ($state) {
                        CustomerRiskReview::STATUS_APPROVED => 'success',
                        CustomerRiskReview::STATUS_REJECTED => 'danger',
                        CustomerRiskReview::STATUS_PENDING => 'warning',
                        default => 'gray',
                    })
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')->label(__('Created at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('updated_at')->label(__('Updated at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))
                    ->options(Order::translated(Order::STATUSES)),

                SelectFilter::make('delivery_status')
                    ->label(__('Delivery'))
                    ->options(Order::translated(Order::DELIVERY_STATUSES)),

                Filter::make('website_pending')
                    ->label(__('Website orders to confirm'))
                    ->query(fn (Builder $query): Builder => ReportService::whereStorefrontPending($query))
                    ->toggle(),

                Filter::make('not_booked')
                    ->label(__('Not booked yet'))
                    ->query(fn (Builder $query): Builder => OrderListData::whereNotBooked($query))
                    ->toggle(),

                SelectFilter::make('delivery_method')
                    ->label(__('How it is delivered'))
                    ->options(fn (): array => collect(Order::DELIVERY_METHODS)->map(fn (string $label): string => __($label))->all()),

                SelectFilter::make('source')->label(__('Source'))
                    ->options(Order::translated(Order::SOURCES)),

                SelectFilter::make('sales_channel')
                    ->label(__('Sales channel'))
                    ->options(fn (): array => collect(Order::SALES_CHANNELS)
                        ->mapWithKeys(fn (string $label, string $channel): array => [$channel => Order::salesChannelLabel($channel)])
                        ->all()),

                TernaryFilter::make('reseller_own_courier')
                    ->label(__('Reseller\'s own courier')),

                // Orders with an item added after they were created (see
                // OrderItem::$is_upsell) — admin-only, like the Upsell tag.
                TernaryFilter::make('has_upsell')
                    ->label(__('Upsell items'))
                    ->trueLabel(__('With upsell items'))
                    ->falseLabel(__('Without upsell items'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereHas('items', fn (Builder $items): Builder => $items->where('is_upsell', true)),
                        false: fn (Builder $query): Builder => $query->whereDoesntHave('items', fn (Builder $items): Builder => $items->where('is_upsell', true)),
                    ),

                SelectFilter::make('customer_id')
                    ->label(__('Customer'))
                    ->relationship('customer', 'name')
                    ->searchable(),

                // The "Date" button above the table sets this one (see quickFilter()).
                SelectFilter::make('order_period')
                    ->label(__('Date'))
                    ->options(self::periodOptions())
                    ->query(fn (Builder $query, array $data): Builder => self::applyPeriod($query, $data['value'] ?? null)),
            ])
            // Three buttons next to the search box, as in the design: Delivery, Source and Date narrow the list in one
            // tap. They set the same filters the Filters menu holds, so both always agree.
            ->headerActions([
                self::quickFilter('delivery_status', __('Delivery'), Order::translated(Order::DELIVERY_STATUSES)),
                self::quickFilter('delivery_method', __('Method'), collect(Order::DELIVERY_METHODS)->map(fn (string $label): string => __($label))->all()),
                self::quickFilter('source', __('Source'), Order::translated(Order::SOURCES)),
                self::quickFilter('order_period', __('Date'), self::periodOptions()),
            ])
            ->filtersTriggerAction(fn (Action $action): Action => $action
                ->button()
                ->label(__('More filters'))
                ->icon('heroicon-m-bars-3-bottom-left')
                ->color('gray')
                ->extraAttributes(['class' => 'zz-ol-quick']))
            ->recordClasses(fn (Order $record, $livewire): ?string => self::duplicatesOf($record, $livewire) === null ? null : 'zz-ol-dup')
            ->recordActionsColumnLabel(__('Action'))
            ->recordActions([
                // One button that says what to do next (design, owner request 2026-11-06): Book courier while the
                // order has none, Track once a parcel is on its way, Open for everything else. The rest sits in the
                // ⋯ menu after it.
                Action::make('bookCourier')
                    ->label(__('Book courier'))
                    ->icon('heroicon-o-truck')
                    ->color('primary')
                    ->button()
                    ->extraAttributes(['class' => 'zz-ol-act'])
                    ->visible(fn (Order $record): bool => self::canBookCourier($record))
                    ->schema(fn (Order $record): array => self::unifiedBookingForm($record))
                    ->fillForm(fn (Order $record): array => app(CourierService::class)->bookingFormDefaults($record))
                    ->action(function (Action $action, Order $record, array $data): void {
                        $provider = CourierProvider::query()->findOrFail($data['courier_provider_id']);
                        $payload = self::bookingPayloadFor($provider, $data);

                        CourierBookingFeedback::book($action, fn (): CourierBooking => match ($provider->driver) {
                            CourierProvider::DRIVER_STEADFAST => app(CourierService::class)->createSteadfastBooking($record, $provider, $payload),
                            CourierProvider::DRIVER_PATHAO => app(CourierService::class)->createPathaoBooking($record, $provider, $payload),
                            CourierProvider::DRIVER_REDX => app(CourierService::class)->createRedxBooking($record, $provider, $payload),
                            CourierProvider::DRIVER_ECOURIER => app(CourierService::class)->createECourierBooking($record, $provider, $payload),
                            default => app(CourierService::class)->createManualBooking($record, $payload),
                        });
                    }),
                // Phone only (the CSS hides them on a computer, where the phone sits under the name): call and WhatsApp
                // as buttons in the card's action row, as in the phone design.
                Action::make('callCustomer')
                    ->label(__('Call'))
                    ->icon('heroicon-m-phone')
                    ->iconButton()
                    ->color('gray')
                    ->extraAttributes(['class' => 'zz-ol-contact-act'])
                    ->url(fn (Order $record): ?string => PhoneLinks::telUrl($record->customer?->phone))
                    ->visible(fn (Order $record): bool => PhoneLinks::telUrl($record->customer?->phone) !== null),
                Action::make('whatsappCustomer')
                    ->label(__('WhatsApp'))
                    ->icon('heroicon-m-chat-bubble-left-right')
                    ->iconButton()
                    ->color('success')
                    ->extraAttributes(['class' => 'zz-ol-contact-act zz-ol-contact-act-ok'])
                    ->url(fn (Order $record): ?string => PhoneLinks::whatsappUrl($record->customer?->phone))
                    ->openUrlInNewTab()
                    ->visible(fn (Order $record): bool => PhoneLinks::whatsappUrl($record->customer?->phone) !== null),
                Action::make('trackParcel')
                    ->label(__('Track'))
                    ->icon('heroicon-o-map-pin')
                    ->color('gray')
                    ->button()
                    ->extraAttributes(['class' => 'zz-ol-act'])
                    ->url(fn (Order $record): ?string => self::trackingUrl($record))
                    ->openUrlInNewTab()
                    ->visible(fn (Order $record): bool => OrderListData::primaryAction($record, self::canBookCourier($record)) === 'track' && self::trackingUrl($record) !== null),
                Action::make('openOrder')
                    ->label(__('Open order'))
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->button()
                    ->extraAttributes(['class' => 'zz-ol-act'])
                    ->url(fn (Order $record): string => OrderResource::getUrl('view', ['record' => $record]))
                    ->visible(function (Order $record): bool {
                        $primary = OrderListData::primaryAction($record, self::canBookCourier($record));

                        return $primary === 'open' || ($primary === 'track' && self::trackingUrl($record) === null);
                    }),
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                    ChangeOrderWorkflowAction::make(),
                    Action::make('notDuplicate')
                        ->label(__('Not a duplicate'))
                        ->icon('heroicon-o-check')
                        ->visible(fn (Order $record, $livewire): bool => self::duplicatesOf($record, $livewire) !== null && (bool) auth()->user()?->canPerformModelAbility('update', $record))
                        ->requiresConfirmation()
                        ->modalDescription(fn (Order $record): string => __('The mark is taken off this order and off :orders. It comes back only if the same buyer orders the same product again that day.', ['orders' => app(DuplicateOrderService::class)->othersOfOne($record)->pluck('order_number')->implode(', ')]))
                        ->action(function (Order $record, $livewire): void {
                            app(DuplicateOrderService::class)->markSeparate($record, auth()->id());
                            // The page's rows were read before the click: read them again, so the mark goes at once.
                            $livewire->flushCachedTableRecords();
                            Notification::make()->success()->title(__('Marked as a separate order'))->send();
                        }),
                    // "Mark …": a bare green "Delivered" button next to a freshly
                    // booked order read like its status (owner report 2026-10-06).
                    Action::make('markDelivered')
                        ->label(__('Mark delivered'))
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->visible(fn (Order $record): bool => filled($record->latestCourierBooking) && ! in_array($record->delivery_status, [
                            CourierBooking::STATUS_DELIVERED,
                            CourierBooking::STATUS_RETURNED,
                            CourierBooking::STATUS_CANCELLED,
                        ], true))
                        ->requiresConfirmation()
                        ->modalDescription(__('Only when the customer has received the parcel. This moves the order to Delivered without asking the courier.'))
                        ->action(function (Action $action, Order $record): void {
                            CourierBookingFeedback::run($action, fn () => app(CourierService::class)->updateStatus($record->latestCourierBooking, CourierBooking::STATUS_DELIVERED, 'Marked delivered from order list.'), __('Marked delivered'));
                        }),
                    Action::make('markReturned')
                        ->label(__('Mark returned'))
                        ->icon('heroicon-o-arrow-uturn-left')
                        ->color('danger')
                        ->visible(fn (Order $record): bool => filled($record->latestCourierBooking) && ! in_array($record->delivery_status, [
                            CourierBooking::STATUS_DELIVERED,
                            CourierBooking::STATUS_RETURNED,
                            CourierBooking::STATUS_CANCELLED,
                        ], true))
                        ->requiresConfirmation()
                        ->action(function (Action $action, Order $record): void {
                            CourierBookingFeedback::run($action, fn () => app(CourierService::class)->updateStatus($record->latestCourierBooking, CourierBooking::STATUS_RETURNED, 'Marked returned from order list.'), __('Marked returned'));
                        }),
                    PayFromResellerBalanceAction::make(),
                    Action::make('print')
                        ->label(__('Print'))
                        ->icon('heroicon-o-printer')
                        ->url(fn (Order $record): string => route('orders.print', ['order' => $record, 'print' => 1]))
                        ->openUrlInNewTab(),
                ])->label(__('More actions'))->icon('heroicon-m-ellipsis-horizontal')->iconButton()->color('gray'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('changeWorkflowStatus')
                        ->label(__('Change status'))
                        ->icon('heroicon-o-arrow-path-rounded-square')
                        ->visible(fn (): bool => Auth::user()?->hasPermission('sales.update') ?? false)
                        ->schema([
                            Select::make('stage')
                                ->label(__('Next stage'))
                                ->options(Order::translated(Order::WORKFLOW_STAGES))
                                ->required()
                                ->live()
                                ->native(false),
                            Textarea::make('reason')
                                ->label(__('Reason / note'))
                                ->rows(3)
                                ->maxLength(1000)
                                ->required(fn (Get $get): bool => in_array($get('stage'), Order::REASON_REQUIRED_STAGES, true))
                                ->infoTip(__('Orders that cannot legally reach the selected stage will be skipped.')),
                        ])
                        ->requiresConfirmation()
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records, array $data): void {
                            $updated = 0;
                            $skipped = [];

                            foreach ($records as $record) {
                                try {
                                    app(OrderStatusWorkflowService::class)->transition(
                                        $record,
                                        $data['stage'],
                                        $data['reason'] ?? null,
                                        'bulk',
                                    );
                                    $updated++;
                                } catch (ValidationException $exception) {
                                    // Each skipped order with its own reason (a transition that is not
                                    // allowed, or not enough stock), never a bare count.
                                    $skipped[] = $record->order_number.': '.collect($exception->errors())->flatten()->implode(' ');
                                }
                            }

                            $notification = Notification::make()
                                ->title(__(':count order(s) updated', ['count' => $updated]))
                                ->body($skipped !== [] ? __(':count order(s) were skipped:', ['count' => count($skipped)]).' '.implode(' | ', $skipped) : null);

                            if ($updated === 0) {
                                $notification->danger();
                            } elseif ($skipped !== []) {
                                $notification->warning();
                            } else {
                                $notification->success();
                            }

                            $notification->send();
                        }),
                    BulkAction::make('bookCourierBulk')
                        ->label(__('Book courier'))
                        ->icon('heroicon-o-truck')
                        ->color('primary')
                        ->visible(fn (): bool => Auth::user()?->hasPermission('sales.update') ?? false)
                        ->schema(fn (): array => self::bulkBookingForm())
                        ->requiresConfirmation()
                        ->modalDescription(__('Books every selected, not-yet-booked order through the chosen courier. Orders that cannot be booked are skipped, each with the reason.'))
                        ->deselectRecordsAfterCompletion()
                        ->action(fn (Collection $records, array $data) => self::bookCourierBulk($records, $data)),
                    BulkAction::make('printInvoicesBulk')
                        ->label(__('Print invoices'))
                        ->icon('heroicon-o-printer')
                        ->color('gray')
                        // Deliberately NOT ->url(): a bulk action's trigger
                        // link is rendered once and doesn't re-evaluate as
                        // checkboxes are (de)selected client-side, so a
                        // ->url() closure here would keep opening the print
                        // view with whatever selection existed at the last
                        // full render — often empty. ->action() instead
                        // always sees the live selection (same as every
                        // other bulk action here) and opens the new tab
                        // itself via a JS effect once the URL is computed.
                        // No ->schema()/->requiresConfirmation(), so this is
                        // still one click, matching the row-level "print"
                        // action's directness.
                        ->action(fn (Collection $records, $livewire) => self::printInvoicesBulk($records, $livewire)),
                    DeleteBulkAction::make()
                        ->label(__('Move to trash'))
                        ->icon('heroicon-o-trash')
                        // A returned or refunded order is never trashed (OrderResource::canDelete()); it is skipped and reported.
                        ->authorizeIndividualRecords(fn (Order $record): bool => OrderResource::canDelete($record))
                        ->modalHeading(__('Move selected orders to trash?'))
                        ->modalDescription(fn (): string => __('The selected orders will leave the active order list and remain available in Trash until they are permanently deleted. Returned and refunded orders cannot be moved to trash.')
                            .(app(CompanyContext::class)->company()?->reseller_module_enabled ? ' '.__('An order paid from a reseller\'s balance is cancelled first, so the money goes back to the reseller.') : ''))
                        ->modalSubmitActionLabel(__('Move to trash'))
                        ->successNotificationTitle(__('Selected orders moved to trash')),
                ]),
                Action::make('trash')
                    ->label(__('Trash'))
                    ->icon('heroicon-o-trash')
                    ->color('gray')
                    ->badge(fn (): ?string => ($count = self::trashedOrdersQuery()->count()) > 0 ? (string) $count : null)
                    ->authorize(fn (): bool => self::canManageTrash())
                    ->visible(fn (): bool => self::canManageTrash())
                    ->modalHeading(__('Trashed orders'))
                    ->modalIcon('heroicon-o-trash')
                    ->modalDescription(fn (): string => self::trashModalDescription())
                    ->modalWidth(Width::FiveExtraLarge)
                    // Deleting every trashed order is final, so it asks for their number first (owner request 2026-11-01).
                    ->schema(fn (): array => [
                        SchemaLivewire::make(OrderTrashTable::class)
                            ->key('orderTrashTable'),
                        ...TypeToConfirmDelete::countFields(),
                    ])
                    ->requiresConfirmation()
                    ->modalSubmitAction(fn (Action $action): Action => $action
                        ->label(__('Delete permanently'))
                        ->icon('heroicon-o-trash')
                        ->color('danger')
                        ->disabled(fn (): bool => self::trashedOrdersQuery()->doesntExist()))
                    ->modalCancelActionLabel(__('Close'))
                    ->action(fn (): int => self::permanentlyDeleteTrashedOrders()),
            ]);
    }

    /** The choices of the Date button. */
    public static function periodOptions(): array
    {
        return [
            'today' => __('Today'),
            'last_7_days' => __('Last 7 days'),
            'this_month' => __('This month'),
            'last_month' => __('Last month'),
        ];
    }

    /** Narrows orders to one of the periodOptions() by sale date; an unknown or empty value leaves the list alone. */
    public static function applyPeriod(Builder $query, ?string $period): Builder
    {
        $today = Carbon::today();

        return match ($period) {
            'today' => $query->whereDate('order_date', $today),
            'last_7_days' => $query->whereDate('order_date', '>=', $today->copy()->subDays(6)),
            'this_month' => $query->whereBetween('order_date', [$today->copy()->startOfMonth()->toDateString(), $today->copy()->endOfMonth()->toDateString()]),
            'last_month' => $query->whereBetween('order_date', [$today->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(), $today->copy()->subMonthNoOverflow()->endOfMonth()->toDateString()]),
            default => $query,
        };
    }

    /**
     * A pill above the list ("Delivery", "Source", "Date") that opens the choices of one filter. Picking one sets that
     * filter, exactly as the Filters menu does; "All" clears it. The pill names the choice while one is set.
     *
     * @param  array<string, string>  $options
     */
    /** @return Collection<int, Order>|null the orders $record looks like; one look for the whole page of the list */
    protected static function duplicatesOf(Order $record, ?object $livewire): ?Collection
    {
        return TableRowFacts::get('duplicate-orders', $record, $livewire, fn (Collection $orders): array => app(DuplicateOrderService::class)->othersOf($orders));
    }

    protected static function quickFilter(string $filter, string $label, array $options): ActionGroup
    {
        $current = fn ($livewire): ?string => filled($value = data_get($livewire->tableFilters, $filter.'.value')) ? (string) $value : null;

        $set = function ($livewire, ?string $value) use ($filter): void {
            $filters = $livewire->tableFilters ?? [];
            data_set($filters, $filter.'.value', $value);
            $livewire->tableFilters = $filters;
            $livewire->updatedTableFilters();
        };

        $actions = [
            Action::make('quick_'.$filter.'_all')
                ->label(__('All'))
                ->icon(fn ($livewire): ?string => $current($livewire) === null ? 'heroicon-m-check' : null)
                ->color('gray')
                ->action(fn ($livewire) => $set($livewire, null)),
        ];

        foreach ($options as $value => $optionLabel) {
            $actions[] = Action::make('quick_'.$filter.'_'.$value)
                ->label($optionLabel)
                ->icon(fn ($livewire): ?string => $current($livewire) === (string) $value ? 'heroicon-m-check' : null)
                ->color('gray')
                ->action(fn ($livewire) => $set($livewire, (string) $value));
        }

        return ActionGroup::make($actions)
            ->label(function ($livewire) use ($current, $label, $options): string {
                $chosen = $current($livewire);

                return $chosen !== null && isset($options[$chosen]) ? $label.': '.$options[$chosen] : $label;
            })
            ->icon('heroicon-m-chevron-down')
            ->iconPosition(IconPosition::After)
            ->button()
            ->color('gray')
            ->extraAttributes(['class' => 'zz-ol-quick']);
    }

    protected static function trashModalDescription(): string
    {
        $count = self::trashedOrdersQuery()->count();

        if ($count === 0) {
            return __('Orders moved to trash will appear here.');
        }

        return __('Permanently deleting all :count trashed order(s) cannot be undone.', ['count' => $count]);
    }

    protected static function permanentlyDeleteTrashedOrders(): int
    {
        $count = self::trashedOrdersQuery()->count();

        if ($count === 0) {
            Notification::make()
                ->title(__('Trash is already empty'))
                ->info()
                ->send();

            return 0;
        }

        DB::transaction(function (): void {
            self::trashedOrdersQuery()->eachById(
                fn (Order $order): bool => $order->forceDelete(),
            );
        });

        Notification::make()
            ->title(__(':count order(s) permanently deleted', ['count' => $count]))
            ->success()
            ->send();

        return $count;
    }

    protected static function trashedOrdersQuery(): Builder
    {
        // `All Companies` deliberately removes CompanyScope. A destructive
        // "delete all" must instead fail closed until one company is active.
        return Order::onlyTrashed()
            ->where('company_id', app(CompanyContext::class)->id() ?? 0);
    }

    protected static function canManageTrash(): bool
    {
        return (Auth::user()?->canDeleteSensitiveRecords() ?? false)
            && app(CompanyContext::class)->hasCompany();
    }

    /**
     * Bulk-safe couriers only — Steadfast and Manual need no extra input
     * beyond what Order/Customer already supply (see
     * SteadfastCourierClient's steadfastPayload()); Pathao/RedX/E-Courier
     * require structured per-order fields (city/zone/area IDs, delivery
     * area names, ...) that don't exist on the Order model and can't be
     * safely guessed for a batch of different recipients, so they're left
     * out of this list entirely rather than offered and then silently
     * skipped — "Book courier" on an individual order is where those
     * belong.
     */
    protected const BULK_SAFE_DRIVERS = [CourierProvider::DRIVER_STEADFAST, CourierProvider::DRIVER_MANUAL];

    /**
     * @return array<int, Component>
     */
    protected static function bulkBookingForm(): array
    {
        $companyId = app(CompanyContext::class)->id();

        return [
            Select::make('courier_provider_id')
                ->label(__('Courier'))
                ->options(fn (): array => self::providerOptions($companyId, self::BULK_SAFE_DRIVERS))
                ->default(function () use ($companyId): ?int {
                    $default = CourierProvider::defaultForCompany($companyId);

                    return $default && in_array($default->driver, self::BULK_SAFE_DRIVERS, true) ? $default->getKey() : null;
                })
                ->required()
                ->native(false)
                ->infoTip(__('Applies to every selected order. Pre-filled from the default courier — change it if this batch needs a different one. Pathao/RedX/E-Courier need per-order details and aren\'t offered here; use "Book courier" on an individual order for those.')),
        ];
    }

    /**
     * @param  array<int, string>  $drivers  restrict options to these driver keys, or null for all
     */
    protected static function providerOptions(?int $companyId, ?array $drivers = null): array
    {
        return CourierProvider::query()
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->when($drivers, fn ($query) => $query->whereIn('driver', $drivers))
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (CourierProvider $provider): array => [
                $provider->getKey() => $provider->name.' ('.(CourierProvider::DRIVERS[$provider->driver] ?? $provider->driver).')'.($provider->is_default ? ' — Default' : ''),
            ])
            ->all();
    }

    /**
     * Books every eligible order in $records through the one courier chosen
     * in the bulk popup ($data['courier_provider_id']) — restricted to
     * BULK_SAFE_DRIVERS by bulkBookingForm(), so every booking here is
     * either Steadfast or Manual.
     */
    protected static function bookCourierBulk(Collection $records, array $data): void
    {
        $provider = CourierProvider::query()->findOrFail($data['courier_provider_id']);

        $booked = 0;
        $skipped = [];
        $failures = [];

        foreach ($records as $record) {
            /** @var Order $record */
            // Each skipped order says why — it used to say "already booked"
            // for every reason, including orders that had never been booked.
            if (($blocker = self::courierBookingBlocker($record)) !== null) {
                $skipped[] = $record->order_number.': '.$blocker;

                continue;
            }

            try {
                match ($provider->driver) {
                    CourierProvider::DRIVER_STEADFAST => app(CourierService::class)->createSteadfastBooking($record, $provider),
                    default => app(CourierService::class)->createManualBooking($record, ['courier_provider_id' => $provider->getKey()]),
                };
                $booked++;
            } catch (ValidationException $exception) {
                // Nothing reaches the Status Logs when a booking is refused,
                // so say which order failed and why.
                $failures[] = CourierBookingFeedback::failureLine($exception, (string) $record->order_number);
            }
        }

        $notes = array_filter([
            $skipped !== [] ? __(':count skipped', ['count' => count($skipped)]) : null,
            $failures !== [] ? __(':count failed', ['count' => count($failures)]) : null,
        ]);

        $notification = Notification::make()
            ->title(__(':count order(s) booked', ['count' => $booked]))
            ->body($notes === [] ? null : new HtmlString(collect([implode('; ', $notes).'.', ...$skipped, ...$failures])->map(fn (string $line): string => e($line))->implode('<br>')));

        if ($skipped !== [] || $failures !== []) {
            $notification->persistent();
        }

        if ($booked === 0) {
            $notification->danger();
        } elseif ($notes !== []) {
            $notification->warning();
        } else {
            $notification->success();
        }

        $notification->send();
    }

    /**
     * Opens every selected order's invoice in one new tab (see
     * orders.print.bulk / orders/print-bulk.blade.php), which auto-triggers
     * the browser/OS print dialog once loaded — same one-click "print
     * preview" behaviour as the row-level "print" action, just for a whole
     * batch at once.
     *
     * $livewire->js() rather than ->url() on the action itself: a bulk
     * action's trigger link is rendered once and doesn't re-evaluate as
     * checkboxes are (de)selected client-side, so a static ->url() closure
     * would keep opening the print view with whatever selection existed at
     * the table's last full render — often empty. Routing through
     * ->action() means $records always reflects the live selection (same
     * as every other bulk action here), and the URL is only computed —
     * then opened — once we actually have it.
     */
    protected static function printInvoicesBulk(Collection $records, mixed $livewire): void
    {
        if ($records->isEmpty()) {
            return;
        }

        $url = route('orders.print.bulk', [
            'orders' => $records->pluck('id')->implode(','),
        ]);

        $livewire->js('window.open('.json_encode($url).', "_blank")');
    }

    /**
     * Single unified booking form for the per-order "Book courier" action.
     * One `courier_provider_id` Select (default: the order's own assigned
     * courier, falling back to the company's default) drives which
     * driver-specific field group is visible via `->live()` + `Get` — the
     * common fields cover Manual bookings outright, and the reason this
     * isn't also how the bulk action works is that the bulk popup can't
     * collect different per-order details for a batch of different
     * recipients (see BULK_SAFE_DRIVERS).
     *
     * Field names are prefixed per driver (`sf_`/`ph_`/`rx_`/`ec_`) because
     * three field names genuinely collide across drivers with different
     * meanings — `recipient_city` (Pathao: numeric city ID; E-Courier:
     * plain city name), `recipient_area` (Pathao: numeric area ID;
     * E-Courier: plain area name), and `delivery_type` (Steadfast:
     * home/point; Pathao: normal/on-demand) — two Filament components can't
     * safely share one state path in the same schema. `bookingPayloadFor()`
     * strips the prefix back off before calling the matching
     * `CourierService::create*Booking()`, whose signatures are unchanged.
     *
     * @return array<int, Component>
     */
    protected static function unifiedBookingForm(Order $record): array
    {
        $record->loadMissing('customer', 'courierProvider');
        $companyId = app(CompanyContext::class)->id();

        $providers = CourierProvider::query()
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->get()
            ->keyBy('id');

        $driverOf = fn (Get $get): ?string => $providers->get((int) $get('courier_provider_id'))?->driver;

        return [
            // Every field with a default below is prefilled by the action's
            // ->fillForm() (CourierService::bookingFormDefaults()) — the one
            // place recipient / COD / driver defaults are defined. Filament
            // skips component ->default() once a ->fillForm() payload is set,
            // so new defaultable fields must be added there too.
            Select::make('courier_provider_id')
                ->label(__('Courier'))
                ->options(fn (): array => self::providerOptions($companyId))
                ->required()
                ->live()
                ->native(false)
                ->infoTip(__('Defaults to this order\'s assigned courier (or the company default) — change it here if this order needs a different one.')),

            Placeholder::make('risk_notice')
                ->label(__('Customer Risk Check'))
                ->content(function () use ($record): string {
                    $profile = app(CustomerRiskService::class)->evaluateCustomer($record->customer, $record);

                    return "{$profile->risk_score}/100 — ".(Lang::map(CustomerRiskProfile::LEVELS)[$profile->risk_level] ?? $profile->risk_level);
                }),
            TextInput::make('tracking_id')
                ->label(__('Tracking ID'))
                ->infoTip(__('Leave blank to auto-generate a manual tracking ID.'))
                ->maxLength(255),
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
                ->helperText(fn (): string => app(CourierService::class)->codHelperText($record)),
            TextInput::make('total_lot')
                ->label(__('Total lot'))
                ->infoTip(__('How many separate cartons or packets the courier picks up for this order, not the number of pieces inside. Normally 1.'))
                ->numeric()
                ->integer()
                ->minValue(1)
                ->maxValue(100),
            Textarea::make('note')->label(__('Note'))
                ->rows(2),

            // Steadfast-only
            TextInput::make('sf_alternative_phone')
                ->label(__('Alternative Phone'))
                ->tel()
                ->maxLength(255)
                ->visible(fn (Get $get): bool => $driverOf($get) === CourierProvider::DRIVER_STEADFAST),
            TextInput::make('sf_recipient_email')
                ->label(__('Recipient Email'))
                ->email()
                ->maxLength(255)
                ->visible(fn (Get $get): bool => $driverOf($get) === CourierProvider::DRIVER_STEADFAST),
            TextInput::make('sf_item_description')
                ->label(__('Item Description'))
                ->maxLength(255)
                ->visible(fn (Get $get): bool => $driverOf($get) === CourierProvider::DRIVER_STEADFAST),
            Select::make('sf_delivery_type')
                ->label(__('Delivery Type'))
                ->options([0 => 'Home Delivery', 1 => 'Point Delivery / Hub Pickup'])
                ->native(false)
                ->visible(fn (Get $get): bool => $driverOf($get) === CourierProvider::DRIVER_STEADFAST),

            // Pathao-only
            TextInput::make('ph_store_id')
                ->label(__('Store ID'))
                ->numeric()
                ->infoTip(__('Leave blank to use the provider default store.'))
                ->visible(fn (Get $get): bool => $driverOf($get) === CourierProvider::DRIVER_PATHAO),
            TextInput::make('ph_recipient_city')
                ->label(__('City ID'))
                ->numeric()
                ->infoTip(__('Pathao city/zone/area IDs from the merchant panel or API city list.'))
                ->visible(fn (Get $get): bool => $driverOf($get) === CourierProvider::DRIVER_PATHAO),
            TextInput::make('ph_recipient_zone')
                ->label(__('Zone ID'))
                ->numeric()
                ->visible(fn (Get $get): bool => $driverOf($get) === CourierProvider::DRIVER_PATHAO),
            TextInput::make('ph_recipient_area')
                ->label(__('Area ID'))
                ->numeric()
                ->visible(fn (Get $get): bool => $driverOf($get) === CourierProvider::DRIVER_PATHAO),
            Select::make('ph_delivery_type')
                ->label(__('Delivery Type'))
                ->options([48 => 'Normal Delivery', 12 => 'On-Demand Delivery'])
                ->native(false)
                ->visible(fn (Get $get): bool => $driverOf($get) === CourierProvider::DRIVER_PATHAO),
            TextInput::make('ph_item_weight')
                ->label(__('Weight (kg)'))
                ->numeric()
                ->minValue(0.1)
                ->visible(fn (Get $get): bool => $driverOf($get) === CourierProvider::DRIVER_PATHAO),

            // RedX-only
            TextInput::make('rx_delivery_area')
                ->label(__('Delivery Area Name'))
                ->infoTip(__('RedX area name, e.g. from the RedX areas list.'))
                ->required(fn (Get $get): bool => $driverOf($get) === CourierProvider::DRIVER_REDX)
                ->visible(fn (Get $get): bool => $driverOf($get) === CourierProvider::DRIVER_REDX),
            TextInput::make('rx_delivery_area_id')
                ->label(__('Delivery Area ID'))
                ->numeric()
                ->required(fn (Get $get): bool => $driverOf($get) === CourierProvider::DRIVER_REDX)
                ->visible(fn (Get $get): bool => $driverOf($get) === CourierProvider::DRIVER_REDX),
            TextInput::make('rx_parcel_weight')
                ->label(__('Weight (grams)'))
                ->numeric()
                ->minValue(1)
                ->visible(fn (Get $get): bool => $driverOf($get) === CourierProvider::DRIVER_REDX),

            // E-Courier-only
            TextInput::make('ec_recipient_city')
                ->label(__('City'))
                ->required(fn (Get $get): bool => $driverOf($get) === CourierProvider::DRIVER_ECOURIER)
                ->visible(fn (Get $get): bool => $driverOf($get) === CourierProvider::DRIVER_ECOURIER),
            TextInput::make('ec_recipient_thana')
                ->label(__('Thana'))
                ->required(fn (Get $get): bool => $driverOf($get) === CourierProvider::DRIVER_ECOURIER)
                ->visible(fn (Get $get): bool => $driverOf($get) === CourierProvider::DRIVER_ECOURIER),
            TextInput::make('ec_recipient_zip')
                ->label(__('Post Code'))
                ->required(fn (Get $get): bool => $driverOf($get) === CourierProvider::DRIVER_ECOURIER)
                ->visible(fn (Get $get): bool => $driverOf($get) === CourierProvider::DRIVER_ECOURIER),
            TextInput::make('ec_recipient_area')
                ->label(__('Area'))
                ->visible(fn (Get $get): bool => $driverOf($get) === CourierProvider::DRIVER_ECOURIER),
            TextInput::make('ec_package_code')
                ->label(__('Package Code'))
                ->infoTip(__('Leave blank to use the provider default package.'))
                ->visible(fn (Get $get): bool => $driverOf($get) === CourierProvider::DRIVER_ECOURIER),
        ];
    }

    /**
     * Strips the unifiedBookingForm() driver prefix back off and rebuilds
     * the flat `$data` shape each `CourierService::create*Booking()` method
     * already expects, so none of those methods needed to change.
     */
    protected static function bookingPayloadFor(CourierProvider $provider, array $data): array
    {
        $common = [
            'courier_provider_id' => $provider->getKey(),
            'tracking_id' => $data['tracking_id'] ?? null,
            'recipient_name' => $data['recipient_name'] ?? null,
            'recipient_phone' => $data['recipient_phone'] ?? null,
            'recipient_address' => $data['recipient_address'] ?? null,
            'cod_amount' => $data['cod_amount'] ?? null,
            'note' => $data['note'] ?? null,
            'total_lot' => $data['total_lot'] ?? null,
        ];

        return match ($provider->driver) {
            CourierProvider::DRIVER_STEADFAST => [
                ...$common,
                'alternative_phone' => $data['sf_alternative_phone'] ?? null,
                'recipient_email' => $data['sf_recipient_email'] ?? null,
                'item_description' => $data['sf_item_description'] ?? null,
                'delivery_type' => $data['sf_delivery_type'] ?? 0,
            ],
            CourierProvider::DRIVER_PATHAO => [
                ...$common,
                'store_id' => $data['ph_store_id'] ?? null,
                'recipient_city' => $data['ph_recipient_city'] ?? null,
                'recipient_zone' => $data['ph_recipient_zone'] ?? null,
                'recipient_area' => $data['ph_recipient_area'] ?? null,
                'delivery_type' => $data['ph_delivery_type'] ?? 48,
                // Empty = each order's own weight (CourierService falls back to the order's products).
                'item_weight' => filled($data['ph_item_weight'] ?? null) ? $data['ph_item_weight'] : null,
            ],
            CourierProvider::DRIVER_REDX => [
                ...$common,
                'delivery_area' => $data['rx_delivery_area'] ?? null,
                'delivery_area_id' => $data['rx_delivery_area_id'] ?? null,
                'parcel_weight' => filled($data['rx_parcel_weight'] ?? null) ? $data['rx_parcel_weight'] : null,
            ],
            CourierProvider::DRIVER_ECOURIER => [
                ...$common,
                'recipient_city' => $data['ec_recipient_city'] ?? null,
                'recipient_thana' => $data['ec_recipient_thana'] ?? null,
                'recipient_zip' => $data['ec_recipient_zip'] ?? null,
                'recipient_area' => $data['ec_recipient_area'] ?? null,
                'package_code' => $data['ec_package_code'] ?? null,
            ],
            default => $common, // Manual
        };
    }

    /** Under the customer's name: phone, call / WhatsApp shortcuts and a high-risk warning. */
    protected static function customerSubline(Order $record): ?HtmlString
    {
        $phone = $record->customer?->phone;
        $address = $record->deliveryAddress();
        $level = $record->latestFraudCheck?->risk_level;
        $highRisk = in_array($level, ['high', 'blacklisted'], true);

        if (blank($phone) && blank($address) && ! $highRisk) {
            return null;
        }

        return new HtmlString(view('filament.orders.list-customer', [
            'phone' => $phone,
            'address' => filled($address) ? trim((string) $address) : null,
            'telUrl' => PhoneLinks::telUrl($phone),
            'whatsappUrl' => PhoneLinks::whatsappUrl($phone),
            'highRisk' => $highRisk,
        ])->render());
    }

    /** The phone card's status row: order status, courier status, then the courier with its parcel ID and link. */
    protected static function phoneStatusRow(Order $record): HtmlString
    {
        $courier = $record->usesCourier() ? OrderListData::courierLine($record) : null;

        return new HtmlString(view('filament.orders.list-phone-row', [
            'statusColor' => OrderListData::statusColor($record->status),
            'statusLabel' => __(Lang::map(Order::STATUSES)[$record->status] ?? str($record->status)->headline()->toString()),
            'deliveryColor' => OrderListData::deliveryColor($record->delivery_status),
            'deliveryLabel' => OrderListData::deliveryLabel($record),
            'usesCourier' => $record->usesCourier(),
            'methodLabel' => $record->deliveryMethodLabel(),
            'courier' => $courier,
            'url' => $courier ? self::trackingUrl($record) : null,
        ])->render());
    }

    /** The courier's own page for this parcel, or null when the courier has none. */
    protected static function trackingUrl(Order $record): ?string
    {
        $booking = $record->latestCourierBooking;

        if (! $booking?->provider) {
            return null;
        }

        try {
            return app(CourierManager::class)->adapter($booking->provider)->trackingUrl($booking);
        } catch (\Throwable) {
            return null;
        }
    }

    protected static function canBookCourier(Order $record): bool
    {
        return self::courierBookingBlocker($record) === null;
    }

    /** Why this order cannot be booked from here, or null when it can (see Order::courierBookingBlocker()). */
    protected static function courierBookingBlocker(Order $record): ?string
    {
        $context = app(CompanyContext::class);

        // Couriers belong to a company: book from inside the order's own company.
        if (! $context->hasCompany() || (int) $context->id() !== (int) $record->company_id) {
            return __('Switch to the order\'s company to book its courier.');
        }

        return $record->courierBookingBlocker();
    }
}
