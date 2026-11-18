<?php

namespace App\Filament\Resources\Orders\Actions;

use App\Models\CourierBooking;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Services\OrderDeliveryService;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;

/**
 * The order-page buttons of an instant-delivery or office-pickup order (owner request 2026-11-06): mark it handed
 * over, record the payment ("Payment complete", or a part of it), and record the rider fee when the shop paid it.
 * The rules live in OrderDeliveryService; a courier order shows none of these.
 */
class DeliveryMethodActions
{
    /** @return list<Action> */
    public static function make(): array
    {
        return [self::markHandedOver(), self::completePayment(), self::recordDeliveryFee()];
    }

    protected static function canUpdate(): bool
    {
        return Auth::user()?->hasPermission('sales.update') ?? false;
    }

    protected static function markHandedOver(): Action
    {
        return Action::make('markHandedOver')
            ->label(__('Mark handed over'))
            ->icon('heroicon-o-hand-raised')
            ->color('success')
            ->visible(fn (Order $record): bool => ! $record->usesCourier()
                && in_array($record->status, [Order::STATUS_CONFIRMED, Order::STATUS_PROCESSING], true)
                && $record->delivery_status !== CourierBooking::STATUS_DELIVERED
                && self::canUpdate())
            ->modalHeading(fn (Order $record): string => $record->isPickup() ? __('The customer collected the order') : __('The rider took the order'))
            ->modalDescription(fn (Order $record): string => (float) $record->due_amount > 0
                ? __('Still due: :due. The order becomes Completed once the full payment is recorded.', ['due' => \App\Support\BanglaDigits::numberFormat((float) $record->due_amount, 2)])
                : __('Nothing is due, so the order becomes Completed now.'))
            ->fillForm(fn (Order $record): array => [
                'handed_over_at' => now(),
                'delivery_reference' => $record->delivery_reference,
            ])
            ->schema(fn (Order $record): array => [
                TextInput::make('delivery_reference')
                    ->label($record->isPickup() ? __('Collected by') : __('Rider name / phone / tracking'))
                    ->maxLength(191),
                DateTimePicker::make('handed_over_at')
                    ->label($record->isPickup() ? __('Collected at') : __('Handed to the rider at'))
                    ->native(false)
                    ->seconds(false)
                    ->required(),
            ])
            ->action(function (Order $record, array $data): void {
                app(OrderDeliveryService::class)->markHandedOver(
                    $record,
                    $data['delivery_reference'] ?? null,
                    isset($data['handed_over_at']) ? Carbon::parse($data['handed_over_at']) : null,
                );
                $record->refresh();

                Notification::make()->success()->title(__('Marked handed over'))->send();
            });
    }

    protected static function completePayment(): Action
    {
        return Action::make('completePayment')
            ->label(__('Payment complete'))
            ->icon('heroicon-o-banknotes')
            ->color('success')
            ->visible(fn (Order $record): bool => ! $record->usesCourier()
                && (float) $record->due_amount > 0
                && in_array($record->status, [Order::STATUS_DRAFT, Order::STATUS_CONFIRMED, Order::STATUS_PROCESSING], true)
                && self::canUpdate())
            ->modalHeading(__('Payment received'))
            ->modalDescription(fn (Order $record): string => __('Still due: :due. Keep the full amount to complete the payment, or type less to record a part of it.', ['due' => \App\Support\BanglaDigits::numberFormat((float) $record->due_amount, 2)]))
            ->fillForm(fn (Order $record): array => [
                'amount' => (float) $record->due_amount,
                'paid_at' => now()->toDateString(),
            ])
            ->schema([
                TextInput::make('amount')
                    ->label(__('Amount received'))
                    ->numeric()
                    ->prefix('৳')
                    ->minValue(0.01)
                    ->required(),
                Select::make('account_id')
                    ->label(__('Payment Method'))
                    ->options(fn (): array => OrderPayment::accountOptions())
                    ->searchable()
                    ->native(false)
                    ->visible(fn (): bool => OrderPayment::accountOptions() !== [])
                    ->required(fn (): bool => OrderPayment::accountOptions() !== [])
                    ->infoTip(__('The account the payment was received into. Its balance updates automatically.')),
                DatePicker::make('paid_at')
                    ->label(__('Paid on'))
                    ->native(false)
                    ->required(),
                Textarea::make('note')
                    ->label(__('Note'))
                    ->rows(2),
            ])
            ->action(function (Order $record, array $data): void {
                app(OrderDeliveryService::class)->recordPayment(
                    $record,
                    (float) $data['amount'],
                    filled($data['account_id'] ?? null) ? (int) $data['account_id'] : null,
                    $data['note'] ?? null,
                    $data['paid_at'] ?? null,
                );
                $record->refresh();

                Notification::make()
                    ->success()
                    ->title((float) $record->due_amount > 0 ? __('Part payment recorded') : __('Payment complete'))
                    ->body((float) $record->due_amount > 0
                        ? __('Still due: :due.', ['due' => \App\Support\BanglaDigits::numberFormat((float) $record->due_amount, 2)])
                        : null)
                    ->send();
            });
    }

    protected static function recordDeliveryFee(): Action
    {
        return Action::make('recordDeliveryFee')
            ->label(__('Delivery fee we paid'))
            ->icon('heroicon-o-receipt-percent')
            ->color('gray')
            ->visible(fn (Order $record): bool => $record->isInstantDelivery()
                && ! in_array($record->status, [Order::STATUS_CANCELLED, Order::STATUS_RETURNED, Order::STATUS_REFUNDED], true)
                && self::canUpdate())
            ->modalHeading(__('Delivery fee we paid'))
            ->modalDescription(__('Only when the shop paid the rider service. The customer normally pays the rider, so most orders need nothing here. The fee is taken off this order\'s value and is listed under Costs.'))
            ->schema([
                TextInput::make('amount')
                    ->label(__('Fee paid to the rider service'))
                    ->numeric()
                    ->prefix('৳')
                    ->minValue(0.01)
                    ->required(),
                Textarea::make('note')
                    ->label(__('Note'))
                    ->rows(2),
            ])
            ->action(function (Order $record, array $data): void {
                app(OrderDeliveryService::class)->recordShopPaidFee($record, (float) $data['amount'], $data['note'] ?? null);
                $record->refresh();

                Notification::make()->success()->title(__('Delivery fee recorded'))->send();
            });
    }
}
