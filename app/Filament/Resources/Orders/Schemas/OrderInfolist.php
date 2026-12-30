<?php

namespace App\Filament\Resources\Orders\Schemas;

use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Resellers\ResellerResource;
use App\Models\CourierBooking;
use App\Models\Customer;
use App\Models\CustomerRiskProfile;
use App\Models\CustomerRiskReview;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\StorefrontPayment;
use App\Services\CourierManager;
use App\Services\CourierService;
use App\Services\OrderActivityFeedService;
use App\Services\ResellerOwnCourierService;
use App\Support\MoneyFormatter;
use App\Support\PhoneLinks;
use App\Support\SystemText;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use App\Support\Lang;

class OrderInfolist
{
    /**
     * The page of the order's customer, or null when there is none or the signed-in user may not open it.
     * A customer who applied to be a reseller lives in the Resellers list instead (CustomerResource hides them).
     */
    public static function customerUrl(Order $record): ?string
    {
        $customer = $record->customer;

        if (! $customer) {
            return null;
        }

        if (($customer->reseller_status ?? 'none') !== 'none') {
            return ResellerResource::canViewAny() && ResellerResource::canView($customer)
                ? ResellerResource::getUrl('view', ['record' => $customer])
                : null;
        }

        return CustomerResource::canView($customer)
            ? CustomerResource::getUrl('view', ['record' => $customer])
            : null;
    }

    /**
     * One readable line per advance payment a reseller sent for an own-courier order (verified, waiting, rejected,
     * paid online or taken from their deposit). Used by the infolist and the order page layouts.
     *
     * @return array<int, string>
     */
    public static function resellerPaymentLines(Order $record): array
    {
        return $record->resellerAdvancePayments
            ->map(fn (StorefrontPayment $payment): string => match (true) {
                $payment->gateway === ResellerOwnCourierService::GATEWAY_DEPOSIT => __(':amount from the reseller\'s deposit', ['amount' => \App\Support\BanglaDigits::numberFormat((float) $payment->amount, 2)]),
                $payment->gateway === ResellerOwnCourierService::GATEWAY_EARNINGS => __(':amount from the reseller\'s earnings', ['amount' => \App\Support\BanglaDigits::numberFormat((float) $payment->amount, 2)]),
                app(ResellerOwnCourierService::class)->isOnline($payment) => __(':amount paid online with :gateway (:status)', [
                    'amount' => \App\Support\BanglaDigits::numberFormat((float) $payment->amount, 2),
                    'gateway' => Lang::map(ResellerOwnCourierService::ONLINE_GATEWAYS)[$payment->gateway],
                    'status' => match ($payment->status) {
                        StorefrontPayment::STATUS_PENDING => __('Waiting for the online payment'),
                        StorefrontPayment::STATUS_COMPLETED => __('Confirmed by the gateway'),
                        StorefrontPayment::STATUS_FAILED => __('Not completed'),
                        default => $payment->status,
                    },
                ]),
                default => __(':amount from :sender, transaction :transaction (:status)', [
                    'amount' => \App\Support\BanglaDigits::numberFormat((float) $payment->amount, 2),
                    'sender' => $payment->payment_method,
                    'transaction' => $payment->transaction_id,
                    'status' => match ($payment->status) {
                        StorefrontPayment::STATUS_PENDING => __('Waiting for verification'),
                        StorefrontPayment::STATUS_COMPLETED => __('Verified'),
                        StorefrontPayment::STATUS_FAILED => __('Rejected'),
                        default => $payment->status,
                    },
                ]),
            })
            ->all();
    }

    /** The warning under "The courier has the old amount": what the courier will collect, what is needed, what to do. */
    public static function codMismatchMessage(Order $record): string
    {
        $mismatch = app(CourierService::class)->codMismatch($record);

        if ($mismatch === null) {
            return '';
        }

        $currency = $record->company?->currency ?: 'BDT';
        $booking = $mismatch['booking'];

        return __(':courier (tracking :tracking) will collect :booked, but this order now needs :needed (:difference). :action', [
            'courier' => $booking->provider?->name ?: __('The courier'),
            'tracking' => $booking->tracking_id ?: '—',
            'booked' => MoneyFormatter::screenCurrency($mismatch['booked'], $currency),
            'needed' => MoneyFormatter::screenCurrency($mismatch['needed'], $currency),
            'difference' => ($mismatch['difference'] > 0 ? '+' : '−').MoneyFormatter::screenCurrency(abs($mismatch['difference']), $currency),
            'action' => $mismatch['automatic']
                ? __('Press "Update courier amount" at the top to change it.')
                : __('Tell the courier the new amount, then press "Courier amount updated" at the top.'),
        ]);
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                // The courier still has an old amount to collect (owner request 2026-11-01): pieces were added, a payment
                // came in or a discount was given after the parcel was booked.
                Section::make(__('The courier has the old amount'))
                    ->columnSpanFull()
                    ->icon('heroicon-o-exclamation-triangle')
                    ->iconColor('danger')
                    ->visible(fn (Order $record): bool => app(CourierService::class)->codMismatch($record) !== null)
                    ->schema([
                        Text::make(fn (Order $record): string => self::codMismatchMessage($record))
                            ->weight(FontWeight::Bold)
                            ->color('danger'),
                    ]),

                Section::make(__('Invoice'))
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('order_number')->label(__('Invoice Number')),
                        // The name opens the customer's page: details, every order and the money cards (owner request 2026-11-01).
                        TextEntry::make('customer.name')
                            ->label(__('Customer'))
                            ->url(fn (Order $record): ?string => self::customerUrl($record))
                            ->color(fn (Order $record): ?string => self::customerUrl($record) !== null ? 'primary' : null)
                            ->icon(fn (Order $record): ?string => self::customerUrl($record) !== null ? 'heroicon-o-user-circle' : null),
                        TextEntry::make('customer.customer_type')
                            ->label(__('Customer Type'))
                            ->badge()
                            ->placeholder(__('Regular'))
                            ->formatStateUsing(fn (?string $state): ?string => Customer::typeLabel($state) ?? 'Regular'),
                        TextEntry::make('customer.phone')
                            ->label(__('Phone'))
                            ->placeholder('-')
                            ->icon('heroicon-o-chat-bubble-left-right')
                            // wa.me needs a leading country code, not the local
                            // 0-prefixed format phone numbers are stored in.
                            ->url(fn (Order $record): ?string => PhoneLinks::whatsappUrl($record->customer?->phone))
                            ->openUrlInNewTab(),
                        TextEntry::make('order_date')->label(__('Order date'))->date(),
                        TextEntry::make('warehouse.name')
                            ->label(__('Fulfillment warehouse'))
                            ->placeholder('-'),
                        TextEntry::make('reseller.name')
                            ->label(__('Reseller'))
                            ->visible(fn (Order $record): bool => (bool) $record->reseller_customer_id),
                        TextEntry::make('source')->label(__('Source'))
                            ->badge()
                            ->formatStateUsing(fn (?string $state): string => __(Lang::map(Order::SOURCES)[$state ?? Order::SOURCE_ADMIN] ?? str($state)->headline()->toString())),
                        TextEntry::make('sales_channel')
                            ->label(__('Sales channel'))
                            ->badge()
                            ->color('gray')
                            ->formatStateUsing(fn (?string $state): string => Order::salesChannelLabel($state))
                            ->visible(fn (Order $record): bool => filled($record->sales_channel)),
                        TextEntry::make('status')->label(__('Status'))
                            ->badge()
                            ->formatStateUsing(fn (string $state): string => __(Lang::map(Order::STATUSES)[$state] ?? str($state)->headline()->toString()))
                            ->color(fn (string $state): string => match ($state) {
                                Order::STATUS_CONFIRMED, Order::STATUS_COMPLETED => 'success',
                                Order::STATUS_PROCESSING => 'warning',
                                Order::STATUS_CANCELLED, Order::STATUS_RETURNED => 'danger',
                                default => 'gray',
                            }),
                        TextEntry::make('delivery_status')
                            ->label(__('Delivery'))
                            ->badge()
                            ->formatStateUsing(fn (?string $state): string => __(Lang::map(Order::DELIVERY_STATUSES)[$state ?? CourierBooking::STATUS_NOT_BOOKED] ?? str($state)->headline()->toString())),
                    ])
                    ->columns(4),

                Section::make(fn (Order $record): string => $record->reseller_zero_condition ? __('Zero condition (paid in advance)') : __('Reseller\'s own courier'))
                    ->columnSpanFull()
                    ->visible(fn (Order $record): bool => $record->isResellerPrepaid())
                    ->schema([
                        TextEntry::make('reseller_parcel_id')
                            ->label(__('Parcel ID'))
                            ->size(TextSize::Large)
                            ->weight(FontWeight::Bold)
                            ->visible(fn (Order $record): bool => (bool) $record->reseller_own_courier)
                            ->copyable(),
                        TextEntry::make('reseller_courier_name')
                            ->label(__('Courier name'))
                            ->visible(fn (Order $record): bool => (bool) $record->reseller_own_courier)
                            ->placeholder('-'),
                        TextEntry::make('reseller_advance_payment')
                            ->label(__('Advance payment'))
                            ->badge()
                            ->state(fn (Order $record): string => app(ResellerOwnCourierService::class)->paymentState($record))
                            ->formatStateUsing(fn (string $state): string => ResellerOwnCourierService::paymentStateLabels()[$state] ?? $state)
                            ->color(fn (string $state): string => match ($state) {
                                'verified' => 'success',
                                'rejected' => 'danger',
                                default => 'warning',
                            }),
                        TextEntry::make('reseller_advance_payments')
                            ->label(__('Payments'))
                            ->state(fn (Order $record): array => self::resellerPaymentLines($record))
                            ->listWithLineBreaks()
                            ->placeholder('-')
                            ->columnSpan(2),
                        TextEntry::make('reseller_earnings_returned')
                            ->label(__('Given back to the reseller\'s earnings'))
                            ->state(fn (Order $record): float => app(ResellerOwnCourierService::class)->earningsReturnedFrom($record))
                            ->numeric(decimalPlaces: 2)
                            ->visible(fn (Order $record): bool => app(ResellerOwnCourierService::class)->earningsReturnedFrom($record) > 0),
                        TextEntry::make('reseller_deposit_credited')
                            ->label(__('Added to the reseller\'s deposit'))
                            ->state(fn (Order $record): float => app(ResellerOwnCourierService::class)->creditedFrom($record))
                            ->numeric(decimalPlaces: 2)
                            ->visible(fn (Order $record): bool => app(ResellerOwnCourierService::class)->creditedFrom($record) > 0),
                        TextEntry::make('reseller_deposit_returned')
                            ->label(__('Returned to the reseller\'s deposit'))
                            ->state(fn (Order $record): float => app(ResellerOwnCourierService::class)->refundedTo($record))
                            ->numeric(decimalPlaces: 2)
                            ->visible(fn (Order $record): bool => app(ResellerOwnCourierService::class)->refundedTo($record) > 0),
                        TextEntry::make('reseller_advance_outstanding')
                            ->label(__('Still to receive'))
                            ->state(fn (Order $record): float => app(ResellerOwnCourierService::class)->outstandingAmount($record))
                            ->numeric(decimalPlaces: 2)
                            ->visible(fn (Order $record): bool => app(ResellerOwnCourierService::class)->outstandingAmount($record) > 0),
                        TextEntry::make('reseller_return_credit')
                            ->label(__('Credited back to the reseller\'s deposit (delivery charge kept)'))
                            ->state(fn (Order $record): float => app(ResellerOwnCourierService::class)->returnCreditOf($record))
                            ->numeric(decimalPlaces: 2)
                            ->visible(fn (Order $record): bool => app(ResellerOwnCourierService::class)->returnCreditOf($record) > 0),
                        TextEntry::make('reseller_parcel_packed_at')
                            ->visible(fn (Order $record): bool => (bool) $record->reseller_own_courier)
                            ->label(__('Packed'))
                            ->dateTime()
                            ->placeholder(__('Not yet')),
                    ])
                    ->columns(3),

                // Any reseller's order that was returned: the return charge taken from their deposit.
                Section::make(__('Return charge'))
                    ->visible(fn (Order $record): bool => app(ResellerOwnCourierService::class)->returnChargeOf($record) > 0)
                    ->schema([
                        TextEntry::make('reseller_return_charge')
                            ->label(__('Taken from the reseller\'s deposit'))
                            ->state(fn (Order $record): float => app(ResellerOwnCourierService::class)->returnChargeOf($record))
                            ->numeric(decimalPlaces: 2),
                    ]),

                Section::make(__('Courier'))
                    ->columnSpanFull()
                    ->hidden(fn (Order $record): bool => (bool) $record->reseller_own_courier)
                    ->schema([
                        TextEntry::make('latestCourierBooking.provider.name')
                            ->label(__('Provider'))
                            ->placeholder(__('Not booked')),
                        TextEntry::make('latestCourierBooking.tracking_id')
                            ->label(__('Tracking ID'))
                            ->copyable()
                            ->placeholder(__('Not booked')),
                        TextEntry::make('latestCourierBooking.provider_reference')
                            ->label(__('Parcel ID'))
                            ->copyable()
                            ->placeholder(__('Not booked')),
                        TextEntry::make('courier_tracking_link')
                            ->label(__('Tracking link'))
                            ->state(fn (Order $record): ?string => $record->latestCourierBooking?->provider
                                ? rescue(fn () => app(CourierManager::class)->adapter($record->latestCourierBooking->provider)->trackingUrl($record->latestCourierBooking), null, false)
                                : null)
                            ->formatStateUsing(fn (?string $state): string => filled($state) ? __('Copy tracking link') : '')
                            ->copyable()
                            ->copyableState(fn (?string $state): ?string => $state)
                            ->copyMessage(__('Tracking link copied'))
                            ->visible(fn (Order $record): bool => $record->latestCourierBooking?->provider !== null
                                && filled(rescue(fn () => app(CourierManager::class)->adapter($record->latestCourierBooking->provider)->trackingUrl($record->latestCourierBooking), null, false))),
                        TextEntry::make('latestCourierBooking.status')
                            ->label(__('Courier Status'))
                            ->badge()
                            ->formatStateUsing(fn (?string $state): string => Lang::map(CourierBooking::STATUSES)[$state ?? ''] ?? __('Not booked')),
                        TextEntry::make('latestCourierBooking.cod_amount')
                            ->label(__('COD'))
                            ->moneyWithoutTrailingZeroes('BDT')
                            ->placeholder('৳ 0'),
                    ])
                    ->columns(4),

                Section::make(__('Customer Success & Risk Score'))
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('latestFraudCheck.risk_score')->label(__('Score'))->placeholder(__('Not checked')),
                        TextEntry::make('latestFraudCheck.risk_level')->label(__('Risk Level'))->badge()->placeholder(__('Not checked'))
                            ->formatStateUsing(fn (?string $state): string => __(Lang::map(CustomerRiskProfile::LEVELS)[$state ?? ''] ?? 'Not checked')),
                        TextEntry::make('latestFraudCheck.created_at')->label(__('Checked At'))->dateTime()->placeholder(__('Never')),
                        TextEntry::make('latestRiskReview.status')->label(__('Review Status'))->badge()->placeholder(__('Not required'))
                            ->formatStateUsing(fn (?string $state): string => __(Lang::map(CustomerRiskReview::STATUSES)[$state ?? ''] ?? 'Not required')),
                        TextEntry::make('latestRiskReview.approval_type')->label(__('Approval Type'))->badge()->placeholder(__('Not required'))
                            ->formatStateUsing(fn (?string $state): string => __(Lang::map(CustomerRiskReview::TYPES)[$state ?? ''] ?? 'Not required')),
                        TextEntry::make('latestRiskReview.review_note')->label(__('Review Note'))->placeholder('-'),
                    ])
                    ->columns(3),

                Section::make(__('Totals'))
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('subtotal')->label(__('Subtotal'))->moneyWithoutTrailingZeroes('BDT'),
                        TextEntry::make('discount')->label(__('Discount'))->moneyWithoutTrailingZeroes('BDT'),
                        TextEntry::make('vat')->label(__('VAT'))->moneyWithoutTrailingZeroes('BDT'),
                        TextEntry::make('packaging_fee')
                            ->label(__('Packaging charge'))
                            ->moneyWithoutTrailingZeroes('BDT')
                            ->visible(fn (Order $record): bool => (float) $record->packaging_fee > 0),
                        TextEntry::make('total_amount')
                            ->label(__('Grand total'))
                            ->moneyWithoutTrailingZeroes('BDT'),
                        TextEntry::make('total_weight')
                            ->label(__('Total Weight'))
                            ->state(fn (Order $record): string => \App\Support\BanglaDigits::numberFormat(
                                $record->items->sum(fn (OrderItem $item): float => (int) $item->quantity * ($item->unitWeightKg() ?? 0.0)),
                                3
                            ).' kg'),
                        TextEntry::make('total_cost')
                            ->label(__('Associated Costs'))
                            ->state(fn (Order $record): float => $record->totalCost())
                            ->moneyWithoutTrailingZeroes('BDT'),
                        // total_amount minus per-line COGS (OrderItem::unit_cost) minus
                        // the Associated Costs ledger below — see Order::profit().
                        TextEntry::make('profit')
                            ->label(__('Profit'))
                            ->state(fn (Order $record): float => $record->profit())
                            ->moneyWithoutTrailingZeroes('BDT')
                            ->color(fn (Order $record): string => $record->profit() >= 0 ? 'success' : 'danger'),
                    ])
                    ->columns(4),

                // Its own block so the advance / payment is easy to find
                // (owner request 2026-10-23); the Payments History table
                // below is where a payment is added.
                Section::make(__('Payment'))
                    ->infoTip(__('Add or change payments in the Payments History table below. The courier is asked to collect only the due amount.'))
                    ->icon('heroicon-o-banknotes')
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('paid_amount')
                            ->label(__('Advance / paid amount'))
                            ->moneyWithoutTrailingZeroes('BDT'),
                        TextEntry::make('due_amount')
                            ->label(__('Due amount'))
                            ->moneyWithoutTrailingZeroes('BDT')
                            ->weight('bold'),
                    ])
                    ->columns(2),

                Section::make(__('Items'))
                    ->columnSpanFull()
                    ->schema([
                        RepeatableEntry::make('items')
                            ->label('')
                            ->schema([
                                TextEntry::make('product.name')
                                    ->label(__('Product'))
                                    // Admin-only tag: nothing the customer sees shows it.
                                    // info-tip:keep (a badge label for an upsell line, not an instruction)
                                    ->belowContent(Text::make(__('Upsell'))
                                        ->badge()
                                        ->color('success')
                                        ->visible(fn (?OrderItem $record): bool => (bool) $record?->is_upsell)),

                                TextEntry::make('variant_label')
                                    ->label(__('Variant'))
                                    ->placeholder('-'),

                                TextEntry::make('quantity')->label(__('Quantity'))
                                    ->badge(),

                                // Only imported history fills it (Nuport's returned / damaged pieces).
                                TextEntry::make('returned_quantity')
                                    ->label(__('Returned'))
                                    ->badge()
                                    ->color('danger')
                                    ->visible(fn (?OrderItem $record): bool => (int) $record?->returned_quantity > 0),

                                TextEntry::make('unit_weight')
                                    ->label(__('Weight (kg)'))
                                    ->state(fn (OrderItem $record): ?float => $record->unitWeightKg())
                                    ->placeholder('-'),

                                TextEntry::make('unit_price')->label(__('Unit price'))
                                    ->moneyWithoutTrailingZeroes('BDT')
                                    ->visible(fn (OrderItem $record): bool => ! $record->order?->showsResellerSaleRates()),

                                TextEntry::make('subtotal')->label(__('Subtotal'))
                                    ->moneyWithoutTrailingZeroes('BDT'),

                                // A reseller's order shows both rates side by side (owner rule 2026-11-15):
                                // what the line costs the reseller, and the sale rate the reseller set
                                // for their customer -- the one the invoice prints.
                                TextEntry::make('reseller_cost_rate')
                                    ->label(__('Store rate (reseller\'s cost)'))
                                    ->state(fn (OrderItem $record): ?float => $record->order?->resellerCostRate($record))
                                    ->moneyWithoutTrailingZeroes('BDT')
                                    ->placeholder('-')
                                    ->visible(fn (OrderItem $record): bool => (bool) $record->order?->showsResellerSaleRates()),

                                TextEntry::make('reseller_sale_rate')
                                    ->label(__('Reseller\'s sale rate (customer pays)'))
                                    ->state(fn (OrderItem $record): float => $record->order->lineUnitPrice($record))
                                    ->moneyWithoutTrailingZeroes('BDT')
                                    ->visible(fn (OrderItem $record): bool => (bool) $record->order?->showsResellerSaleRates()),
                            ])
                            ->columns(fn (Order $record): int => $record->showsResellerSaleRates() ? 7 : 6)
                            ->contained(false)
                            ->columnSpanFull(),
                    ]),

                TextEntry::make('note')->label(__('Note'))
                    ->formatStateUsing(fn (?string $state): ?string => SystemText::forScreen($state))
                    ->columnSpanFull(),

                Section::make(__('Activity'))
                    ->columnSpanFull()
                    ->collapsible()
                    ->persistCollapsed()
                    ->schema([
                        TextEntry::make('activity_feed')
                            ->hiddenLabel()
                            ->html()
                            ->state(function (Order $record): string {
                                $entries = app(OrderActivityFeedService::class)->narrate($record);

                                if ($entries->isEmpty()) {
                                    return '<p class="text-sm text-gray-500">No activity recorded yet.</p>';
                                }

                                return view('filament.orders.activity-timeline', ['feed' => $entries])->render();
                            }),
                    ]),
            ]);
    }
}
