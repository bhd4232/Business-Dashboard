<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\ResellerBalanceVoucher;
use App\Models\ResellerDepositEntry;
use App\Models\StorefrontPayment;
use App\Models\StorefrontPaymentMethod;
use App\Models\StorefrontSetting;
use App\Support\MoneyFormatter;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Orders a reseller sends with their own courier (owner's process): the
 * reseller books the parcel with their courier, gives the company the parcel
 * ID and pays the full amount in advance; the company checks the payment,
 * packs the parcel and puts the reseller's parcel ID on it.
 *
 * The advance is a manual StorefrontPayment (sender number + transaction ID,
 * the same as a storefront send-money payment), so it also shows on the
 * admin Payments list. Verifying it records the money in the order's
 * Payments History.
 */
class ResellerOwnCourierService
{
    /** StorefrontPayment::gateway of an advance paid from the reseller's deposit (no transaction to check). */
    public const GATEWAY_DEPOSIT = 'reseller_deposit';

    /** StorefrontPayment::gateway of an advance paid from the reseller's earnings by staff. */
    public const GATEWAY_EARNINGS = 'reseller_earnings';

    /** The note of an order payment made from the reseller's withdrawable earnings (stored, so never translated). */
    public const NOTE_PAID_FROM_EARNINGS = 'Paid from the reseller\'s earnings.';

    /** The "Paid to" choice of a zero-condition order that pays from the reseller's own balance (deposit, then earnings). */
    public const BALANCE = 'balance';

    /** The "Paid to" choice that pays through the store's online payment gateway instead of a send-money number. */
    public const ONLINE = 'online';

    /** StorefrontPayment::gateway values of an advance paid through an online gateway. */
    public const ONLINE_GATEWAYS = ['zinipay' => 'ZiniPay', 'paystation' => 'PayStation'];

    /**
     * Where the gateway sends the reseller back, for the payments started inside returningTo(): the StorX panel's
     * own page instead of the portal's (see Api\V1\Reseller\OrderController). Null: the portal's.
     *
     * @var (\Closure(StorefrontPayment): string)|null
     */
    private static ?\Closure $returnTo = null;

    /**
     * Runs $run with online payments returning to $url($payment), and puts the portal's return page back after.
     *
     * @template T
     *
     * @param  \Closure(StorefrontPayment): string  $url
     * @param  \Closure(): T  $run
     * @return T
     */
    public static function returningTo(\Closure $url, \Closure $run): mixed
    {
        $previous = self::$returnTo;
        self::$returnTo = $url;

        try {
            return $run();
        } finally {
            self::$returnTo = $previous;
        }
    }

    /**
     * The send-money / bank channels a reseller can pay an advance into
     * (owner decision 2026-10-12): the store's manual methods the admin chose
     * in Reseller Settings, plus the methods that exist only for resellers.
     * Until the admin has saved a choice, every active manual store method
     * is offered, as before. A deactivated method is never offered.
     *
     * @return Collection<int, StorefrontPaymentMethod>
     */
    public function paymentMethods(Company $company): Collection
    {
        $chosen = StorefrontSetting::withoutGlobalScopes()
            ->where('company_id', $company->getKey())
            ->where('site_type', StorefrontSetting::SITE_BLADE)
            ->first()
            ?->reseller_payment_method_ids;

        return StorefrontPaymentMethod::withoutGlobalScopes()->withoutTrashed()
            ->where('company_id', $company->getKey())
            ->where('type', StorefrontPaymentMethod::TYPE_MANUAL)
            ->where('is_active', true)
            ->where(function ($query) use ($chosen): void {
                $query->where('reseller_only', true);

                if ($chosen === null) {
                    $query->orWhere('reseller_only', false);
                } else {
                    $query->orWhere(fn ($store) => $store->where('reseller_only', false)->whereIn('id', array_map('intval', $chosen)));
                }
            })
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    /**
     * The online payment gateway the store has switched on and set up
     * (Integrations > Payment Gateway), or null when it has none (owner
     * decision 2026-10-14: whichever gateway is active is offered too).
     */
    public function onlineGateway(Company $company): ?string
    {
        $setting = StorefrontSetting::bladeFor((int) $company->getKey());

        if (! $setting || ! $setting->online_payment_enabled) {
            return null;
        }

        $gateway = $setting->online_payment_gateway ?: 'zinipay';

        return array_key_exists($gateway, self::ONLINE_GATEWAYS)
            && app(PaymentGatewayResolver::class)->isConfigured($setting)
            ? $gateway
            : null;
    }

    /**
     * Everything a reseller can pick under "Paid to": the manual methods,
     * then the active online gateway.
     *
     * @return array<string, string>
     */
    public function paymentOptions(Company $company): array
    {
        $options = $this->paymentMethods($company)
            ->mapWithKeys(fn (StorefrontPaymentMethod $method): array => [
                (string) $method->getKey() => trim($method->name.($method->account_number ? ' — '.$method->account_number : '')),
            ])
            ->all();

        if ($gateway = $this->onlineGateway($company)) {
            $options[self::ONLINE] = __('Pay online (:gateway)', ['gateway' => self::ONLINE_GATEWAYS[$gateway]]);
        }

        return $options;
    }

    /** True when $payment was paid, or is to be paid, through an online gateway. */
    public function isOnline(StorefrontPayment $payment): bool
    {
        return array_key_exists((string) $payment->gateway, self::ONLINE_GATEWAYS);
    }

    /** The online payment the reseller started but has not completed, if any. */
    public function pendingOnlinePayment(Order $order): ?StorefrontPayment
    {
        return $order->resellerAdvancePayments()
            ->where('status', StorefrontPayment::STATUS_PENDING)
            ->whereIn('gateway', array_keys(self::ONLINE_GATEWAYS))
            ->latest('id')
            ->first();
    }

    /** True when the reseller already used $parcelId on another order that is not cancelled. */
    public function parcelIdIsTaken(int $resellerId, string $parcelId, ?int $exceptOrderId = null): bool
    {
        return Order::query()
            ->where('reseller_customer_id', $resellerId)
            ->where('reseller_own_courier', true)
            ->where('reseller_parcel_id', trim($parcelId))
            ->whereNotIn('status', [Order::STATUS_CANCELLED])
            ->when($exceptOrderId, fn ($query) => $query->whereKeyNot($exceptOrderId))
            ->exists();
    }

    /**
     * Records the reseller's advance payment for what is still unpaid: the
     * whole order at first, only the extra after an edit raised the total
     * (owner rule, 2026-10-06), or the rejected part again. Nothing is
     * accepted while payments already waiting or verified cover the total.
     *
     * The reseller may say they sent more (`amount`, blank = exactly what is
     * owed, never less): once verified, the part above the total goes to
     * their deposit (owner rule, 2026-10-06).
     *
     * @param  array{payment_method_id: mixed, sender: string, transaction_id: string, amount?: mixed}  $payment
     * @param  string  $errorPrefix  form path the errors are keyed to
     */
    public function submitPayment(Order $order, array $payment, string $errorPrefix = 'data.'): StorefrontPayment
    {
        abort_unless($order->isResellerPrepaid(), 404);

        if (($payment['payment_method_id'] ?? null) === self::ONLINE) {
            return $this->startOnlinePayment($order, $errorPrefix);
        }

        $methodId = (int) ($payment['payment_method_id'] ?? 0);

        if (! $this->paymentMethods($order->company)->contains(fn (StorefrontPaymentMethod $method): bool => (int) $method->getKey() === $methodId)) {
            throw ValidationException::withMessages([$errorPrefix.'payment_method_id' => __('Choose how you paid.')]);
        }

        return DB::transaction(function () use ($order, $payment, $methodId, $errorPrefix): StorefrontPayment {
            // One reseller payment at a time on an order: a double click never records the payment twice.
            Order::withoutGlobalScopes()->whereKey($order->getKey())->lockForUpdate()->first();

            // An online attempt that was never completed gives way to this one.
            $this->replaceOnlineAttempts($order);

            $owed = $this->outstandingAmount($order);

            if ($owed <= 0) {
                throw ValidationException::withMessages([$errorPrefix.'transaction_id' => __('A payment for this order is already waiting or verified.')]);
            }

            $amount = filled($payment['amount'] ?? null) ? round((float) $payment['amount'], 2) : $owed;

            if ($amount < $owed) {
                throw ValidationException::withMessages([$errorPrefix.'amount' => __('Send at least :amount.', ['amount' => MoneyFormatter::number($owed)])]);
            }

            return StorefrontPayment::query()->create([
                'company_id' => $order->company_id,
                'order_id' => $order->getKey(),
                'gateway' => StorefrontPaymentMethod::TYPE_MANUAL,
                'storefront_payment_method_id' => $methodId,
                'purpose' => StorefrontPayment::PURPOSE_RESELLER_ADVANCE,
                'amount' => $amount,
                'status' => StorefrontPayment::STATUS_PENDING,
                'payment_method' => trim($payment['sender']),
                'transaction_id' => trim($payment['transaction_id']),
            ]);
        });
    }

    /**
     * Starts an online payment of what is still owed on $order: a hosted
     * invoice at the store's active gateway. The payment waits (pending)
     * until the gateway confirms it -- on the reseller's return or by its
     * webhook -- and is then recorded without staff checking it. An earlier
     * online attempt that never completed is replaced. The page URL to send
     * the reseller to is kept in the payment's payload.
     */
    public function startOnlinePayment(Order $order, string $errorPrefix = 'data.'): StorefrontPayment
    {
        $company = Company::query()->withoutGlobalScopes()->findOrFail($order->company_id);
        $gateway = $this->onlineGateway($company);
        $setting = StorefrontSetting::bladeFor((int) $company->getKey());

        if (! $gateway || ! $setting) {
            throw ValidationException::withMessages([$errorPrefix.'payment_method_id' => __('Online payment is not available. Choose a send-money number.')]);
        }

        $payment = DB::transaction(function () use ($order, $gateway, $errorPrefix): StorefrontPayment {
            // One reseller payment at a time on an order.
            Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            $this->replaceOnlineAttempts($order);

            $owed = $this->outstandingAmount($order);

            if ($owed <= 0) {
                throw ValidationException::withMessages([$errorPrefix.'transaction_id' => __('A payment for this order is already waiting or verified.')]);
            }

            return StorefrontPayment::query()->create([
                'company_id' => $order->company_id,
                'order_id' => $order->getKey(),
                'gateway' => $gateway,
                'purpose' => StorefrontPayment::PURPOSE_RESELLER_ADVANCE,
                'amount' => $owed,
                'status' => StorefrontPayment::STATUS_PENDING,
            ]);
        });

        $reseller = Customer::withoutGlobalScopes()->findOrFail($order->reseller_customer_id);
        $returnUrl = self::$returnTo
            ? (self::$returnTo)($payment)
            : URL::temporarySignedRoute('reseller.portal.orders.payment-return', now()->addHour(), ['payment' => $payment]);
        // The gateway calls the webhook on the store's own domain: the portal host serves only the portal.
        $webhookPath = route($gateway.'.webhook', $payment, false);
        $webhookUrl = filled($company->domain) ? 'https://'.$company->domain.$webhookPath : url($webhookPath);

        try {
            $created = app(PaymentGatewayResolver::class)->byKey($gateway)->createPayment(
                $setting,
                (float) $payment->amount,
                (string) $reseller->name,
                $reseller->email,
                (string) $reseller->phone,
                (string) ($reseller->address ?: 'N/A'),
                $returnUrl,
                $returnUrl,
                $webhookUrl,
                $payment->getKey().'-'.Str::random(10),
                ['payment_id' => $payment->getKey(), 'purpose' => StorefrontPayment::PURPOSE_RESELLER_ADVANCE],
            );
        } catch (\Throwable $exception) {
            $payment->update(['status' => StorefrontPayment::STATUS_FAILED, 'payload' => ['error' => $exception->getMessage()]]);
            Log::warning('Reseller online advance could not be started', ['payment' => $payment->getKey(), 'error' => $exception->getMessage()]);

            throw ValidationException::withMessages([$errorPrefix.'payment_method_id' => __('The secure payment page could not be opened. Please try again.')]);
        }

        try {
            $payment->update(['invoice_id' => $created['invoice_id'], 'payload' => ['payment_url' => $created['payment_url']]]);
        } catch (UniqueConstraintViolationException $exception) {
            // The gateway handed out an invoice another payment already holds (audit SEC-02).
            // refresh(): drop the unsaved invoice id, or this update would try to save it again.
            $payment->refresh()->update(['status' => StorefrontPayment::STATUS_FAILED, 'payload' => ['error' => 'The gateway invoice is already used by another payment.']]);
            Log::warning('Reseller online advance got a reused gateway invoice', ['payment' => $payment->getKey()]);

            throw ValidationException::withMessages([$errorPrefix.'payment_method_id' => __('The secure payment page could not be opened. Please try again.')]);
        }

        return $payment->refresh();
    }

    /** Online payments the reseller started and never completed are closed, so a new payment can be made. */
    protected function replaceOnlineAttempts(Order $order): void
    {
        $order->resellerAdvancePayments()
            ->reorder()
            ->where('status', StorefrontPayment::STATUS_PENDING)
            ->whereIn('gateway', array_keys(self::ONLINE_GATEWAYS))
            ->update(['status' => StorefrontPayment::STATUS_FAILED, 'payload' => json_encode(['replaced' => true])]);
    }

    /**
     * Enters an online advance the gateway confirmed in the order's Payments
     * History, once (called by StorefrontPaymentService when it marks the
     * payment completed), and credits anything above the total to the
     * reseller's deposit. Does nothing for any other payment.
     */
    public function recordOnlinePayment(StorefrontPayment $payment): void
    {
        if ($payment->purpose !== StorefrontPayment::PURPOSE_RESELLER_ADVANCE || ! $this->isOnline($payment)) {
            return;
        }

        $context = app(CompanyContext::class);
        $previous = $context->company();
        $context->set(Company::query()->withoutGlobalScopes()->findOrFail($payment->company_id));

        try {
            DB::transaction(function () use ($payment): void {
                $payment = StorefrontPayment::withoutGlobalScopes()->lockForUpdate()->findOrFail($payment->getKey());

                // The note carries the payment's id, so a repeated call (the
                // return and the webhook both arrive) enters it only once.
                $marker = '[payment #'.$payment->getKey().']';

                if ($payment->status !== StorefrontPayment::STATUS_COMPLETED
                    || OrderPayment::query()->where('order_id', $payment->order_id)->where('note', 'like', '%'.$marker.'%')->exists()) {
                    return;
                }

                $order = Order::withoutGlobalScopes()->findOrFail($payment->order_id);

                $orderPayment = OrderPayment::query()->create([
                    'company_id' => $payment->company_id,
                    'order_id' => $order->getKey(),
                    'type' => OrderPayment::TYPE_ADVANCE,
                    'method' => 'other',
                    'amount' => $payment->amount,
                    'note' => trim('Reseller advance paid online ('.(self::ONLINE_GATEWAYS[$payment->gateway] ?? $payment->gateway).'). '
                        .($payment->payment_method ? $payment->payment_method.', ' : '')
                        .'transaction '.$payment->transaction_id.' '.$marker),
                ]);

                $this->creditOverpayment($order, $payment);

                // The staff hear that the money arrived, once this transaction is committed.
                app(OnlinePaymentAlertService::class)->afterCommit($orderPayment);
            });
        } finally {
            $context->set($previous);
        }
    }

    /**
     * Staff confirmed the money arrived: the payment is marked completed and
     * entered in the order's Payments History (into $accountId when the
     * company keeps money accounts), so the order shows as paid.
     *
     * $received is what actually arrived when it differs from what the
     * reseller said. Whatever the verified payments hold above the order's
     * total is credited to the reseller's deposit.
     */
    public function verifyPayment(StorefrontPayment $payment, ?int $accountId = null, ?float $received = null): void
    {
        DB::transaction(function () use ($payment, $accountId, $received): void {
            $payment = StorefrontPayment::query()->lockForUpdate()->findOrFail($payment->getKey());

            if ($payment->purpose !== StorefrontPayment::PURPOSE_RESELLER_ADVANCE || $payment->status !== StorefrontPayment::STATUS_PENDING) {
                return;
            }

            if ($received !== null && round($received, 2) <= 0) {
                throw ValidationException::withMessages(['amount' => __('Enter the amount received.')]);
            }

            $payment->update([
                'status' => StorefrontPayment::STATUS_COMPLETED,
                'amount' => $received !== null ? round($received, 2) : $payment->amount,
            ]);

            OrderPayment::query()->create([
                'company_id' => $payment->company_id,
                'order_id' => $payment->order_id,
                'type' => OrderPayment::TYPE_ADVANCE,
                'method' => 'mobile_banking',
                'account_id' => $accountId,
                'amount' => $payment->amount,
                'note' => trim('Reseller advance payment. '
                    .($payment->paymentMethod?->name ? $payment->paymentMethod->name.', ' : '')
                    .'sender '.$payment->payment_method.', transaction '.$payment->transaction_id),
            ]);

            $this->creditOverpayment($payment->order()->firstOrFail(), $payment);
        });
    }

    /** What the reseller has in their deposit: credited overpayments minus what later orders used. */
    public function depositBalance(Customer $reseller): float
    {
        return round((float) ResellerDepositEntry::withoutGlobalScopes()
            ->where('company_id', $reseller->company_id)
            ->where('customer_id', $reseller->getKey())
            ->sum('amount'), 2);
    }

    /** The part of the deposit an order can use: never anything while a return charge has left it below zero. */
    public function spendableDeposit(Customer $reseller): float
    {
        return max(0.0, $this->depositBalance($reseller));
    }

    /**
     * Pays what is still owed on $order from the reseller's deposit (owner
     * rule: the deposit is used on their next orders), as a payment that
     * needs no checking. Returns the amount used.
     */
    public function applyDeposit(Order $order): float
    {
        if (! $order->isResellerPrepaid() || ! $order->reseller_customer_id) {
            return 0.0;
        }

        return DB::transaction(function () use ($order): float {
            // One reseller's deposit is used by one order at a time.
            $reseller = Customer::withoutGlobalScopes()->lockForUpdate()->findOrFail($order->reseller_customer_id);
            $used = min($this->spendableDeposit($reseller), $this->outstandingAmount($order));

            if ($used <= 0) {
                return 0.0;
            }

            $payment = StorefrontPayment::query()->create([
                'company_id' => $order->company_id,
                'order_id' => $order->getKey(),
                'gateway' => self::GATEWAY_DEPOSIT,
                'purpose' => StorefrontPayment::PURPOSE_RESELLER_ADVANCE,
                'amount' => $used,
                'status' => StorefrontPayment::STATUS_COMPLETED,
                'payment_method' => 'Deposit',
            ]);

            ResellerDepositEntry::query()->create([
                'company_id' => $order->company_id,
                'customer_id' => $reseller->getKey(),
                'order_id' => $order->getKey(),
                'storefront_payment_id' => $payment->getKey(),
                'type' => ResellerDepositEntry::TYPE_USED,
                'amount' => -$used,
                'note' => 'Used for order '.$order->order_number,
            ]);

            // No account: this money already arrived with the earlier
            // order's payment, into that payment's account.
            OrderPayment::query()->create([
                'company_id' => $order->company_id,
                'order_id' => $order->getKey(),
                'type' => OrderPayment::TYPE_ADVANCE,
                'method' => OrderPayment::METHOD_RESELLER_BALANCE,
                'amount' => $used,
                'note' => 'Paid from the reseller\'s deposit.',
            ]);

            $order->unsetRelation('resellerAdvancePayments');

            return $used;
        });
    }

    /**
     * True when staff may pay $order from the reseller's balance (owner
     * request 2026-12-23: on any reseller order, not only zero condition).
     * A prepaid order (zero condition, own courier) qualifies while part of
     * it is unpaid. A cash-on-delivery order qualifies unless the goods came
     * back (wholly or partly) or its store cost is already held from the
     * balance. A handed-over one also qualifies (the courier may have been
     * told to collect nothing), but needs staff to confirm that: see
     * needsNothingCollectedConfirmation().
     */
    public function canPayFromBalance(Order $order): bool
    {
        if ($order->reseller_customer_id === null
            || in_array($order->status, [Order::STATUS_CANCELLED, Order::STATUS_RETURNED, Order::STATUS_REFUNDED], true)) {
            return false;
        }

        if ($order->isResellerPrepaid()) {
            return $this->unpaidAmount($order) > 0;
        }

        return ! in_array($order->delivery_status, [
            CourierBooking::STATUS_PARTIAL_DELIVERED,
            CourierBooking::STATUS_RETURNED,
        ], true)
            && (float) $order->total_amount > 0
            && ! $this->hasOpenCostVoucher($order);
    }

    /**
     * True for a cash-on-delivery order the customer already has: its money
     * may have been collected, so paying it from the balance too would charge
     * the reseller twice unless staff confirm that nothing was collected.
     */
    public function needsNothingCollectedConfirmation(Order $order): bool
    {
        return ! $order->isResellerPrepaid()
            && ($order->status === Order::STATUS_COMPLETED || $order->delivery_status === CourierBooking::STATUS_DELIVERED);
    }

    /**
     * What paying $order from the balance takes: what is unpaid on a prepaid
     * order; on a cash-on-delivery one the reseller's (store) price of the
     * products plus the order's delivery charge, VAT and packaging charge.
     */
    public function amountFromBalance(Order $order): float
    {
        if ($order->isResellerPrepaid()) {
            return $this->unpaidAmount($order);
        }

        return round($this->storeCost($order)['total'] + (float) $order->vat + (float) $order->packaging_fee, 2);
    }

    /**
     * Turns a cash-on-delivery reseller order into a zero-condition one, so
     * every zero-condition rule applies from here on: the lines are priced at
     * the store rate (the reseller's own sale rate stays on the line for the
     * customer's invoice), no profit is booked, nothing is collected on
     * delivery, and cancel / return give the money back the same way. Only
     * called inside payFromBalance()'s transaction, so a refusal there undoes it.
     */
    protected function makeZeroCondition(Order $order): void
    {
        if (OrderPayment::withoutGlobalScopes()->where('order_id', $order->getKey())->exists()) {
            throw ValidationException::withMessages(['order' => __('Money is already recorded on this order, so it cannot be paid from the reseller\'s balance.')]);
        }

        $items = $order->items()->get();

        if ($items->contains(fn ($item): bool => $item->reseller_base_price === null)) {
            throw ValidationException::withMessages(['order' => __('A product on this order has no store rate, so the amount to take is not known.')]);
        }

        // A discount is the reseller's own (owner rule): it never comes off what the store gets.
        $order->forceFill(['reseller_zero_condition' => true, 'discount' => 0])->save();

        foreach ($items as $item) {
            $item->setRelation('order', $order);
            $item->forceFill([
                'reseller_retail_price' => $item->reseller_retail_price ?? $item->unit_price,
                'unit_price' => $item->reseller_base_price,
            ])->save();
        }

        app(OrderWorkflowService::class)->sync($order);
        $order->refresh();
        app(ResellerCommissionService::class)->sync($order);
    }

    /** What of $order's total is not covered by verified payments (payments still waiting do not count). */
    public function unpaidAmount(Order $order): float
    {
        return max(0.0, round((float) $order->total_amount - $this->verifiedAmount($order), 2));
    }

    /** What the reseller can be charged for orders: the deposit, then the earnings that can still be withdrawn. */
    public function balanceAvailable(Customer $reseller): float
    {
        return round($this->spendableDeposit($reseller) + max(0.0, app(ResellerCommissionService::class)->balances($reseller)['available']), 2);
    }

    /**
     * Staff pays a reseller's order from the reseller's own balance (owner
     * request 2026-11-13; any reseller order since 2026-12-23 -- a
     * cash-on-delivery one first becomes zero condition): what the products and the delivery
     * charge still cost is taken from the deposit first, then from the
     * earnings that can be withdrawn. A payment the reseller sent that is
     * still waiting is closed. The order shows as paid, and a voucher (the
     * reseller's payment receipt) is made for the reseller's portal. Nothing
     * is taken when the two balances together do not cover it.
     */
    public function payFromBalance(Order $order, ?int $userId = null, bool $nothingCollected = false): ResellerBalanceVoucher
    {
        if (! $order->reseller_customer_id) {
            throw ValidationException::withMessages(['order' => __('Only a reseller order can be paid from the reseller\'s balance.')]);
        }

        return Cache::lock('reseller-payout:'.$order->reseller_customer_id, 10)->block(5, fn (): ResellerBalanceVoucher => DB::transaction(function () use ($order, $userId, $nothingCollected): ResellerBalanceVoucher {
            $reseller = Customer::withoutGlobalScopes()->lockForUpdate()->findOrFail($order->reseller_customer_id);
            $order = Order::withoutGlobalScopes()->lockForUpdate()->findOrFail($order->getKey());

            if (! $this->canPayFromBalance($order)) {
                throw ValidationException::withMessages(['order' => __('This order has nothing left to pay from the balance.')]);
            }

            if (! $order->isResellerPrepaid()) {
                $handedOver = $this->needsNothingCollectedConfirmation($order);

                if ($handedOver && ! $nothingCollected) {
                    throw ValidationException::withMessages(['nothing_collected' => __('The customer already has this order. Confirm that no money was collected from them.')]);
                }

                $this->makeZeroCondition($order);

                // The delivered booking still says what it was booked to collect; record that nothing was.
                if ($handedOver && ($booking = $order->latestCourierBooking) && $booking->status === CourierBooking::STATUS_DELIVERED) {
                    app(CourierService::class)->recordCodChange($booking, 0);
                }
            }

            $need = $this->unpaidAmount($order);
            $depositPart = min($this->spendableDeposit($reseller), $need);
            $earningsPart = round($need - $depositPart, 2);
            $earningsAvailable = max(0.0, app(ResellerCommissionService::class)->balances($reseller)['available']);

            if ($earningsPart > $earningsAvailable) {
                throw ValidationException::withMessages(['order' => __('The reseller\'s balance is not enough: :need needed, :have available (deposit and earnings together).', [
                    'need' => MoneyFormatter::number($need),
                    'have' => MoneyFormatter::number($this->balanceAvailable($reseller)),
                ])]);
            }

            // What the reseller sent and is still waiting is replaced by this payment.
            $order->resellerAdvancePayments()->reorder()
                ->where('status', StorefrontPayment::STATUS_PENDING)
                ->update(['status' => StorefrontPayment::STATUS_FAILED, 'payload' => json_encode(['replaced_by_balance' => true])]);

            $fromDeposit = $depositPart > 0 ? $this->applyDeposit($order) : 0.0;
            $fromEarnings = round($need - $fromDeposit, 2);

            if ($fromEarnings > 0) {
                StorefrontPayment::query()->create([
                    'company_id' => $order->company_id,
                    'order_id' => $order->getKey(),
                    'gateway' => self::GATEWAY_EARNINGS,
                    'purpose' => StorefrontPayment::PURPOSE_RESELLER_ADVANCE,
                    'amount' => $fromEarnings,
                    'status' => StorefrontPayment::STATUS_COMPLETED,
                    'payment_method' => 'Earnings',
                ]);

                OrderPayment::query()->create([
                    'company_id' => $order->company_id,
                    'order_id' => $order->getKey(),
                    'type' => OrderPayment::TYPE_ADVANCE,
                    'method' => OrderPayment::METHOD_RESELLER_BALANCE,
                    'amount' => $fromEarnings,
                    'note' => self::NOTE_PAID_FROM_EARNINGS,
                ]);
            }

            $delivery = min(round((float) $order->shipping_fee, 2), $need);

            $voucher = ResellerBalanceVoucher::query()->create([
                'company_id' => $order->company_id,
                'customer_id' => $reseller->getKey(),
                'order_id' => $order->getKey(),
                'voucher_number' => ResellerBalanceVoucher::nextNumber((int) $order->company_id),
                'product_amount' => round($need - $delivery, 2),
                'delivery_charge' => $delivery,
                'from_deposit' => $fromDeposit,
                'from_earnings' => $fromEarnings,
                'created_by' => $userId,
            ]);

            app(AuditLogService::class)->record('reseller_order_paid_from_balance', $order, null, [
                'voucher' => $voucher->voucher_number,
                'from_deposit' => $fromDeposit,
                'from_earnings' => $fromEarnings,
            ]);

            $order->unsetRelation('resellerAdvancePayments');

            $this->notifyBalance(ResellerNotificationService::EVENT_BALANCE_TAKEN, $reseller, $voucher);

            return $voucher;
        }));
    }

    /**
     * What a cash-on-delivery reseller $order costs the reseller at the
     * store: their (store) price of the products plus the delivery charge.
     *
     * @return array{products: float, delivery: float, total: float}
     */
    public function storeCost(Order $order): array
    {
        $products = round((float) $order->items()->get()->sum(
            fn ($item): float => $item->reseller_base_price === null ? 0.0 : (float) $item->reseller_base_price * (int) $item->quantity
        ), 2);
        $delivery = round((float) $order->shipping_fee, 2);

        return ['products' => $products, 'delivery' => $delivery, 'total' => round($products + $delivery, 2)];
    }

    /** True while staff's cost payment of $order is still held (it is not given back yet). */
    public function hasOpenCostVoucher(Order $order): bool
    {
        return ResellerBalanceVoucher::withoutGlobalScopes()
            ->where('order_id', $order->getKey())
            ->where('is_cod', true)
            ->get()
            ->contains(fn (ResellerBalanceVoucher $voucher): bool => $voucher->isOpenCost());
    }

    /**
     * Staff may take the store cost of a cash-on-delivery reseller order
     * from the reseller's balance: a running order that is not booked with a
     * courier yet and whose cost was not taken already.
     */
    public function canTakeCostFromBalance(Order $order): bool
    {
        return $order->reseller_customer_id !== null
            && ! $order->reseller_zero_condition
            && ! $order->reseller_own_courier
            && $order->delivery_status === CourierBooking::STATUS_NOT_BOOKED
            && ! in_array($order->status, [Order::STATUS_CANCELLED, Order::STATUS_RETURNED, Order::STATUS_REFUNDED, Order::STATUS_COMPLETED], true)
            && ! $this->isBookedWithCourier($order)
            && ! ResellerBalanceVoucher::withoutGlobalScopes()->where('order_id', $order->getKey())->where('is_cod', true)->exists()
            && $this->storeCost($order)['total'] > 0;
    }

    /**
     * Staff take the store cost of a cash-on-delivery reseller order (owner
     * request 2026-11-14) -- the reseller's price of the products and the
     * delivery charge -- from the reseller's deposit first, then their
     * earnings, before the parcel is booked. The order stays cash on
     * delivery. The cost is given back (returnCostToBalance()) when the
     * order is delivered, cancelled or returned, so what the reseller keeps
     * is their margin, which is paid as before once delivered. A voucher is
     * made. Nothing is taken when the balance does not cover it.
     */
    public function takeCostFromBalance(Order $order, ?int $userId = null): ResellerBalanceVoucher
    {
        return Cache::lock('reseller-payout:'.$order->reseller_customer_id, 10)->block(5, fn (): ResellerBalanceVoucher => DB::transaction(function () use ($order, $userId): ResellerBalanceVoucher {
            $reseller = Customer::withoutGlobalScopes()->lockForUpdate()->findOrFail($order->reseller_customer_id);
            $order = Order::withoutGlobalScopes()->lockForUpdate()->findOrFail($order->getKey());

            if (! $this->canTakeCostFromBalance($order)) {
                throw ValidationException::withMessages(['order' => __('The cost of this order cannot be taken from the reseller\'s balance.')]);
            }

            $cost = $this->storeCost($order);
            $depositPart = min($this->spendableDeposit($reseller), $cost['total']);
            $earningsPart = round($cost['total'] - $depositPart, 2);

            if ($earningsPart > max(0.0, app(ResellerCommissionService::class)->balances($reseller)['available'])) {
                throw ValidationException::withMessages(['order' => __('The reseller\'s balance is not enough: :need needed, :have available (deposit and earnings together).', [
                    'need' => MoneyFormatter::number($cost['total']),
                    'have' => MoneyFormatter::number($this->balanceAvailable($reseller)),
                ])]);
            }

            if ($depositPart > 0) {
                ResellerDepositEntry::query()->create([
                    'company_id' => $order->company_id,
                    'customer_id' => $reseller->getKey(),
                    'order_id' => $order->getKey(),
                    'type' => ResellerDepositEntry::TYPE_USED,
                    'amount' => -$depositPart,
                    'note' => 'Store cost of order '.$order->order_number.' (cash on delivery)',
                    'created_by' => $userId,
                ]);
            }

            $voucher = ResellerBalanceVoucher::query()->create([
                'company_id' => $order->company_id,
                'customer_id' => $reseller->getKey(),
                'order_id' => $order->getKey(),
                'is_cod' => true,
                'voucher_number' => ResellerBalanceVoucher::nextNumber((int) $order->company_id),
                'product_amount' => $cost['products'],
                'delivery_charge' => $cost['delivery'],
                'from_deposit' => $depositPart,
                'from_earnings' => $earningsPart,
                'created_by' => $userId,
            ]);

            app(AuditLogService::class)->record('reseller_order_cost_taken_from_balance', $order, null, [
                'voucher' => $voucher->voucher_number,
                'from_deposit' => $depositPart,
                'from_earnings' => $earningsPart,
            ]);

            $this->notifyBalance(ResellerNotificationService::EVENT_BALANCE_TAKEN, $reseller, $voucher);

            return $voucher;
        }));
    }

    /**
     * Gives back the store cost taken for a cash-on-delivery order once the
     * order is delivered (the margin is then paid as commission), cancelled
     * or returned: the deposit part goes back to the deposit, the earnings
     * part to the earnings. Safe to call again. Returns the amount given back now.
     */
    public function returnCostToBalance(Order $order): float
    {
        if (! $order->reseller_customer_id) {
            return 0.0;
        }

        return DB::transaction(function () use ($order): float {
            $back = 0.0;

            foreach (ResellerBalanceVoucher::withoutGlobalScopes()->lockForUpdate()->where('order_id', $order->getKey())->where('is_cod', true)->get() as $voucher) {
                $deposit = round((float) $voucher->from_deposit - (float) $voucher->deposit_returned, 2);
                $earnings = round((float) $voucher->from_earnings - (float) $voucher->earnings_returned, 2);

                if ($deposit > 0) {
                    ResellerDepositEntry::query()->create([
                        'company_id' => $order->company_id,
                        'customer_id' => $order->reseller_customer_id,
                        'order_id' => $order->getKey(),
                        'type' => ResellerDepositEntry::TYPE_REFUND,
                        'amount' => $deposit,
                        'note' => 'Store cost of order '.$order->order_number.' given back',
                    ]);
                }

                if ($deposit > 0 || $earnings > 0) {
                    $voucher->update([
                        'deposit_returned' => $voucher->from_deposit,
                        'earnings_returned' => $voucher->from_earnings,
                    ]);
                    $back += max(0.0, $deposit) + max(0.0, $earnings);

                    if ($reseller = Customer::withoutGlobalScopes()->find($order->reseller_customer_id)) {
                        $this->notifyBalance(ResellerNotificationService::EVENT_BALANCE_RETURNED, $reseller, $voucher);
                    }
                }
            }

            return round($back, 2);
        });
    }

    /**
     * The reseller changed a cash-on-delivery order whose store cost is
     * held from their balance (owner request 2026-11-15): the held amount
     * follows the new cost. A higher cost takes the extra from the deposit
     * first, then the earnings, and refuses the change when the balance does
     * not cover it; a lower one gives the difference back, to the earnings
     * first, then the deposit. The same voucher is corrected, no new one is
     * made. Returns the change of the held amount (+ taken, - given back).
     */
    public function resettleHeldCost(Order $order): float
    {
        return DB::transaction(function () use ($order): float {
            $voucher = ResellerBalanceVoucher::withoutGlobalScopes()->lockForUpdate()
                ->where('order_id', $order->getKey())->where('customer_id', $order->reseller_customer_id)->where('is_cod', true)->get()
                ->first(fn (ResellerBalanceVoucher $voucher): bool => $voucher->isOpenCost());

            if (! $voucher) {
                return 0.0;
            }

            $reseller = Customer::withoutGlobalScopes()->lockForUpdate()->findOrFail($order->reseller_customer_id);
            $cost = $this->storeCost($order);
            $heldDeposit = round((float) $voucher->from_deposit - (float) $voucher->deposit_returned, 2);
            $heldEarnings = round((float) $voucher->from_earnings - (float) $voucher->earnings_returned, 2);
            $diff = round($cost['total'] - $heldDeposit - $heldEarnings, 2);
            $depositChange = 0.0;
            $earningsChange = 0.0;

            if ($diff > 0) {
                $depositChange = min($this->spendableDeposit($reseller), $diff);
                $earningsChange = round($diff - $depositChange, 2);

                if ($earningsChange > max(0.0, app(ResellerCommissionService::class)->balances($reseller)['available'])) {
                    throw ValidationException::withMessages(['data.items' => __('This change costs :need more at the store, but your balance has only :have (deposit and earnings together). Add to your deposit or contact the store.', [
                        'need' => MoneyFormatter::number($diff),
                        'have' => MoneyFormatter::number($this->balanceAvailable($reseller)),
                    ])]);
                }
            } elseif ($diff < 0) {
                $earningsChange = -min($heldEarnings, -$diff);
                $depositChange = round($diff - $earningsChange, 2);
            }

            if ($depositChange != 0.0) {
                ResellerDepositEntry::query()->create([
                    'company_id' => $order->company_id,
                    'customer_id' => $reseller->getKey(),
                    'order_id' => $order->getKey(),
                    'type' => $depositChange > 0 ? ResellerDepositEntry::TYPE_USED : ResellerDepositEntry::TYPE_REFUND,
                    'amount' => -$depositChange,
                    'note' => 'Store cost of order '.$order->order_number.' changed by the reseller',
                ]);
            }

            $voucher->update([
                'product_amount' => $cost['products'],
                'delivery_charge' => $cost['delivery'],
                'from_deposit' => round((float) $voucher->from_deposit + $depositChange, 2),
                'from_earnings' => round((float) $voucher->from_earnings + $earningsChange, 2),
            ]);

            if ($diff != 0.0) {
                app(AuditLogService::class)->record('reseller_order_cost_changed_with_order', $order, null, [
                    'voucher' => $voucher->voucher_number,
                    'deposit_change' => $depositChange,
                    'earnings_change' => $earningsChange,
                ]);
            }

            return $diff;
        });
    }

    /**
     * Whether the reseller's balance can carry a change that makes the held store cost of $order become
     * $newCost (the deposit first, then the earnings). Null when it can; otherwise what is needed and what there is.
     * Nothing is changed. Used before staff's edit is saved, so a change the balance cannot cover is refused.
     *
     * @return array{need: float, have: float}|null
     */
    public function heldCostShortfall(Order $order, float $newCost): ?array
    {
        $voucher = ResellerBalanceVoucher::withoutGlobalScopes()
            ->where('order_id', $order->getKey())->where('customer_id', $order->reseller_customer_id)->where('is_cod', true)->get()
            ->first(fn (ResellerBalanceVoucher $voucher): bool => $voucher->isOpenCost());
        $reseller = $voucher ? Customer::withoutGlobalScopes()->find($order->reseller_customer_id) : null;

        if (! $voucher || ! $reseller) {
            return null;
        }

        $held = round((float) $voucher->from_deposit - (float) $voucher->deposit_returned + (float) $voucher->from_earnings - (float) $voucher->earnings_returned, 2);
        $diff = round($newCost - $held, 2);

        if ($diff <= 0) {
            return null;
        }

        $earningsPart = round($diff - min($this->spendableDeposit($reseller), $diff), 2);

        return $earningsPart > max(0.0, app(ResellerCommissionService::class)->balances($reseller)['available'])
            ? ['need' => $diff, 'have' => $this->balanceAvailable($reseller)]
            : null;
    }

    /**
     * A cancelled order has given back what it took from the reseller's balance (refundDeposit(), refundEarnings()):
     * the reseller is told once per voucher, with the amount that came back to them (owner request 2026-11-18).
     */
    public function notifyCancelRefund(Order $order): void
    {
        $reseller = $order->reseller_customer_id ? Customer::withoutGlobalScopes()->find($order->reseller_customer_id) : null;

        if (! $reseller) {
            return;
        }

        foreach (ResellerBalanceVoucher::withoutGlobalScopes()->where('order_id', $order->getKey())->get() as $voucher) {
            if (round((float) $voucher->deposit_returned + (float) $voucher->earnings_returned, 2) > 0) {
                $this->notifyBalance(ResellerNotificationService::EVENT_BALANCE_RETURNED, $reseller, $voucher);
            }
        }
    }

    /** The SMS to the reseller about money taken from, or given back to, their balance (once per voucher). */
    protected function notifyBalance(string $event, Customer $reseller, ResellerBalanceVoucher $voucher): void
    {
        app(ResellerNotificationService::class)->notify($event, $reseller, (int) $voucher->getKey(), 'voucher-'.$voucher->getKey());
    }

    /**
     * A cancelled order gives back what staff took from the reseller's
     * earnings for it (the deposit part goes back through refundDeposit()).
     * Safe to call again. Returns the amount given back now.
     */
    public function refundEarnings(Order $order): float
    {
        if (! $order->reseller_customer_id || $order->status !== Order::STATUS_CANCELLED) {
            return 0.0;
        }

        return DB::transaction(function () use ($order): float {
            // Same lock as refundDeposit(): one change of the reseller's balance at a time.
            Customer::withoutGlobalScopes()->lockForUpdate()->find($order->reseller_customer_id);

            $back = 0.0;
            $left = $this->openBalance($order)['earnings'];

            foreach (ResellerBalanceVoucher::withoutGlobalScopes()->lockForUpdate()->where('order_id', $order->getKey())->get() as $voucher) {
                $give = min(round((float) $voucher->from_earnings - (float) $voucher->earnings_returned, 2), $left);

                if ($give > 0) {
                    $voucher->update(['earnings_returned' => round((float) $voucher->earnings_returned + $give, 2)]);
                    $back += $give;
                    $left = round($left - $give, 2);
                }
            }

            return round($back, 2);
        });
    }

    /**
     * What $order still holds of the reseller's own balance: the part taken from their deposit and the part taken
     * from their earnings, without what already came back.
     *
     * Money credited back out of the order while it ran (it was paid above its total, or the reseller lowered it) is
     * counted once: it comes out of the money the reseller sent first, then out of the deposit's part, then out of
     * the earnings' part. Without the last step a cancelled order that was paid from the earnings and lowered gave
     * back more than it had taken.
     *
     * @return array{deposit: float, earnings: float}
     */
    public function openBalance(Order $order): array
    {
        $entries = ResellerDepositEntry::withoutGlobalScopes()
            ->where('company_id', $order->company_id)
            ->where('order_id', $order->getKey());
        $used = -(float) (clone $entries)->where('type', ResellerDepositEntry::TYPE_USED)->sum('amount');
        $returned = (float) (clone $entries)->where('type', ResellerDepositEntry::TYPE_REFUND)->sum('amount');
        $deposit = round($used - $returned, 2);
        $earnings = (float) ResellerBalanceVoucher::withoutGlobalScopes()
            ->where('order_id', $order->getKey())
            ->selectRaw('COALESCE(SUM(from_earnings - earnings_returned), 0) as total')
            ->value('total');
        $sent = (float) $order->resellerAdvancePayments()
            ->where('status', StorefrontPayment::STATUS_COMPLETED)
            ->whereNotIn('gateway', [self::GATEWAY_DEPOSIT, self::GATEWAY_EARNINGS])
            ->sum('amount');
        $credited = max(0.0, round($this->creditedFrom($order) - $sent, 2));

        return [
            'deposit' => max(0.0, round($deposit - $credited, 2)),
            'earnings' => max(0.0, round($earnings - max(0.0, $credited - max(0.0, $deposit)), 2)),
        ];
    }

    /**
     * A cancelled order gives back what it took from the reseller's deposit
     * (owner rule, 2026-10-12). Only the part paid from the deposit returns
     * this way: money the reseller sent to the store is never refunded
     * automatically. Safe to call again -- it only returns what has not
     * come back yet. Returns the amount returned now.
     */
    public function refundDeposit(Order $order): float
    {
        if (! $order->isResellerPrepaid() || ! $order->reseller_customer_id || $order->status !== Order::STATUS_CANCELLED) {
            return 0.0;
        }

        return DB::transaction(function () use ($order): float {
            // Same lock as applyDeposit(): one deposit change at a time.
            if (! Customer::withoutGlobalScopes()->lockForUpdate()->find($order->reseller_customer_id)) {
                return 0.0;
            }

            // Without what was credited back while the order ran, so nothing returns a second time.
            $back = $this->openBalance($order)['deposit'];

            if ($back <= 0) {
                return 0.0;
            }

            ResellerDepositEntry::query()->create([
                'company_id' => $order->company_id,
                'customer_id' => $order->reseller_customer_id,
                'order_id' => $order->getKey(),
                'type' => ResellerDepositEntry::TYPE_REFUND,
                'amount' => $back,
                'note' => 'Returned: order '.$order->order_number.' was cancelled',
            ]);

            // The deposit part of what staff took from the balance for this order is among what came back:
            // the voucher shows it, and the reseller's SMS names the amount.
            $left = $back;

            foreach (ResellerBalanceVoucher::withoutGlobalScopes()->lockForUpdate()->where('order_id', $order->getKey())->where('is_cod', false)->get() as $voucher) {
                $give = min(round((float) $voucher->from_deposit - (float) $voucher->deposit_returned, 2), $left);

                if ($give > 0) {
                    $voucher->update(['deposit_returned' => round((float) $voucher->deposit_returned + $give, 2)]);
                    $left = round($left - $give, 2);
                }
            }

            return $back;
        });
    }

    /**
     * A returned order takes the return charge from the reseller's deposit
     * (owner rule, 2026-10-14): the amount set in Reseller Settings (or the
     * lower amount of the reseller's level, owner decision 2026-10-16), once per
     * order, for store-delivered and own-courier orders alike. Nothing else
     * comes back for a return. The deposit may end up below zero; later
     * credits make that up. Safe to call again -- it charges only once.
     * Returns the amount charged now.
     */
    public function chargeReturn(Order $order): float
    {
        // A zero-condition order keeps its delivery charge instead (creditReturn()).
        if (! $order->reseller_customer_id || $order->reseller_zero_condition || $order->status !== Order::STATUS_RETURNED) {
            return 0.0;
        }

        // The reseller's own level may set a lower charge than the company's (owner decision 2026-10-16).
        $reseller = Customer::withoutGlobalScopes()->with('resellerLevel')->find($order->reseller_customer_id);
        $charge = $reseller?->resellerReturnCharge() ?? 0.0;

        if ($charge <= 0) {
            return 0.0;
        }

        return DB::transaction(function () use ($order, $charge): float {
            // Same lock as applyDeposit(): one deposit change at a time.
            if (! Customer::withoutGlobalScopes()->lockForUpdate()->find($order->reseller_customer_id)) {
                return 0.0;
            }

            $charged = ResellerDepositEntry::withoutGlobalScopes()
                ->where('company_id', $order->company_id)
                ->where('order_id', $order->getKey())
                ->where('type', ResellerDepositEntry::TYPE_RETURN_CHARGE)
                ->exists();

            if ($charged) {
                return 0.0;
            }

            ResellerDepositEntry::query()->create([
                'company_id' => $order->company_id,
                'customer_id' => $order->reseller_customer_id,
                'order_id' => $order->getKey(),
                'type' => ResellerDepositEntry::TYPE_RETURN_CHARGE,
                'amount' => -$charge,
                'note' => 'Return charge: order '.$order->order_number.' was returned',
            ]);

            return $charge;
        });
    }

    /**
     * A returned zero-condition order (owner rule, 2026-11-08): what the
     * reseller paid for the products comes back as credit in their deposit
     * -- the delivery charge is kept. The credit pays their next orders and
     * cannot be withdrawn. Safe to call again -- it credits only once.
     * Returns the amount credited now.
     */
    public function creditReturn(Order $order): float
    {
        if (! $order->reseller_zero_condition || ! $order->reseller_customer_id || $order->status !== Order::STATUS_RETURNED) {
            return 0.0;
        }

        return DB::transaction(function () use ($order): float {
            if (! Customer::withoutGlobalScopes()->lockForUpdate()->find($order->reseller_customer_id)) {
                return 0.0;
            }

            $entries = ResellerDepositEntry::withoutGlobalScopes()
                ->where('company_id', $order->company_id)
                ->where('order_id', $order->getKey());

            if ((clone $entries)->where('type', ResellerDepositEntry::TYPE_RETURN_CREDIT)->exists()) {
                return 0.0;
            }

            // Only money that really arrived for the order counts (payments from a
            // deposit are included: they came out of the deposit), without what
            // was already credited back when the order was lowered.
            $paid = $this->verifiedAmount($order);
            $credit = round(min($paid, (float) $order->total_amount) - (float) $order->shipping_fee, 2);

            if ($credit <= 0) {
                return 0.0;
            }

            ResellerDepositEntry::query()->create([
                'company_id' => $order->company_id,
                'customer_id' => $order->reseller_customer_id,
                'order_id' => $order->getKey(),
                'type' => ResellerDepositEntry::TYPE_RETURN_CREDIT,
                'amount' => $credit,
                'note' => 'Returned: order '.$order->order_number.' (delivery charge kept)',
            ]);

            return $credit;
        });
    }

    /** What a returned zero-condition $order gave back to the reseller's deposit. */
    public function returnCreditOf(Order $order): float
    {
        return round((float) ResellerDepositEntry::withoutGlobalScopes()
            ->where('company_id', $order->company_id)
            ->where('order_id', $order->getKey())
            ->where('type', ResellerDepositEntry::TYPE_RETURN_CREDIT)
            ->sum('amount'), 2);
    }

    /** What a returned $order took from the reseller's deposit as the return charge. */
    public function returnChargeOf(Order $order): float
    {
        return round(-(float) ResellerDepositEntry::withoutGlobalScopes()
            ->where('company_id', $order->company_id)
            ->where('order_id', $order->getKey())
            ->where('type', ResellerDepositEntry::TYPE_RETURN_CHARGE)
            ->sum('amount'), 2);
    }

    /** What a cancelled $order gave back to the reseller's deposit. */
    public function refundedTo(Order $order): float
    {
        return round((float) ResellerDepositEntry::query()
            ->where('order_id', $order->getKey())
            ->where('type', ResellerDepositEntry::TYPE_REFUND)
            ->sum('amount'), 2);
    }

    /** Credits the part of $order's verified payments above its total that is not credited yet. */
    protected function creditOverpayment(Order $order, StorefrontPayment $payment): void
    {
        $this->creditSurplus($order, $payment);
    }

    /**
     * Gives back whatever the verified payments hold above the order's total and that did not come back yet: money
     * sent above the total goes to the reseller's deposit (it pays their other orders and cannot be withdrawn; owner
     * rule, 2026-11-08). When the reseller lowered the order ($payment is null), the part this order took from their
     * withdrawable earnings returns to the earnings first, and only the rest goes to the deposit (owner rule,
     * 2026-12-25). Safe to call again. Returns the amount given back now.
     */
    public function creditSurplus(Order $order, ?StorefrontPayment $payment = null, string $note = ''): float
    {
        if (! $order->reseller_customer_id) {
            return 0.0;
        }

        return DB::transaction(function () use ($order, $payment, $note): float {
            // Same lock as applyDeposit(): two calls at once never credit the same money twice.
            Customer::withoutGlobalScopes()->lockForUpdate()->find($order->reseller_customer_id);
            $extra = round($this->verifiedAmount($order) - (float) $order->total_amount, 2);

            if ($extra <= 0) {
                return 0.0;
            }

            $toEarnings = $payment === null ? $this->returnToEarnings($order, $this->surplusToEarnings($order, $extra)) : 0.0;
            $toDeposit = round($extra - $toEarnings, 2);

            if ($toDeposit > 0) {
                ResellerDepositEntry::query()->create([
                    'company_id' => $order->company_id,
                    'customer_id' => $order->reseller_customer_id,
                    'order_id' => $order->getKey(),
                    'storefront_payment_id' => $payment?->getKey(),
                    'type' => ResellerDepositEntry::TYPE_OVERPAYMENT,
                    'amount' => $toDeposit,
                    'note' => $note !== '' ? $note : 'Paid above the total of order '.$order->order_number,
                ]);
            }

            return $extra;
        });
    }

    /** How much of a lowered order's $surplus was paid from the reseller's earnings, so it returns there. */
    public function surplusToEarnings(Order $order, float $surplus): float
    {
        $paid = (float) $order->resellerAdvancePayments()
            ->where('status', StorefrontPayment::STATUS_COMPLETED)
            ->where('gateway', self::GATEWAY_EARNINGS)
            ->sum('amount');

        return $paid > 0 ? max(0.0, round(min($surplus, $paid, $this->openBalance($order)['earnings']), 2)) : 0.0;
    }

    /**
     * Puts $amount of what $order took from the earnings back there: the voucher shows it as returned, and the
     * payment made from the earnings becomes that much smaller, so the order never holds more than its total.
     */
    protected function returnToEarnings(Order $order, float $amount): float
    {
        $left = $amount;

        foreach (ResellerBalanceVoucher::withoutGlobalScopes()->lockForUpdate()->where('order_id', $order->getKey())->where('is_cod', false)->latest('id')->get() as $voucher) {
            $give = min(round((float) $voucher->from_earnings - (float) $voucher->earnings_returned, 2), $left);

            if ($give > 0) {
                $voucher->update(['earnings_returned' => round((float) $voucher->earnings_returned + $give, 2)]);
                $left = round($left - $give, 2);
            }
        }

        $given = round($amount - $left, 2);

        if ($given <= 0) {
            return 0.0;
        }

        $this->shrink($order->resellerAdvancePayments()->reorder()->latest('id')
            ->where('status', StorefrontPayment::STATUS_COMPLETED)
            ->where('gateway', self::GATEWAY_EARNINGS)
            ->get(), $given);
        $this->shrink(OrderPayment::query()->where('order_id', $order->getKey())->latest('id')
            ->where('method', OrderPayment::METHOD_RESELLER_BALANCE)
            ->where('note', self::NOTE_PAID_FROM_EARNINGS)
            ->get(), $given);
        $order->unsetRelation('resellerAdvancePayments');

        app(AuditLogService::class)->record('reseller_order_surplus_to_earnings', $order, null, ['amount' => $given]);

        return $given;
    }

    /**
     * Takes $amount off the payments, the newest first; one that is used up goes.
     *
     * @param  Collection<int, OrderPayment|StorefrontPayment>  $payments
     */
    protected function shrink(Collection $payments, float $amount): void
    {
        foreach ($payments as $payment) {
            $take = min(round((float) $payment->amount, 2), $amount);

            if ($take <= 0) {
                continue;
            }

            $left = round((float) $payment->amount - $take, 2);
            $left > 0 ? $payment->update(['amount' => $left]) : $payment->delete();
            $amount = round($amount - $take, 2);
        }
    }

    /** What $order gave back to the reseller's earnings: it was lowered, or it was cancelled. */
    public function earningsReturnedFrom(Order $order): float
    {
        return round((float) ResellerBalanceVoucher::withoutGlobalScopes()
            ->where('order_id', $order->getKey())
            ->where('is_cod', false)
            ->sum('earnings_returned'), 2);
    }

    /** True when real money (not the deposit) was verified for the order: it reached a store account. */
    public function hasVerifiedMoney(Order $order): bool
    {
        return $this->verifiedMoney($order) > 0;
    }

    /**
     * The order goes back to store delivery, so what it holds is released (owner rule, 2026-11-10): payments still
     * waiting are closed, what the deposit paid returns to the deposit, and the deposit's entries in the order's
     * Payments History go. Only called when no real money was verified (see hasVerifiedMoney()). Returns the
     * amount that went back to the deposit.
     */
    public function releaseAdvance(Order $order): float
    {
        $order->resellerAdvancePayments()
            ->where('status', StorefrontPayment::STATUS_PENDING)
            ->update(['status' => StorefrontPayment::STATUS_FAILED]);
        $back = max(0.0, $this->verifiedAmount($order));

        if ($back > 0 && $order->reseller_customer_id) {
            ResellerDepositEntry::query()->create([
                'company_id' => $order->company_id,
                'customer_id' => $order->reseller_customer_id,
                'order_id' => $order->getKey(),
                'type' => ResellerDepositEntry::TYPE_OVERPAYMENT,
                'amount' => $back,
                'note' => 'Returned: order '.$order->order_number.' changed to store delivery',
            ]);
        }

        OrderPayment::query()
            ->where('order_id', $order->getKey())
            ->where('note', 'like', 'Paid from the reseller%')
            ->get()
            ->each
            ->delete();
        $order->unsetRelation('resellerAdvancePayments');

        return $back;
    }

    /** Verified payments that count for the order: the completed ones minus what was credited back to the deposit. */
    public function verifiedAmount(Order $order): float
    {
        $completed = (float) $order->resellerAdvancePayments()->where('status', StorefrontPayment::STATUS_COMPLETED)->sum('amount');

        return round($completed - $this->creditedFrom($order), 2);
    }

    /** Verified money the reseller sent (a payment from the deposit is not money sent). */
    protected function verifiedMoney(Order $order): float
    {
        return round((float) $order->resellerAdvancePayments()
            ->where('status', StorefrontPayment::STATUS_COMPLETED)
            ->where('gateway', '!=', self::GATEWAY_DEPOSIT)
            ->sum('amount'), 2);
    }

    /** What $order's verified payments put into the reseller's deposit. */
    public function creditedFrom(Order $order): float
    {
        return round((float) ResellerDepositEntry::query()
            ->where('order_id', $order->getKey())
            ->where('type', ResellerDepositEntry::TYPE_OVERPAYMENT)
            ->sum('amount'), 2);
    }

    public function rejectPayment(StorefrontPayment $payment): void
    {
        if ($payment->purpose === StorefrontPayment::PURPOSE_RESELLER_ADVANCE && $payment->status === StorefrontPayment::STATUS_PENDING) {
            $payment->update(['status' => StorefrontPayment::STATUS_FAILED]);
        }
    }

    /**
     * The parcel is packed with the reseller's parcel ID on it -- only after
     * the payment is verified. A draft order is confirmed first, so the
     * packed products leave stock (a draft takes no stock); when stock is
     * short this fails with the products named and nothing is marked.
     */
    public function markPacked(Order $order): void
    {
        if (! $this->canMarkPacked($order)) {
            throw ValidationException::withMessages(['order' => __('The advance payment must be verified before the parcel is packed.')]);
        }

        DB::transaction(function () use ($order): void {
            if (! $order->isAccounted()) {
                app(OrderStatusWorkflowService::class)->transition($order, Order::STAGE_CONFIRMED, null, 'reseller_parcel_packed');
            }

            Order::query()->whereKey($order->getKey())->firstOrFail()->forceFill(['reseller_parcel_packed_at' => now()])->save();
        });

        $order->refresh();
    }

    public function canMarkPacked(Order $order): bool
    {
        return $order->reseller_own_courier
            && $order->reseller_parcel_packed_at === null
            && ! in_array($order->status, [Order::STATUS_CANCELLED, Order::STATUS_RETURNED, Order::STATUS_REFUNDED], true)
            && $this->paymentState($order->load('resellerAdvancePayments')) === 'verified';
    }

    /** Payments waiting or verified: what the reseller has sent that still counts. */
    public function sentAmount(Order $order): float
    {
        return round((float) $order->resellerAdvancePayments()
            ->whereIn('status', [StorefrontPayment::STATUS_PENDING, StorefrontPayment::STATUS_COMPLETED])
            ->sum('amount'), 2);
    }

    /** Payments waiting or verified, without what was credited back to the deposit: what the order holds. */
    public function heldAmount(Order $order): float
    {
        return max(0.0, round($this->sentAmount($order) - $this->creditedFrom($order), 2));
    }

    /** What the reseller still has to send for the order's current total. */
    public function outstandingAmount(Order $order): float
    {
        return max(0.0, round((float) $order->total_amount - $this->heldAmount($order), 2));
    }

    /**
     * Short state for the reseller and staff: verified (the whole total is
     * verified), rejected (the last one was not accepted and money is still
     * owed), waiting (a payment is being checked), short (less arrived than
     * was owed), paying (an online payment is not confirmed yet) or not sent.
     */
    public function paymentState(Order $order): string
    {
        $payments = $order->resellerAdvancePayments;
        $credited = $this->creditedFrom($order);
        $verified = round((float) $payments->where('status', StorefrontPayment::STATUS_COMPLETED)->sum('amount') - $credited, 2);

        if ($payments->isNotEmpty() && $verified >= round((float) $order->total_amount, 2)) {
            return 'verified';
        }

        $sent = round((float) $payments->whereIn('status', [StorefrontPayment::STATUS_PENDING, StorefrontPayment::STATUS_COMPLETED])->sum('amount') - $credited, 2);

        // The latest one was rejected and money is still owed: the reseller
        // has to send it again, even while an earlier payment is waiting.
        if ($payments->last()?->status === StorefrontPayment::STATUS_FAILED && $sent < round((float) $order->total_amount, 2)) {
            return 'rejected';
        }

        // The reseller started an online payment that the gateway has not confirmed yet.
        if ($payments->contains(fn (StorefrontPayment $payment): bool => $payment->status === StorefrontPayment::STATUS_PENDING && $this->isOnline($payment))) {
            return 'paying';
        }

        if ($payments->contains('status', StorefrontPayment::STATUS_PENDING)) {
            return 'waiting';
        }

        // Staff verified less than was owed (they correct the amount received).
        return $payments->contains('status', StorefrontPayment::STATUS_COMPLETED) ? 'short' : 'missing';
    }

    /**
     * The reseller may change a portal order until the courier is booked
     * (owner rule, 2026-11-08), whatever the delivery method and even after
     * the store verified a payment. An own-courier order is not booked by
     * the store, so it stays open until the store packs the parcel. Never
     * once the order is closed. Staff never change an own-courier order's
     * items (OrderForm).
     */
    public function canEdit(Order $order): bool
    {
        if ($order->source !== Order::SOURCE_RESELLER_PORTAL || ! $order->reseller_customer_id) {
            return false;
        }

        if (in_array($order->status, [Order::STATUS_CANCELLED, Order::STATUS_RETURNED, Order::STATUS_REFUNDED, Order::STATUS_COMPLETED], true)) {
            return false;
        }

        return $order->reseller_own_courier
            ? $order->reseller_parcel_packed_at === null
            : ! $this->isBookedWithCourier($order);
    }

    /** The store has booked (or is booking) a courier for $order, or the parcel is already moving. */
    public function isBookedWithCourier(Order $order): bool
    {
        if (! in_array($order->delivery_status, [null, '', CourierBooking::STATUS_NOT_BOOKED, CourierBooking::STATUS_CANCELLED, CourierBooking::STATUS_FAILED], true)) {
            return true;
        }

        // The orders list eager-loads latestCourierBooking.
        $live = $order->relationLoaded('latestCourierBooking') ? $order->latestCourierBooking : $order->latestCourierBooking()->first();

        return $live !== null && ! in_array($live->status, [CourierBooking::STATUS_CANCELLED, CourierBooking::STATUS_FAILED], true);
    }

    /** @return array<string, string> */
    public static function paymentStateLabels(): array
    {
        return [
            'waiting' => __('Waiting for verification'),
            'paying' => __('Waiting for the online payment'),
            'verified' => __('Verified'),
            'rejected' => __('Rejected — send again'),
            'short' => __('Part received — send the rest'),
            'missing' => __('Not sent'),
        ];
    }
}
