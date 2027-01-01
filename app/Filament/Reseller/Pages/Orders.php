<?php

namespace App\Filament\Reseller\Pages;

use App\Filament\Reseller\Concerns\LoadsMoreRecords;
use App\Filament\Reseller\Support\TransactionIdHint;
use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderExtraShipment;
use App\Services\CompanyStorageService;
use App\Services\CourierManager;
use App\Services\DuplicateOrderService;
use App\Services\ExternalCourierFraudService;
use App\Services\OrderExtraShipmentService;
use App\Services\ResellerCommissionService;
use App\Services\ResellerOrderImportService;
use App\Services\ResellerOwnCourierService;
use App\Support\BanglaDigits;
use App\Support\CompanyMedia;
use App\Support\CsvSafe;
use App\Support\FraudCheckReport;
use App\Support\InfoTip;
use App\Support\MoneyFormatter;
use App\Support\TableRowFacts;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reseller portal Phase 3 (13_RESELLER_PORTAL_PLAN.md §3 row 2): every order
 * credited to this reseller (Customer::resellerOrders()), read-only. The
 * owner confirmed full buyer info (name, phone, address) is shown here --
 * not masked -- so this page reads straight off Order::customer, same as
 * the admin's own order list.
 */
class Orders extends Page implements HasTable
{
    use InteractsWithTable;
    use LoadsMoreRecords;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected string $view = 'filament.reseller.pages.orders';

    protected static ?int $navigationSort = 3;

    /** The chip next to the stages that shows the orders which look like each other. */
    public const CHIP_DUPLICATES = 'duplicates';

    /** Set by the dashboard's order pipeline (/portal/orders?stage=shipping). */
    #[Url]
    public ?string $stage = null;

    /** Set when clicking a recent order on the dashboard (/portal/orders?search=ORD-123). */
    #[Url]
    public ?string $search = null;

    public static function getNavigationLabel(): string
    {
        return __('Orders');
    }

    public static function canAccess(array $parameters = []): bool
    {
        // Phase 3: the owner, or an active staff login of an approved
        // reseller (orders are the staff member's whole job).
        $user = Filament::auth()->user();

        return $user instanceof Customer && $user->actingReseller() !== null;
    }

    /** Signed in as staff rather than the owner (money stays hidden). */
    public function isStaff(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof Customer && $user->isResellerStaff();
    }

    public function getTitle(): string
    {
        return __('Orders');
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('createOrder')
                ->label(__('Create order'))
                ->icon(Heroicon::OutlinedPlus)
                ->extraAttributes(['data-header-pinned' => true])
                ->url(CreateOrder::getUrl()),
            $this->importOrdersAction(),

            Action::make('exportCsv')
                ->visible(fn (): bool => ! $this->isStaff())
                ->label(__('Export CSV'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->exportCsv()),
        ];
    }

    /**
     * The orders the table currently shows (stage, date range and search
     * applied), as CSV (Phase 1). The query starts from this reseller's
     * own orders only, and no cost/base-price column ever leaves here.
     */
    public function exportCsv(): StreamedResponse
    {
        // The CSV carries profit, so it stays owner-only for staff.
        abort_unless(! $this->isStaff() && static::canAccess(), 403);

        $query = $this->getFilteredSortedTableQuery()
            ->with(['customer', 'items.product', 'resellerCommission'])
            ->limit(5000);

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [__('Order'), __('Date'), __('Customer'), __('Phone'), __('Address'), __('Items'), __('Sale amount'), __('Status'), __('Parcel ID'), __('My profit')]);

            $query->chunk(200, function ($orders) use ($out): void {
                foreach ($orders as $order) {
                    fputcsv($out, CsvSafe::row([
                        $order->order_number,
                        $order->order_date?->toDateString(),
                        $order->deliveryName(),
                        $order->customer?->phone,
                        $order->deliveryAddress(),
                        $order->items->map(fn ($item): string => trim(($item->product?->name ?? '').' x'.$item->quantity))->implode('; '),
                        $order->buyerTotal(),
                        $order->status,
                        $order->reseller_parcel_id,
                        $order->resellerCommission?->amount,
                    ]));
                }
            });

            fclose($out);
        }, 'my-orders-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Many cash-on-delivery orders from one CSV file; every row is checked as on the Create order page. */
    protected function importOrdersAction(): Action
    {
        return Action::make('importOrders')
            ->label(__('Upload orders (CSV)'))
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->color('gray')
            ->modalHeading(InfoTip::heading('Upload orders (CSV)', __('Download the template, write one product per row and upload it. Rows with the same phone number make one order. SKU is the code shown under the product name. Leave price empty to use your store price. These are cash-on-delivery orders delivered by the store. If any row is wrong, nothing is created and you are told which rows to fix.')))
            ->modalSubmitActionLabel(__('Create orders'))
            ->schema([
                FileUpload::make('file')
                    ->label(__('CSV file'))
                    ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'text/x-csv', 'application/vnd.ms-excel'])
                    ->maxSize(256)
                    ->storeFiles(false)
                    ->required(),
            ])
            ->extraModalFooterActions([
                Action::make('orderTemplate')
                    ->label(__('Download template'))
                    ->color('gray')
                    ->action(fn () => response()->streamDownload(
                        fn () => print (app(ResellerOrderImportService::class)->template()),
                        'orders-template.csv',
                        ['Content-Type' => 'text/csv; charset=UTF-8'],
                    )),
            ])
            ->action(function (array $data, Action $action): void {
                $file = Arr::first(Arr::wrap($data['file'] ?? null));
                abort_unless($file instanceof TemporaryUploadedFile, 422);

                try {
                    $count = app(ResellerOrderImportService::class)->import($this->reseller(), (string) $file->get());
                } catch (ValidationException $exception) {
                    $problems = collect($exception->errors())->flatten();
                    Notification::make()
                        ->title(__('No order was created'))
                        ->body(new HtmlString($problems->take(10)->map(fn (string $line): string => e($line))->implode('<br>')
                            .($problems->count() > 10 ? '<br>…' : '')))
                        ->danger()
                        ->persistent()
                        ->send();
                    $action->halt();
                }

                Notification::make()->title(__(':count orders created', ['count' => BanglaDigits::number($count)]))->success()->send();
                $this->resetTable();
            });
    }

    public function reseller(): Customer
    {
        /** @var Customer $customer */
        $customer = Filament::auth()->user();

        // Phase 3: staff work on their owner's orders only.
        return $customer->actingReseller() ?? $customer;
    }

    /** The stage filter from the URL, or null when it is missing or not a real stage. */
    public function activeStage(): ?string
    {
        return array_key_exists((string) $this->stage, Order::WORKFLOW_STAGES) ? $this->stage : null;
    }

    /** The "Possible duplicates" chip is on. */
    public function showsDuplicates(): bool
    {
        return $this->stage === self::CHIP_DUPLICATES;
    }

    /** @return list<int> this reseller's own orders that look like each other */
    protected function duplicateOrderIds(): array
    {
        return app(DuplicateOrderService::class)->ids((int) $this->reseller()->company_id, (int) $this->reseller()->getKey());
    }

    /** @return Collection<int, Order>|null the own orders $record looks like; one look for the whole page of the list */
    public function duplicatesOf(Order $record): ?Collection
    {
        return TableRowFacts::get('duplicate-orders', $record, $this, fn (Collection $orders): array => app(DuplicateOrderService::class)->othersOf($orders, (int) $this->reseller()->getKey()));
    }

    public function activeStageLabel(): ?string
    {
        $stage = $this->activeStage();

        return $stage === null ? null : __(Order::WORKFLOW_STAGES[$stage]);
    }

    public function clearStage(): void
    {
        $this->setStage(null);
    }

    public function clearSearch(): void
    {
        $this->search = null;
        $this->resetPage();
    }

    /** The stage chips above the list: null shows every order. */
    public function setStage(?string $stage): void
    {
        $this->stage = $stage;
        $this->resetPage();
    }

    /**
     * Orders per stage for the chips (`all` is every order). Counted from the
     * status pairs, the same way as the dashboard's pipeline.
     *
     * @return array<string, int>
     */
    public function stageCounts(): array
    {
        $counts = ['all' => 0] + array_fill_keys(array_keys(Order::WORKFLOW_STAGES), 0);

        $this->reseller()->resellerOrders()->toBase()
            ->selectRaw('status, delivery_status, count(*) as total')
            ->groupBy('status', 'delivery_status')
            ->get()
            ->each(function (object $row) use (&$counts): void {
                $stage = (new Order)->forceFill(['status' => $row->status, 'delivery_status' => $row->delivery_status])->workflowStage();

                $counts['all'] += (int) $row->total;

                if (array_key_exists($stage, $counts)) {
                    $counts[$stage] += (int) $row->total;
                }
            });

        return $counts;
    }

    /**
     * The chips to show: the four open stages, completed and cancelled always,
     * the other closed stages (delivered, returned, refunded) only while an order is in them.
     *
     * @return array<string, array{label: string, count: int}>
     */
    public function stageChips(): array
    {
        $counts = $this->stageCounts();
        $chips = ['all' => ['label' => __('All'), 'count' => $counts['all']]];
        $duplicates = count($this->duplicateOrderIds());

        // Only while there is something to look at (owner request 2026-12-25).
        if ($duplicates > 0 || $this->showsDuplicates()) {
            $chips[self::CHIP_DUPLICATES] = ['label' => __('Possible duplicates'), 'count' => $duplicates, 'tone' => 'danger'];
        }

        foreach (Order::WORKFLOW_STAGES as $stage => $label) {
            $always = in_array($stage, [Order::STAGE_CONFIRMED, Order::STAGE_PROCESSING, Order::STAGE_SHIPPING, Order::STAGE_COMPLETED, Order::STAGE_CANCELLED], true);

            if ($always || $counts[$stage] > 0 || $this->activeStage() === $stage) {
                $chips[$stage] = ['label' => __($label), 'count' => $counts[$stage]];
            }
        }

        return $chips;
    }

    /** Four figures for the large-screen strip above the table. @return array{all: int, shipping: int, completed: int, pending_profit: float} */
    public function summaryFigures(): array
    {
        $counts = $this->stageCounts();

        return [
            'all' => $counts['all'],
            'shipping' => $counts[Order::STAGE_SHIPPING],
            'completed' => $counts[Order::STAGE_COMPLETED],
            'pending_profit' => $this->isStaff() ? 0.0 : app(ResellerCommissionService::class)->balances($this->reseller())['pending'],
        ];
    }

    /**
     * Courier name, parcel/tracking ID and (when the store's courier has a tracking link) the link, for the detail sheet.
     * A store-delivered order reads the store's booking; an own-courier order the reseller's own entries.
     *
     * @return array{name: ?string, parcel: ?string, url: ?string}|null
     */
    public static function courierFor(Order $order): ?array
    {
        if ($order->reseller_own_courier) {
            return filled($order->reseller_courier_name) || filled($order->reseller_parcel_id)
                ? ['name' => $order->reseller_courier_name ?: null, 'parcel' => $order->reseller_parcel_id ?: null, 'url' => null]
                : null;
        }

        $booking = $order->latestCourierBooking;

        if (! $booking || in_array($booking->status, [CourierBooking::STATUS_CANCELLED, CourierBooking::STATUS_FAILED], true)) {
            return null;
        }

        $url = null;

        if ($booking->provider && filled($booking->tracking_id)) {
            try {
                $url = app(CourierManager::class)->adapter($booking->provider)->trackingUrl($booking);
            } catch (\Throwable) {
                $url = null;
            }
        }

        return [
            'name' => $booking->provider?->name,
            'parcel' => $booking->tracking_id ?: null,
            'url' => filled($url) && preg_match('#^https?://#i', (string) $url) ? (string) $url : null,
        ];
    }

    public function table(Table $table): Table
    {
        $currency = $this->reseller()->company?->currency ?: 'BDT';

        return $table
            ->extraAttributes(['class' => 'rp-card-table'])
            ->recordClasses(fn (Order $record): ?string => $this->duplicatesOf($record) === null ? null : 'rp-dup')
            // The stage chips sit in the table's own header, so on a large screen they share its card.
            ->header(fn (): View => view('filament.reseller.partials.chips', [
                'chips' => $this->stageChips(),
                'active' => $this->showsDuplicates() ? self::CHIP_DUPLICATES : ($this->activeStage() ?? 'all'),
                'method' => 'setStage',
                'nullKey' => 'all',
                'label' => __('Order stage'),
                'attr' => 'data-order-stage-chips',
                'itemAttr' => 'data-stage-chip',
            ]))
            ->query(fn (): Builder => $this->reseller()->resellerOrders()->getQuery()
                ->with(['customer', 'resellerCommission', 'resellerAdvancePayments', 'latestCourierBooking.provider'])
                ->withCount('items')
                ->when($this->activeStage(), fn (Builder $query, string $stage): Builder => $query->inWorkflowStage($stage))
                ->when($this->showsDuplicates(), fn (Builder $query): Builder => $query->whereKey($this->duplicateOrderIds()))
                ->when(filled(trim((string) $this->search)), function (Builder $query): Builder {
                    $term = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim((string) $this->search));

                    return $query->where('order_number', 'like', '%'.$term.'%');
                }))
            ->columns([
                // Phone: one card per order (the other columns show from the md breakpoint up).
                ViewColumn::make('card')
                    ->label('')
                    ->view('filament.reseller.columns.order-card')
                    ->viewData(['currency' => $currency])
                    ->hiddenFrom('md'),

                // Phone: the parcel ID sits left of the buttons, on the card's last line.
                ViewColumn::make('card_parcel')
                    ->label('')
                    ->view('filament.reseller.columns.order-card-parcel')
                    ->hiddenFrom('md'),

                TextColumn::make('order_number')
                    ->visibleFrom('md')
                    ->label(__('Order'))
                    ->formatStateUsing(fn (string $state): string => '#'.$state)
                    ->weight(FontWeight::SemiBold)
                    // info-tip:keep (live mark: the reseller's own order this one looks like)
                    ->description(fn (Order $record): ?HtmlString => ($mark = DuplicateOrderService::mark($this->duplicatesOf($record), 'rp-dup-chip')) === '' ? null : new HtmlString($mark))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('order_date')
                    ->visibleFrom('md')
                    ->label(__('Date'))
                    ->formatStateUsing(fn ($state): ?string => $state ? BanglaDigits::formatDate(Carbon::parse($state), 'j M') : null)
                    ->sortable(),

                TextColumn::make('customer.name')
                    ->visibleFrom('md')
                    ->label(__('Customer'))
                    ->state(fn (Order $record): ?string => $record->deliveryName()),

                TextColumn::make('customer.phone')
                    ->visibleFrom('md')
                    ->label(__('Phone')),

                // Courier success rate, cache-only: rendering the list never
                // calls a courier (Phase 1). "Check fraud" fills the cache.
                TextColumn::make('fraud_score')
                    ->visibleFrom('md')
                    ->label(__('Fraud score'))
                    ->badge()
                    ->state(function (Order $record): string {
                        $phone = (string) ($record->customer?->phone ?? '');
                        $cached = app(ExternalCourierFraudService::class)->cachedByPhone($phone, (int) $record->company_id);
                        $ratio = $cached['overall_success_ratio'] ?? null;

                        if ($ratio === null) {
                            return '—';
                        }

                        $verdict = (new FraudCheckReport($cached, $phone, (int) $record->company_id))->verdict();

                        return rtrim(rtrim(number_format((float) $ratio, 2), '0'), '.').'% · '.$verdict['label'];
                    })
                    ->color(function (Order $record): string {
                        $phone = (string) ($record->customer?->phone ?? '');
                        $cached = app(ExternalCourierFraudService::class)->cachedByPhone($phone, (int) $record->company_id);

                        if (($cached['overall_success_ratio'] ?? null) === null) {
                            return 'gray';
                        }

                        return (new FraudCheckReport($cached, $phone, (int) $record->company_id))->verdict()['key'] === 'risky' ? 'danger' : 'success';
                    }),

                // The buyer's address stays on the table's data (the detail sheet shows it) but not as a column on the boards.
                TextColumn::make('customer.address')
                    ->label(__('Address'))
                    ->state(fn (Order $record): ?string => $record->deliveryAddress())
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('items_count')
                    ->visibleFrom('md')
                    ->label(__('Items'))
                    ->counts('items')
                    ->alignEnd(),

                TextColumn::make('total_amount')
                    ->visibleFrom('md')
                    ->label(__('Sale amount'))
                    ->alignEnd()
                    // Own courier: the reseller's own sale (their retail prices), not what they pay the store.
                    ->state(fn (Order $record): string => MoneyFormatter::screenCurrency($record->buyerTotal(), $currency)),

                ViewColumn::make('workflow_stage')
                    ->visibleFrom('md')
                    ->label(__('Status'))
                    ->view('filament.reseller.columns.order-status'),

                // Parcel ID with a button that copies the tracking link (own courier: the reseller's parcel ID, no link).
                ViewColumn::make('reseller_parcel_id')
                    ->visibleFrom('md')
                    ->label(__('Parcel ID'))
                    ->view('filament.reseller.columns.order-parcel')
                    ->searchable(),

                ViewColumn::make('commission')
                    ->visible(fn (): bool => ! $this->isStaff())
                    ->visibleFrom('md')
                    ->label(__('My profit'))
                    ->alignEnd()
                    ->view('filament.reseller.columns.order-profit')
                    ->viewData(['currency' => $currency]),
            ])
            ->filters([
                Filter::make('order_date')
                    ->label(__('Date range'))
                    ->schema([
                        DatePicker::make('from')->label(__('From')),
                        DatePicker::make('until')->label(__('Until')),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, string $date): Builder => $q->whereDate('order_date', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, string $date): Builder => $q->whereDate('order_date', '<=', $date))),
            ])
            ->recordActions([
                // Any delivery method, until the courier is booked (an own-courier order: until the parcel is packed) -- owner rule, 2026-11-08.
                Action::make('edit')
                    ->label(__('Change'))
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->button()
                    ->color('gray')
                    ->size(Size::Small)
                    ->visible(fn (Order $record): bool => app(ResellerOwnCourierService::class)->canEdit($record))
                    ->url(fn (Order $record): string => EditOrder::getUrl(['record' => $record->getKey()])),

                // An online payment that was started and not finished: back to the gateway's page.
                Action::make('payOnline')
                    ->label(__('Pay now'))
                    ->icon(Heroicon::OutlinedCreditCard)
                    ->button()
                    ->size(Size::Small)
                    ->color('success')
                    ->visible(fn (Order $record): bool => $record->isResellerPrepaid()
                        && $record->status !== Order::STATUS_CANCELLED
                        && (app(ResellerOwnCourierService::class)->pendingOnlinePayment($record)?->payload['payment_url'] ?? null) !== null)
                    ->url(fn (Order $record): ?string => app(ResellerOwnCourierService::class)->pendingOnlinePayment($record)?->payload['payment_url'] ?? null),

                Action::make('resendPayment')
                    ->label(__('Send payment again'))
                    ->icon(Heroicon::OutlinedBanknotes)
                    ->button()
                    ->size(Size::Small)
                    ->color('warning')
                    ->visible(fn (Order $record): bool => $record->isResellerPrepaid()
                        && in_array(app(ResellerOwnCourierService::class)->paymentState($record), ['rejected', 'short', 'paying'], true)
                        && $record->status !== Order::STATUS_CANCELLED)
                    ->modalDescription(fn (Order $record): string => __('Send :amount and enter the payment details, or pay online.', [
                        'amount' => MoneyFormatter::screenCurrency(app(ResellerOwnCourierService::class)->outstandingAmount($record), $currency),
                    ]))
                    ->modalSubmitActionLabel(__('Send'))
                    ->schema(fn (Order $record): array => [
                        Select::make('payment_method_id')
                            ->label(__('Paid to'))
                            ->options(app(ResellerOwnCourierService::class)->paymentOptions($this->reseller()->company))
                            ->required()
                            ->live(),
                        TextInput::make('sender')
                            ->label(__('Paid from (number or account)'))
                            ->required()
                            ->visible(fn (Get $get): bool => $get('payment_method_id') !== ResellerOwnCourierService::ONLINE)
                            ->maxLength(40),
                        TransactionIdHint::on(TextInput::make('transaction_id'), $this->reseller(), $record)
                            ->label(__('Transaction ID'))
                            ->required()
                            ->visible(fn (Get $get): bool => $get('payment_method_id') !== ResellerOwnCourierService::ONLINE)
                            ->maxLength(100),
                        CreateOrder::amountSentField(fn (): float => app(ResellerOwnCourierService::class)->outstandingAmount($record), $currency)
                            ->visible(fn (Get $get): bool => $get('payment_method_id') !== ResellerOwnCourierService::ONLINE),
                    ])
                    ->action(function (Order $record, array $data, Action $action): void {
                        abort_unless((int) $record->reseller_customer_id === (int) $this->reseller()->getKey(), 403);

                        $payment = app(ResellerOwnCourierService::class)->submitPayment($record, $data, 'mountedActions.0.data.');

                        // Paying online: on to the gateway's page.
                        if ($payment->payload['payment_url'] ?? null) {
                            $action->redirect($payment->payload['payment_url']);

                            return;
                        }

                        Notification::make()->title(__('Payment sent. The store will check it.'))->success()->send();
                    }),

                // Something the reseller sends to the customer afterwards -- a missing item, a bag, a gift -- with proof
                // (owner request 2026-11-15). Only on orders the reseller sends themselves.
                Action::make('extraShipment')
                    ->label(__('Extra shipment'))
                    ->icon(Heroicon::OutlinedGiftTop)
                    ->button()
                    ->color('gray')
                    ->size(Size::Small)
                    ->visible(fn (Order $record): bool => $record->isResellerPrepaid() && $record->status !== Order::STATUS_CANCELLED)
                    ->modalHeading(fn (Order $record): string => __('Extra shipment').' · #'.$record->order_number)
                    ->modalWidth('2xl')
                    ->schema(fn (): array => $this->extraShipmentFields())
                    ->modalSubmitActionLabel(__('Add'))
                    ->action(function (Order $record, array $data): void {
                        try {
                            app(OrderExtraShipmentService::class)->record($record, $data, null, $this->reseller());
                        } catch (ValidationException $exception) {
                            Notification::make()->danger()->title(__('Could not save'))->body(collect($exception->errors())->flatten()->implode(' '))->send();

                            return;
                        }

                        Notification::make()->success()->title(__('Extra shipment recorded'))->send();
                    }),

                // Change a record until the order is delivered (owner rule 2026-11-15).
                Action::make('editExtraShipment')
                    ->label(__('Change extra shipment'))
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->button()
                    ->color('gray')
                    ->size(Size::Small)
                    ->visible(fn (Order $record): bool => $this->editableShipments($record)->isNotEmpty())
                    ->modalHeading(fn (Order $record): string => __('Change extra shipment').' · #'.$record->order_number)
                    ->modalWidth('2xl')
                    ->schema(fn (Order $record): array => [
                        Select::make('shipment_id')
                            ->label(__('Which one?'))
                            ->options(fn (): array => $this->editableShipments($record)->mapWithKeys(fn (OrderExtraShipment $shipment): array => [$shipment->getKey() => $shipment->sent_on?->localFormat('d M').' · '.$shipment->itemsText()])->all())
                            ->required()
                            ->native(false)
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set) use ($record): void {
                                $shipment = $this->editableShipments($record)->firstWhere('id', (int) $state);

                                if (! $shipment) {
                                    return;
                                }

                                foreach ($this->shipmentFormState($shipment) as $field => $value) {
                                    $set($field, $value);
                                }
                            }),
                        ...$this->extraShipmentFields(),
                    ])
                    // Opens with what was recorded, not with an empty form; "Which one?" switches to another record.
                    ->fillForm(fn (Order $record): array => ($shipment = $this->editableShipments($record)->first()) ? $this->shipmentFormState($shipment) : [])
                    ->modalSubmitActionLabel(__('Save changes'))
                    ->action(function (Order $record, array $data): void {
                        $shipment = $this->editableShipments($record)->firstWhere('id', (int) ($data['shipment_id'] ?? 0));

                        try {
                            abort_if($shipment === null, 404);
                            app(OrderExtraShipmentService::class)->update($shipment, $data);
                        } catch (ValidationException $exception) {
                            Notification::make()->danger()->title(__('Could not save'))->body(collect($exception->errors())->flatten()->implode(' '))->send();

                            return;
                        }

                        Notification::make()->success()->title(__('Extra shipment changed'))->send();
                    }),

                Action::make('checkFraud')
                    ->label(__('Check fraud'))
                    ->icon(Heroicon::OutlinedShieldCheck)
                    ->button()
                    ->color('gray')
                    ->size(Size::Small)
                    ->visible(fn (Order $record): bool => app(ExternalCourierFraudService::class)
                        ->cachedByPhone((string) ($record->customer?->phone ?? ''), (int) $record->company_id) === null)
                    ->action(function (Order $record): void {
                        abort_unless((int) $record->reseller_customer_id === (int) $this->reseller()->getKey(), 404);

                        // One phone, cache-respecting (never bypass): a reseller
                        // cannot drive repeated merchant-panel logins.
                        $result = app(ExternalCourierFraudService::class)->checkByPhone(
                            (string) ($record->customer?->phone ?? ''),
                            (int) $this->reseller()->company_id,
                            $record->customer_id ? (int) $record->customer_id : null,
                            (int) $record->getKey(),
                        );

                        $ratio = $result['overall_success_ratio'] ?? null;

                        Notification::make()
                            ->title($ratio === null ? __('No courier history for this number') : __('Courier success rate: :ratio%', ['ratio' => $ratio]))
                            ->success()
                            ->send();
                    }),

                Action::make('notDuplicate')
                    ->label(__('Not a duplicate'))
                    ->icon(Heroicon::OutlinedCheck)
                    ->button()
                    ->color('gray')
                    ->size(Size::Small)
                    ->visible(fn (Order $record): bool => $this->duplicatesOf($record) !== null)
                    ->requiresConfirmation()
                    ->modalDescription(fn (Order $record): string => __('The mark is taken off this order and off :orders. It comes back only if the same buyer orders the same product again that day.', ['orders' => app(DuplicateOrderService::class)->othersOfOne($record, (int) $this->reseller()->getKey())->pluck('order_number')->implode(', ')]))
                    ->action(function (Order $record): void {
                        abort_unless((int) $record->reseller_customer_id === (int) $this->reseller()->getKey(), 404);

                        app(DuplicateOrderService::class)->markSeparate($record);
                        // The page's rows were read before the click: read them again, so the mark goes at once.
                        $this->flushCachedTableRecords();
                        Notification::make()->success()->title(__('Marked as a separate order'))->send();
                    }),

                Action::make('printInvoice')
                    ->label(__('Print invoice'))
                    ->icon(Heroicon::OutlinedPrinter)
                    ->button()
                    ->color('gray')
                    ->size(Size::Small)
                    ->url(fn (Order $record): string => route('reseller.portal.orders.print', ['order' => $record->getKey()]))
                    ->openUrlInNewTab(),

                Action::make('view')
                    ->label(__('View'))
                    ->icon(Heroicon::OutlinedEye)
                    ->button()
                    ->color('gray')
                    ->size(Size::Small)
                    ->modalHeading(fn (Order $record): string => '#'.$record->order_number)
                    ->modalContent(fn (Order $record) => view('filament.reseller.pages.partials.order-detail', [
                        'order' => $record->load(['items.product', 'customer', 'latestCourierBooking.provider', 'statusTransitions' => fn ($q) => $q->orderBy('created_at'), 'resellerCommission', 'resellerAdvancePayments.paymentMethod', 'extraShipments.items']),
                        'currency' => $currency,
                    ]))
                    ->modalWidth('2xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel(__('Close')),
            ])
            ->filtersTriggerAction(fn (Action $action): Action => $action
                ->button()
                ->color('gray')
                ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
                ->label(__('Date range')))
            ->paginationPageOptions($this->loadMoreSteps())
            ->defaultPaginationPageOption(10)
            ->searchPlaceholder(__('Search order number...'))
            ->defaultSort('order_date', 'desc');
    }

    /** The fields of the Extra shipment forms (record and change). */
    protected function extraShipmentFields(): array
    {
        return [
            Select::make('reason')
                ->label(__('Why is this being sent?'))
                ->options(collect(OrderExtraShipment::REASONS)->map(fn (string $label): string => __($label))->all())
                ->required()
                ->native(false),
            Repeater::make('items')
                ->label(__('What is being sent'))
                ->addActionLabel(__('Add item'))
                ->schema([
                    TextInput::make('name')->label(__('Name'))->required()->maxLength(255),
                    TextInput::make('quantity')->label(__('Quantity'))->numeric()->integer()->minValue(1)->default(1)->required(),
                ])
                ->columns(2)
                ->minItems(1)
                ->defaultItems(1),
            Select::make('charge_paid_by')
                ->label(__('Delivery charge'))
                ->options([
                    OrderExtraShipment::PAID_BY_NONE => __(OrderExtraShipment::PAID_BY['none']),
                    OrderExtraShipment::PAID_BY_CUSTOMER => __(OrderExtraShipment::PAID_BY['customer']),
                    OrderExtraShipment::PAID_BY_RESELLER => __(OrderExtraShipment::PAID_BY['reseller']),
                ])
                ->default(OrderExtraShipment::PAID_BY_NONE)
                ->required()
                ->native(false)
                ->live(),
            TextInput::make('delivery_charge')
                ->label(__('Charge amount'))
                ->numeric()
                ->prefix('৳')
                ->minValue(0)
                ->visible(fn (Get $get): bool => $get('charge_paid_by') !== OrderExtraShipment::PAID_BY_NONE)
                ->required(fn (Get $get): bool => $get('charge_paid_by') !== OrderExtraShipment::PAID_BY_NONE),
            DatePicker::make('sent_on')->label(__('Sent on'))->default(now())->required(),
            TextInput::make('courier_name')->label(__('Courier'))->maxLength(255),
            TextInput::make('tracking_id')->label(__('Tracking ID'))->maxLength(255),
            TextInput::make('tracking_link')->label(__('Tracking link'))->url()->maxLength(1000),
            FileUpload::make('proofs')
                ->label(__('Proof (photo or video)'))
                ->infoTip(__('At least one photo or video is required, for example the parcel being packed or the handover receipt.'))
                ->multiple()
                ->required()
                ->minFiles(1)
                ->maxFiles(8)
                ->maxSize(12288)
                ->validationMessages(['max' => __('This file is larger than 12 MB. Please compress it first, then upload it again.')])
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'video/mp4', 'video/quicktime', 'video/webm'])
                ->disk(fn (): string => CompanyMedia::publicDiskName())
                ->directory(fn (): string => app(CompanyStorageService::class)->publicDirectory(Company::query()->findOrFail($this->reseller()->company_id), 'extra-shipment-proofs'))
                ->fetchFileInformation(false)
                ->getUploadedFileUsing(CompanyMedia::publicFileMetadataCallback()),
            Textarea::make('note')->label(__('Note'))->rows(2),
        ];
    }

    /** What the change form shows for a recorded extra shipment. */
    protected function shipmentFormState(OrderExtraShipment $shipment): array
    {
        return [
            'shipment_id' => $shipment->getKey(),
            ...$shipment->only(['reason', 'charge_paid_by', 'delivery_charge', 'courier_name', 'tracking_id', 'tracking_link', 'note']),
            'sent_on' => $shipment->sent_on?->toDateString(),
            'items' => $shipment->items->map(fn ($item): array => ['name' => $item->name, 'quantity' => $item->quantity])->all(),
            'proofs' => collect($shipment->proofs ?? [])->pluck('path')->all(),
        ];
    }

    /** Extra shipments this reseller recorded on $order that can still be changed (before delivery). */
    protected function editableShipments(Order $order): Collection
    {
        return $order->extraShipments()->with(['items', 'order'])
            ->where('recorded_by_customer_id', $this->reseller()->getKey())
            ->get()
            ->filter(fn (OrderExtraShipment $shipment): bool => $shipment->isEditable())
            ->values();
    }
}
