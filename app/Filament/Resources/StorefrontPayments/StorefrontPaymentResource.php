<?php

namespace App\Filament\Resources\StorefrontPayments;

use App\Filament\Clusters\Storefront;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\StorefrontPayments\Pages\ListStorefrontPayments;
use App\Models\StorefrontPayment;
use App\Support\Lang;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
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
                TextColumn::make('purpose')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => static::purposeLabels()[$state] ?? __('Order payment')),
                TextColumn::make('amount')
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->sortable(),
                TextColumn::make('gateway')
                    ->badge()
                    ->formatStateUsing(fn (string $state, StorefrontPayment $record): string => static::gatewayLabel($state, $record))
                    ->description(fn (StorefrontPayment $record): ?string => $record->payment_method),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Lang::map(StorefrontPayment::STATUSES)[$state] ?? ucfirst($state))
                    ->color(fn (string $state): string => match ($state) {
                        StorefrontPayment::STATUS_COMPLETED => 'success',
                        StorefrontPayment::STATUS_FAILED => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('order.order_number')
                    ->label(__('Order'))
                    ->searchable()
                    ->sortable()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('transaction_id')
                    ->label(__('Transaction ID'))
                    ->searchable()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                ViewColumn::make('phone_card')
                    ->view('filament.storefront.payment-card')
                    ->label('')
                    ->hiddenFrom('xl')
                    ->extraAttributes(['class' => 'zz-cl-card-cell']),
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
