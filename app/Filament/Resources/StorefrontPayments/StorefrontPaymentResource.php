<?php

namespace App\Filament\Resources\StorefrontPayments;

use App\Filament\Clusters\Storefront;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\StorefrontPayments\Pages\ListStorefrontPayments;
use App\Models\Customer;
use App\Models\OrderPayment;
use App\Models\StorefrontPayment;
use App\Services\PaymentTransactionCheckService;
use App\Services\StorefrontPaymentService;
use App\Support\PaymentGatewayCheckFailed;
use App\Support\TableRowFacts;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use App\Support\Lang;
use App\Filament\Support\PhoneCardColumn;
use App\Support\MoneyFormatter;

class StorefrontPaymentResource extends Resource
{
    protected static ?string $model = StorefrontPayment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $cluster = Storefront::class;

    protected static ?string $navigationLabel = 'Payments';

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'invoice_id';

    public static function getModelLabel(): string
    {
        return __('storefront payment');
    }

    public static function getPluralModelLabel(): string
    {
        return __('storefront payments');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                PhoneCardColumn::make(fn (StorefrontPayment $record): array => [
                    'title' => $record->order?->order_number ?: __('No order yet'),
                    'sub' => static::customerLine($record),
                    'badge' => static::statusLabel($record),
                    'badgeColor' => static::statusColor($record),
                    'aside' => MoneyFormatter::screenCurrency($record->amount),
                    'meta' => [static::gatewayLabel($record->gateway, $record), $record->transaction_id, static::storeLine($record)],
                    'note' => static::problem($record),
                ]),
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
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        StorefrontPayment::PURPOSE_CHECKOUT_ADVANCE => __('Checkout advance'),
                        StorefrontPayment::PURPOSE_NEW_CUSTOMER_DELIVERY => __('New customer delivery'),
                        StorefrontPayment::PURPOSE_PREORDER_ADVANCE => __('Pre-order advance'),
                        StorefrontPayment::PURPOSE_RESELLER_ADVANCE => __('Reseller advance (own courier)'),
                        default => __('Order payment'),
                    }),
                TextColumn::make('gateway')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->badge()
                    ->formatStateUsing(fn (string $state, StorefrontPayment $record): string => static::gatewayLabel($state, $record)),
                TextColumn::make('amount')
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->sortable(),
                TextColumn::make('payment_method')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->label(__('Method / sender')),
                TextColumn::make('transaction_id')
                    ->label(__('Transaction ID'))
                    ->searchable()
                    // The same ID on another payment too (owner request 2026-12-25): marked, with where it is.
                    ->color(fn (StorefrontPayment $record, $livewire): ?string => static::repeatedTransaction($record, $livewire) !== null ? 'danger' : null)
                    ->icon(fn (StorefrontPayment $record, $livewire): ?Heroicon => static::repeatedTransaction($record, $livewire) !== null ? Heroicon::OutlinedExclamationTriangle : null)
                    // info-tip:keep (live mark: the other orders with this transaction ID)
                    ->description(fn (StorefrontPayment $record, $livewire): ?string => ($orders = static::repeatedTransaction($record, $livewire)) === null ? null : __('Also on: :orders', ['orders' => $orders]))
                    ->wrap(),
                TextColumn::make('status')
                    ->badge()
                    ->state(fn (StorefrontPayment $record): string => static::statusLabel($record))
                    ->color(fn (StorefrontPayment $record): string => static::statusColor($record)),
                TextColumn::make('problem')
                    ->label(__('Problem'))
                    ->state(fn (StorefrontPayment $record): ?string => static::problem($record))
                    ->wrap()
                    ->placeholder('-'),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(Lang::map(StorefrontPayment::STATUSES)),
                Filter::make('paid_without_order')
                    ->label(__('Paid, no order'))
                    ->query(fn (Builder $query): Builder => $query
                        ->where('status', StorefrontPayment::STATUS_COMPLETED)
                        ->whereNull('order_id')
                        ->whereIn('purpose', [StorefrontPayment::PURPOSE_CHECKOUT_ADVANCE, StorefrontPayment::PURPOSE_NEW_CUSTOMER_DELIVERY])),
                Filter::make('repeated_transaction')
                    ->label(__('Same transaction ID on more than one payment'))
                    ->query(fn (Builder $query): Builder => app(PaymentTransactionCheckService::class)->onlyRepeated($query)),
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
                    ->visible(fn (StorefrontPayment $record): bool => $record->purpose === StorefrontPayment::PURPOSE_RESELLER_ADVANCE && $record->order_id !== null)
                    ->url(fn (StorefrontPayment $record): string => OrderResource::getUrl('view', ['record' => $record->order_id])),
                // Asks the gateway again and, when the money is there, places the order (and sends its messages).
                Action::make('placeOrder')
                    ->label(__('Check payment and place order'))
                    ->color('success')
                    ->icon(Heroicon::OutlinedShoppingCart)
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
                    ->color('success')
                    ->icon(Heroicon::OutlinedCheck)
                    ->visible(fn (StorefrontPayment $record): bool => $record->status === StorefrontPayment::STATUS_PENDING
                        && $record->purpose !== StorefrontPayment::PURPOSE_RESELLER_ADVANCE
                        && in_array($record->gateway, ['manual', 'manual_bkash', 'manual_nagad'], true))
                    // Always checked by a person (owner rule 2026-12-17). What arrived, and the account it arrived in
                    // (bKash / Nagad merchant QR, bank), go into the order's Payments History, so its due drops.
                    ->modalHeading(__('Verify this payment'))
                    ->modalDescription(fn (StorefrontPayment $record): string => __(':amount by :method from :sender, transaction :transaction.', [
                        'amount' => \App\Support\BanglaDigits::numberFormat((float) $record->amount, 2),
                        'method' => $record->paymentMethod?->name ?? __('Manual'),
                        'sender' => $record->payment_method ?: '—',
                        'transaction' => $record->transaction_id ?: '—',
                    ]))
                    ->fillForm(fn (StorefrontPayment $record): array => ['amount_received' => (float) $record->amount])
                    ->schema([
                        static::repeatedTransactionCallout(fn (StorefrontPayment $record): ?string => app(PaymentTransactionCheckService::class)->warning($record)),
                        TextInput::make('amount_received')
                            ->label(__('Amount received'))
                            ->numeric()
                            ->prefix('৳')
                            ->minValue(0.01)
                            ->required()
                            ->infoTip(__('Change it if a different amount arrived. It goes into the order\'s Payments History; anything above the order total stays with the customer as credit.')),
                        Select::make('account_id')
                            ->label(__('Received into'))
                            ->options(fn (): array => OrderPayment::accountOptions())
                            ->visible(fn (): bool => OrderPayment::accountOptions() !== [])
                            ->required(fn (): bool => OrderPayment::accountOptions() !== [])
                            ->native(false)
                            ->infoTip(__('The account the customer paid into: the bKash or Nagad merchant account, or the bank account. Its balance goes up by the amount.')),
                    ])
                    ->action(function (StorefrontPayment $record, array $data, Action $action): void {
                        try {
                            app(StorefrontPaymentService::class)->verifyManual(
                                $record,
                                (float) $data['amount_received'],
                                filled($data['account_id'] ?? null) ? (int) $data['account_id'] : null,
                            );
                        } catch (\Illuminate\Validation\ValidationException $exception) {
                            Notification::make()->title(__('Could not verify the payment'))->body(collect($exception->errors())->flatten()->implode(' '))->danger()->send();
                            $action->halt();

                            return;
                        }

                        Notification::make()->title(__('Payment verified.'))->body($record->order_id ? __('It is in the order\'s Payments History.') : null)->success()->send();
                    }),
                Action::make('reject')
                    ->label(__('Reject'))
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

    /** Where else this payment's transaction ID is, read once for the whole page of the list. */
    public static function repeatedTransaction(StorefrontPayment $record, ?object $livewire = null): ?string
    {
        $check = app(PaymentTransactionCheckService::class);

        return $check->ordersOf($record, TableRowFacts::get('repeated-transaction', $record, $livewire, fn (Collection $payments): array => $check->othersOf($payments)));
    }

    /**
     * The red note at the top of a "verify this payment" window when its transaction ID is on another payment too.
     *
     * @param  Closure  $warning  gives the text, or null when there is nothing to warn about
     */
    public static function repeatedTransactionCallout(Closure $warning): Callout
    {
        return Callout::make(__('Transaction ID used more than once'))
            ->status('danger')
            ->description($warning)
            ->visible(fn (Callout $component): bool => filled($component->evaluate($warning)));
    }

    /** A checkout payment whose order is not made yet. */
    public static function needsOrder(StorefrontPayment $record): bool
    {
        return $record->order_id === null
            && in_array($record->purpose, [StorefrontPayment::PURPOSE_CHECKOUT_ADVANCE, StorefrontPayment::PURPOSE_NEW_CUSTOMER_DELIVERY], true);
    }

    /**
     * 'manual_bkash' / 'manual_nagad' are old literal gateway values from before payment methods were managed in the
     * dashboard (StorefrontPaymentMethod), kept so old rows still read well. New manual payments use the generic
     * 'manual' gateway with the channel's own name.
     */
    public static function gatewayLabel(string $gateway, StorefrontPayment $record): string
    {
        return match ($gateway) {
            'manual' => $record->paymentMethod?->name ?? __('Manual'),
            'manual_bkash' => __('bKash (Manual)'),
            'manual_nagad' => __('Nagad (Manual)'),
            'zinipay' => __('ZiniPay'),
            'paystation' => __('PayStation'),
            default => ucfirst($gateway),
        };
    }

    public static function statusLabel(StorefrontPayment $record): string
    {
        return static::needsOrder($record) && $record->status === StorefrontPayment::STATUS_COMPLETED
            ? __('Paid, no order')
            : (string) (Lang::map(StorefrontPayment::STATUSES)[$record->status] ?? $record->status);
    }

    public static function statusColor(StorefrontPayment $record): string
    {
        return match (true) {
            static::needsOrder($record) && $record->status === StorefrontPayment::STATUS_COMPLETED => 'danger',
            $record->status === StorefrontPayment::STATUS_COMPLETED => 'success',
            $record->status === StorefrontPayment::STATUS_FAILED => 'danger',
            default => 'warning',
        };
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
