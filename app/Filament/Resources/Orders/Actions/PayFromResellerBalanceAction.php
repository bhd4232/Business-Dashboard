<?php

namespace App\Filament\Resources\Orders\Actions;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\CourierBooking;
use App\Models\Order;
use App\Services\ResellerCommissionService;
use App\Services\ResellerOwnCourierService;
use App\Support\BanglaDigits;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

/**
 * "Pay from reseller balance" in the ⋯ menu of a reseller's order, on the
 * orders list and the order page (owner request 2026-12-23). The rules are
 * ResellerOwnCourierService::canPayFromBalance() / payFromBalance().
 */
class PayFromResellerBalanceAction
{
    public static function make(): Action
    {
        return Action::make('payFromResellerBalance')
            ->label(__('Pay from reseller balance'))
            ->icon('heroicon-o-wallet')
            ->color('success')
            ->visible(fn (Order $record): bool => $record->reseller_customer_id !== null
                && OrderResource::canEdit($record)
                && app(ResellerOwnCourierService::class)->canPayFromBalance($record))
            ->requiresConfirmation()
            ->modalHeading(__('Pay this order from the reseller\'s balance?'))
            ->modalDescription(fn (Order $record): string => static::describe($record))
            ->action(function (Order $record, Action $action): void {
                try {
                    $voucher = app(ResellerOwnCourierService::class)->payFromBalance($record, auth()->id());
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->title(__('Could not pay from the reseller\'s balance'))
                        ->body(collect($exception->errors())->flatten()->implode(' '))
                        ->danger()
                        ->send();
                    $action->halt();

                    return;
                }

                Notification::make()
                    ->title(__('Paid from the reseller\'s balance'))
                    ->body(__('Voucher :number is now in the reseller\'s portal.', ['number' => $voucher->voucher_number]))
                    ->success()
                    ->send();
                $record->refresh();
            });
    }

    /** What the confirmation says: the amount, the two balances and, for a cash-on-delivery order, what changes. */
    protected static function describe(Order $order): string
    {
        $service = app(ResellerOwnCourierService::class);
        $reseller = $order->reseller;
        $text = [__('Takes :need (products and delivery charge) from the reseller\'s deposit first, then from their earnings, and makes a voucher the reseller sees and can download in their portal. Deposit :deposit, earnings :earnings. A payment the reseller sent that is still waiting is closed.', [
            'need' => BanglaDigits::numberFormat($service->amountFromBalance($order), 2),
            'deposit' => BanglaDigits::numberFormat($reseller ? $service->spendableDeposit($reseller) : 0, 2),
            'earnings' => BanglaDigits::numberFormat($reseller ? max(0.0, app(ResellerCommissionService::class)->balances($reseller)['available']) : 0, 2),
        ])];

        if (! $order->isResellerPrepaid()) {
            $text[] = __('This order becomes zero condition: it is priced at the store rate and nothing is collected from the customer. This cannot be undone here.');

            $booking = $order->latestCourierBooking;

            if ($booking && in_array($booking->status, CourierBooking::ACTIVE_STATUSES, true) && (float) $booking->cod_amount > 0) {
                $text[] = __('The courier was booked to collect :amount. Change it to 0 with the courier, or the customer pays too.', [
                    'amount' => BanglaDigits::numberFormat((float) $booking->cod_amount, 2),
                ]);
            }
        }

        return implode(' ', $text);
    }
}
