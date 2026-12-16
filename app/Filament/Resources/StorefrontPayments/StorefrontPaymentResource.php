<?php

namespace App\Filament\Resources\StorefrontPayments;

use App\Filament\Clusters\Storefront;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\StorefrontPayments\Pages\ListStorefrontPayments;
use App\Models\Customer;
use App\Models\StorefrontPayment;
use App\Services\StorefrontPaymentService;
use App\Support\Lang;
use App\Support\PaymentGatewayCheckFailed;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class StorefrontPaymentResource extends Resource
{
    protected static ?string $model = StorefrontPayment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $cluster = Storefront::class;

    protected static ?string $navigationLabel = 'Payments';

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'invoice_id';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('invoice_id')
                    ->label(__('Payment'))
                    ->icon(Heroicon::OutlinedBanknotes)
                    ->extraCellAttributes(['class' => 'zz-identity-cell'])
                    ->searchable()
                    ->state(fn (StorefrontPayment $record): string => $record->invoice_id ?: __('Payment').' #'.$record->getKey())
                    ->description(fn (StorefrontPayment $record): string => collect([
                        $record->order?->order_number ? __('Order').' '.$record->order->order_number : null,
                        $record->created_at?->localFormat('d M Y, H:i'),
                    ])->filter()->implode(' · ')),
                TextColumn::make('order.order_number')
                    ->label(__('Order'))
                    ->searchable()
                    ->sortable()
                    ->placeholder(__('Awaiting verified payment')),
                TextColumn::make('customer_details')
                    ->label(__('Customer'))
                    ->state(fn (StorefrontPayment $record): ?string => static::customerLine($record))
                    ->placeholder('-'),
                TextColumn::make('store_details')
                    ->label(__('Store'))
                    ->state(fn (StorefrontPayment $record): ?string => static::storeLine($record))
                    ->placeholder(__('Main store')),
                TextColumn::make('purpose')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => static::purposeLabels()[$state] ?? __('Order payment')),
                TextColumn::make('gateway')
                    ->badge()
                    ->formatStateUsing(fn (string $state, StorefrontPayment $record): string => static::gatewayLabel($state, $record)),
                TextColumn::make('amount')
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->sortable(),
                TextColumn::make('payment_method')
                    ->label(__('Method / sender')),
                TextColumn::make('transaction_id')
                    ->label(__('Transaction ID'))
                    ->searchable()
                    ->placeholder('-'),
                TextColumn::make('status')
                    ->badge()
                    ->state(fn (StorefrontPayment $record): string => static::needsOrder($record) && $record->status === StorefrontPayment::STATUS_COMPLETED
                        ? __('Paid, no order')
                        : (string) (Lang::map(StorefrontPayment::STATUSES)[$record->status] ?? $record->status))
                    ->color(fn (StorefrontPayment $record): string => match (true) {
                        static::needsOrder($record) && $record->status === StorefrontPayment::STATUS_COMPLETED => 'danger',
                        $record->status === StorefrontPayment::STATUS_COMPLETED => 'success',
                        $record->status === StorefrontPayment::STATUS_FAILED => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('problem')
                    ->label(__('Problem'))
                    ->state(fn (StorefrontPayment $record): ?string => static::problem($record))
                    ->wrap()
                    ->placeholder('-'),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable(),
                ViewColumn::make('phone_card')
                    ->view('filament.storefront.payment-card')
                    ->label('')
                    ->hiddenFrom('xl')
                    ->extraAttributes(['class' => 'zz-cl-card-cell']),
            ])
            ->filters([
                SelectFilter::make('status')->options(Lang::map(StorefrontPayment::STATUSES)),
                Filter::make('paid_without_order')
                    ->label(__('Paid, no order'))
                    ->query(fn (Builder $query): Builder => $query
                        ->where('status', StorefrontPayment::STATUS_COMPLETED)
                        ->whereNull('order_id')
                        ->whereIn('purpose', [StorefrontPayment::PURPOSE_CHECKOUT_ADVANCE, StorefrontPayment::PURPOSE_NEW_CUSTOMER_DELIVERY])),
                SelectFilter::make('gateway')->options([
                    'manual' => __('Manual'),
                    'manual_bkash' => __('bKash (Manual, legacy)'),
                    'manual_nagad' => __('Nagad (Manual, legacy)'),
                    'zinipay' => __('ZiniPay'),
                    'paystation' => __('PayStation'),
                ]),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                // A reseller's advance is checked on the order itself, where
                // verifying also records it in the order's Payments History.
                Action::make('openResellerOrder')
                    ->label(__('Check on order'))
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->button()
                    ->visible(fn (StorefrontPayment $record): bool => $record->purpose === StorefrontPayment::PURPOSE_RESELLER_ADVANCE && $record->order_id !== null)
                    ->url(fn (StorefrontPayment $record): string => OrderResource::getUrl('view', ['record' => $record->order_id])),
                // Asks the gateway again and, when the money is there, places the order (and sends its messages).
                Action::make('placeOrder')
                    ->label(__('Check payment and place order'))
                    ->color('success')
                    ->icon(Heroicon::OutlinedShoppingCart)
                    ->button()
                    ->visible(fn (StorefrontPayment $record): bool => static::needsOrder($record)
                        && $record->status !== StorefrontPayment::STATUS_FAILED
                        && ! in_array($record->gateway, ['manual', 'manual_bkash', 'manual_nagad'], true))
                    ->requiresConfirmation()
                    ->action(function (StorefrontPayment $record): void {
                        try {
                            $order = app(StorefrontPaymentService::class)->recover($record);
                        } catch (PaymentGatewayCheckFailed $exception) {
                            // Not "confirmed": the gateway could not even be asked, so nothing is known yet.
                            Notification::make()->title(__('The payment gateway could not be asked about this payment. Try again in a minute.'))->body($exception->getMessage())->warning()->send();

                            return;
                        } catch (\Throwable $exception) {
                            Notification::make()->title(__('The payment is confirmed but the order could not be placed.'))->body($exception->getMessage())->danger()->send();

                            return;
                        }

                        if (! $order) {
                            Notification::make()->title(__('The gateway does not confirm this payment.'))->body(static::problem($record->fresh()))->warning()->send();

                            return;
                        }

                        Notification::make()->title(__('Order :number placed.', ['number' => $order->order_number]))->success()->send();
                    }),
                Action::make('verify')
                    ->label(__('Verify'))
                    ->button()
                    ->color('success')
                    ->icon(Heroicon::OutlinedCheck)
                    ->visible(fn (StorefrontPayment $record): bool => $record->status === StorefrontPayment::STATUS_PENDING
                        && $record->purpose !== StorefrontPayment::PURPOSE_RESELLER_ADVANCE
                        && in_array($record->gateway, ['manual', 'manual_bkash', 'manual_nagad'], true))
                    ->requiresConfirmation()
                    ->action(function (StorefrontPayment $record): void {
                        $record->update(['status' => StorefrontPayment::STATUS_COMPLETED]);
                        Notification::make()->title(__('Payment verified.'))->success()->send();
                    }),
                Action::make('reject')
                    ->label(__('Reject'))
                    ->button()
                    ->color('danger')
                    ->icon(Heroicon::OutlinedXMark)
                    ->visible(fn (StorefrontPayment $record): bool => $record->status === StorefrontPayment::STATUS_PENDING
                        && $record->purpose !== StorefrontPayment::PURPOSE_RESELLER_ADVANCE
                        && in_array($record->gateway, ['manual', 'manual_bkash', 'manual_nagad'], true))
                    ->requiresConfirmation()
                    ->action(function (StorefrontPayment $record): void {
                        $record->update(['status' => StorefrontPayment::STATUS_FAILED]);
                        Notification::make()->title(__('Payment rejected.'))->warning()->send();
                    }),
            ]);
    }

    /**
     * The purpose labels shown in the list, the tabs and the phone card.
     *
     * @return array<string, string>
     */
    public static function purposeLabels(): array
    {
        return [
            StorefrontPayment::PURPOSE_CHECKOUT_ADVANCE => __('Checkout advance'),
            StorefrontPayment::PURPOSE_NEW_CUSTOMER_DELIVERY => __('New customer delivery'),
            StorefrontPayment::PURPOSE_PREORDER_ADVANCE => __('Pre-order advance'),
            StorefrontPayment::PURPOSE_RESELLER_ADVANCE => __('Reseller advance (own courier)'),
            StorefrontPayment::PURPOSE_ORDER_PAYMENT => __('Order payment'),
        ];
    }

    /**
     * 'manual_bkash' / 'manual_nagad' are legacy literal gateway values from
     * before payment methods became dashboard-managed. New manual payments
     * use the generic 'manual' gateway with the channel's own name.
     */
    public static function gatewayLabel(string $state, StorefrontPayment $record): string
    {
        return match ($state) {
            'manual' => $record->paymentMethod?->name ?? __('Manual'),
            'manual_bkash' => 'bKash (Manual)',
            'manual_nagad' => 'Nagad (Manual)',
            'zinipay' => __('ZiniPay'),
            'paystation' => __('PayStation'),
            default => ucfirst($state),
        };
    }

    /** A checkout payment whose order is not made yet. */
    public static function needsOrder(StorefrontPayment $record): bool
    {
        return $record->order_id === null
            && in_array($record->purpose, [StorefrontPayment::PURPOSE_CHECKOUT_ADVANCE, StorefrontPayment::PURPOSE_NEW_CUSTOMER_DELIVERY], true);
    }

    /** Who paid: from the saved checkout while there is no order, else from the order. */
    public static function customerLine(StorefrontPayment $record): ?string
    {
        $data = is_array($record->checkout_data) ? $record->checkout_data : [];
        $name = $data['name'] ?? $record->order?->customer_name;
        $phone = $data['phone'] ?? $record->order?->customer?->phone;

        return trim(implode(' · ', array_filter([$name, $phone]))) ?: null;
    }

    /** The reseller's store the checkout came from, when it did. */
    public static function storeLine(StorefrontPayment $record): ?string
    {
        $data = is_array($record->checkout_data) ? $record->checkout_data : [];
        $resellerId = $data['reseller_customer_id'] ?? $record->order?->reseller_customer_id;

        if (! $resellerId) {
            return null;
        }

        $reseller = Customer::withoutGlobalScopes()->withTrashed()->find($resellerId);

        return $reseller ? (string) ($reseller->business_name ?: $reseller->name) : null;
    }

    /** Why a payment is stuck, in the gateway's or the system's words. */
    public static function problem(?StorefrontPayment $record): ?string
    {
        if (! $record || ! static::needsOrder($record) || $record->status === StorefrontPayment::STATUS_FAILED) {
            return null;
        }

        $payload = is_array($record->payload) ? $record->payload : [];

        $placement = $payload['placement_error']['message'] ?? null;

        if ($placement) {
            return __('Order could not be saved: :reason', ['reason' => $placement]);
        }

        $check = $payload['last_check']['message'] ?? null;

        return $check ? (string) $check : null;
    }

    public static function canViewAny(): bool
    {
        return Auth::user()?->canManageSettings() ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStorefrontPayments::route('/'),
        ];
    }
}
