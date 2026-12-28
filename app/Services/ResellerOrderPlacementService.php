<?php

namespace App\Services;

use App\Jobs\CheckExternalCourierFraudJob;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ResellerProduct;
use App\Support\MoneyFormatter;
use App\Support\ResellerBuyingRate;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * An approved reseller placing an order for their own customer from the
 * portal. It follows the storefront checkout's rules instead of inventing new
 * ones: only products in the reseller's own store, their own selling price
 * (never below the base price; products without a wholesale rate sell at the
 * normal price), cash on delivery, the store's delivery charge and VAT, a
 * stock check, and the order arrives as a draft for the company to confirm
 * and deliver. The commission is created by the existing order observers.
 */
class ResellerOrderPlacementService
{
    public function __construct(
        protected StorefrontCheckoutPolicyService $checkoutPolicies,
        protected StorefrontDeliveryService $delivery,
        protected StorefrontDeliveryAreaResolver $deliveryAreas,
    ) {}

    /**
     * Products the reseller may put on an order: the active picks in their
     * store that are on sale. A product with variations is ordered one
     * variation at a time (owner decision 2026-10-12), so it needs at least
     * one active variation; its variations come loaded as `activeVariants`.
     *
     * @return Collection<int, Product>
     */
    public function catalog(Customer $reseller): Collection
    {
        return $reseller->resellerCatalog()
            ->wherePivot('is_active', true)
            ->where('products.is_active', true)
            ->where('products.status', Product::STATUS_AVAILABLE)
            ->availableToBuy()
            ->where(fn ($query) => $query
                ->where('products.has_variants', false)
                ->orWhereHas('activeVariants'))
            ->with('activeVariants')
            ->orderBy('products.name')
            ->get();
    }

    /**
     * Lowest price the reseller may charge for $product (or one of its
     * variations), or null when it sells at the normal price. A variation's
     * is what the store charges the reseller for it: its own (wholesale)
     * price plus the reseller cost per unit.
     */
    public function basePrice(Customer $reseller, Product $product, ?ProductVariant $variant = null): ?float
    {
        if ($product->has_variants) {
            return $variant?->resellerCost(ResellerBuyingRate::for($reseller));
        }

        return ResellerPricing::basePrice($product, ResellerBuyingRate::for($reseller));
    }

    /** Of basePrice(), the part that is the reseller's team leader's (null when there is none). Kept on the order line, never shown to the reseller. */
    protected function teamShare(Customer $reseller, Product $product, ?ProductVariant $variant): ?float
    {
        return ResellerPricing::teamShare($product, $variant, ResellerBuyingRate::for($reseller));
    }

    /**
     * The price suggested for $product (its normal selling price), or for its
     * $variant (the admin's suggested selling price; null when the admin set
     * none, so the reseller has to set one).
     */
    public function suggestedPrice(Product $product, ?ProductVariant $variant = null): ?float
    {
        return $variant ? $variant->resellerSuggestedPrice() : round($product->resellerSuggestedPrice(), 2);
    }

    /**
     * The price pre-filled for $product (or its $variant): the reseller's
     * saved price, else the suggested one -- never below the base. Null for a
     * variation with neither: the reseller has to enter a price.
     */
    public function defaultPrice(Customer $reseller, Product $product, ?ProductVariant $variant = null): ?float
    {
        $base = $this->basePrice($reseller, $product, $variant);
        $pick = ResellerProduct::query()
            ->where('customer_id', $reseller->getKey())
            ->where('product_id', $product->getKey())
            ->first(['price', 'variant_prices']);
        $saved = $variant ? ($pick?->variant_prices[$variant->getKey()] ?? null) : $pick?->price;
        $price = $saved !== null ? (float) $saved : $this->suggestedPrice($product, $variant);

        if ($price === null) {
            return null;
        }

        // A simple product with no wholesale rate has the normal price as its floor.
        if ($base === null && ! $product->has_variants) {
            $base = $this->suggestedPrice($product);
        }

        return $base === null ? round($price, 2) : round(max($price, $base), 2);
    }

    /**
     * The variation a line names: required (and must be one of the product's
     * active variations) for a product with variations, ignored otherwise.
     * Null means "not a variation line"; false means the line is wrong.
     */
    protected function lineVariant(Product $product, mixed $variantId): ProductVariant|false|null
    {
        if (! $product->has_variants) {
            return null;
        }

        return $product->activeVariants->firstWhere('id', (int) $variantId) ?? false;
    }

    /** Units in stock for a line: the variation's own stock, else the product's. */
    protected function lineStock(Product $product, ?ProductVariant $variant): int
    {
        return (int) ($variant ? $variant->stock : $product->stock);
    }

    /**
     * The order's money without creating anything -- what the form shows live.
     *
     * With $ownCourier the reseller's own courier delivers: every line is
     * charged at the base price (the normal price when there is no wholesale
     * rate), there is no company delivery charge and no commission, and the
     * store's packaging charge per piece is added (owner rule) -- the
     * reseller pays this total in advance and keeps whatever their customer
     * pays them.
     *
     * @param  array<int, array{product_id?: mixed, quantity?: mixed, price?: mixed}>  $lines
     * @return array{items: array<int, array<string, mixed>>, subtotal: float, shipping_fee: float, packaging_fee: float, vat: float, total: float, commission: float}
     */
    public function quote(Customer $reseller, array $lines, string $address, bool $ownCourier = false, bool $zeroCondition = false): array
    {
        // Zero condition is paid in advance at the store's price like an own-courier order, but the store delivers (delivery charge, no packaging charge).
        $prepaid = $ownCourier || $zeroCondition;
        $items = $this->resolveLines($reseller, $lines, $prepaid);
        $setting = $reseller->company->storefrontSetting;
        $subtotal = round($items->sum('subtotal'), 2);
        $area = $ownCourier ? null : $this->deliveryAreas->resolve($address, $setting);
        $fee = $ownCourier ? 0.0 : (float) $this->delivery->quote($items, $area, $setting)['fee'];
        $vat = $setting->vatAmountForItems($items);
        $packaging = $ownCourier
            ? round((int) $items->sum('quantity') * (float) ($setting->reseller_packaging_cost_per_unit ?? 0), 2)
            : 0.0;
        $total = round($subtotal + $fee + $packaging + $vat, 2);
        // Own courier: the reseller's deposit pays first, they send the rest.
        $depositUsed = $prepaid ? min(app(ResellerOwnCourierService::class)->spendableDeposit($reseller), $total) : 0.0;

        return [
            'items' => $items->all(),
            'delivery_area' => $area,
            'subtotal' => $subtotal,
            'shipping_fee' => $fee,
            'packaging_fee' => $packaging,
            'vat' => $vat,
            'total' => $total,
            'deposit_used' => $depositUsed,
            'to_send' => round($total - $depositUsed, 2),
            // What the reseller's customer is charged on an own-courier order (their retail prices).
            'customer_total' => round($items->sum(fn (array $item): float => ($item['retail_price'] ?? $item['unit_price']) * $item['quantity']), 2),
            'commission' => round($items->sum(fn (array $item): float => $item['reseller_base_price'] === null
                ? 0.0
                : ($item['unit_price'] - $item['reseller_base_price']) * $item['quantity']), 2),
        ];
    }

    /**
     * $ownCourier (courier_name, parcel_id, payment_method_id, sender,
     * transaction_id) sends the order with the reseller's own courier and
     * records their advance payment -- see ResellerOwnCourierService.
     *
     * @param  array{name: string, phone: string, address: string, note?: ?string}  $buyer
     * @param  array<int, array{product_id?: mixed, quantity?: mixed, price?: mixed}>  $lines
     * @param  array{courier_name?: ?string, parcel_id: string, payment_method_id: mixed, sender: string, transaction_id: string}|null  $ownCourier
     * @param  bool  $separate  the reseller said that this is not the order they already placed today (owner request 2026-12-25)
     */
    public function place(Customer $reseller, array $buyer, array $lines, ?array $ownCourier = null, ?array $zeroCondition = null, bool $separate = false): Order
    {
        abort_unless($reseller->isApprovedReseller(), 403);

        $quote = $this->quote($reseller, $lines, $buyer['address'], $ownCourier !== null, $zeroCondition !== null);

        if ($ownCourier !== null) {
            $this->validateOwnCourier($reseller, $ownCourier, $quote['to_send'] > 0);
        }

        $fromBalance = $zeroCondition !== null && ($zeroCondition['payment_method_id'] ?? null) === ResellerOwnCourierService::BALANCE;

        if ($fromBalance && $quote['to_send'] > max(0.0, app(ResellerCommissionService::class)->balances($reseller)['available'])) {
            throw ValidationException::withMessages(['data.payment_method_id' => __('Your balance is not enough: :need needed, :have available (deposit and earnings together).', [
                'need' => MoneyFormatter::number($quote['total']),
                'have' => MoneyFormatter::number(app(ResellerOwnCourierService::class)->balanceAvailable($reseller)),
            ])]);
        }

        if ($zeroCondition !== null && $quote['to_send'] > 0 && ! $fromBalance) {
            if ($errors = $this->paymentErrors($reseller, $zeroCondition)) {
                throw ValidationException::withMessages($errors);
            }
        }

        return DB::transaction(function () use ($reseller, $buyer, $lines, $quote, $ownCourier, $zeroCondition, $fromBalance, $separate): Order {
            // First of all, so every balance read below is the newest one (one change of a reseller's balance at a time).
            Customer::withoutGlobalScopes()->lockForUpdate()->find($reseller->getKey());

            // Looked at after that lock, so a double click finds the first click's order too.
            $earlier = app(DuplicateOrderService::class)->resellerOrderToday($reseller, $buyer['phone'], $lines);

            if ($earlier !== null && ! $separate) {
                throw ValidationException::withMessages(['data.separate_order' => __('This customer already has order :number from you today with the same product. If this is another order, tick "This is a separate order" on the Create order page.', ['number' => $earlier->order_number])]);
            }

            [$customer, $typed] = $this->buyer($buyer);
            $payment = match (true) {
                $zeroCondition !== null => 'Payment method: Zero condition (paid in advance by the reseller, nothing to collect)',
                $ownCourier !== null => 'Payment method: Full advance by the reseller (reseller\'s own courier)',
                default => 'Payment method: Cash on delivery',
            };

            $order = Order::query()->create([
                'customer_id' => $customer->getKey(),
                'reseller_customer_id' => $reseller->getKey(),
                'reseller_own_courier' => $ownCourier !== null,
                'reseller_zero_condition' => $zeroCondition !== null,
                'reseller_courier_name' => filled($ownCourier['courier_name'] ?? null) ? trim($ownCourier['courier_name']) : null,
                'reseller_parcel_id' => $ownCourier !== null ? trim($ownCourier['parcel_id']) : null,
                ...$typed,
                'order_date' => now()->toDateString(),
                'discount' => 0,
                'vat' => $quote['vat'],
                // A non-null zone stops Order::creating() from adding the
                // company's delivery charge to an own-courier order.
                'shipping_zone' => $ownCourier !== null ? '' : $quote['delivery_area'],
                'shipping_fee' => $quote['shipping_fee'],
                'packaging_fee' => $quote['packaging_fee'],
                'paid_amount' => 0,
                'status' => 'draft',
                'source' => Order::SOURCE_RESELLER_PORTAL,
                'note' => trim("Reseller portal order\nDelivery address: {$buyer['address']}\n{$payment}"
                    .($ownCourier !== null ? "\nReseller's courier: ".(trim((string) ($ownCourier['courier_name'] ?? '')) ?: '-').', parcel ID: '.trim($ownCourier['parcel_id']) : '')
                    .(filled($buyer['note'] ?? null) ? "\nCustomer note: {$buyer['note']}" : '')),
            ]);

            foreach ($quote['items'] as $item) {
                OrderItem::query()->create([
                    'order_id' => $order->getKey(),
                    'product_id' => $item['product']->getKey(),
                    'product_variant_id' => $item['variant']?->getKey(),
                    'variant_label' => $item['variant']?->label(),
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'unit_cost' => ($item['variant']?->cost_price ?? $item['product']->cost_price) ?? 0,
                    'reseller_base_price' => $item['reseller_base_price'],
                    'reseller_team_share' => $item['team_share'],
                    'reseller_retail_price' => $item['retail_price'] ?? null,
                ]);
            }

            if ($earlier !== null) {
                app(DuplicateOrderService::class)->markSeparate($order);
            }

            $order->refresh();

            if ($ownCourier !== null) {
                // Paid in advance and delivered by the reseller's courier, so
                // there is no cash-on-delivery risk to check. Their deposit
                // pays first; they send the rest.
                $courier = app(ResellerOwnCourierService::class);
                $courier->applyDeposit($order);

                if ($courier->outstandingAmount($order) > 0) {
                    $courier->submitPayment($order, $ownCourier);
                }

                return $order->refresh();
            }

            if ($zeroCondition !== null) {
                // Prepaid: no cash-on-delivery risk to check. The deposit pays first; the reseller sends the rest.
                $courier = app(ResellerOwnCourierService::class);

                if ($fromBalance) {
                    // One voucher for everything taken: the deposit first, then the earnings.
                    $courier->payFromBalance($order);

                    return $order->refresh();
                }

                $courier->applyDeposit($order);

                if ($courier->outstandingAmount($order) > 0) {
                    $courier->submitPayment($order, $zeroCondition);
                }

                return $order->refresh();
            }

            CheckExternalCourierFraudJob::dispatch($order->getKey())->afterCommit();

            return $order;
        });
    }

    /**
     * @param  array{courier_name?: ?string, parcel_id?: mixed, payment_method_id?: mixed, sender?: mixed, transaction_id?: mixed}  $ownCourier
     */
    protected function validateOwnCourier(Customer $reseller, array $ownCourier, bool $needsPayment = true): void
    {
        $errors = [
            ...$this->parcelErrors($reseller, $ownCourier),
            ...($needsPayment ? $this->paymentErrors($reseller, $ownCourier) : []),
        ];

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  array{parcel_id?: mixed}  $ownCourier
     * @return array<string, string>
     */
    protected function parcelErrors(Customer $reseller, array $ownCourier, ?int $exceptOrderId = null): array
    {
        $parcelId = trim((string) ($ownCourier['parcel_id'] ?? ''));

        if ($parcelId === '') {
            return ['data.parcel_id' => __('Enter the parcel ID from your courier.')];
        }

        if (app(ResellerOwnCourierService::class)->parcelIdIsTaken((int) $reseller->getKey(), $parcelId, $exceptOrderId)) {
            return ['data.parcel_id' => __('This parcel ID is already on another of your orders.')];
        }

        return [];
    }

    /**
     * @param  array{payment_method_id?: mixed, sender?: mixed, transaction_id?: mixed}  $ownCourier
     * @return array<string, string>
     */
    protected function paymentErrors(Customer $reseller, array $ownCourier): array
    {
        $service = app(ResellerOwnCourierService::class);
        $errors = [];

        // Paying online needs no number or transaction ID: the gateway confirms it.
        if (($ownCourier['payment_method_id'] ?? null) === ResellerOwnCourierService::ONLINE) {
            return $service->onlineGateway($reseller->company) ? [] : ['data.payment_method_id' => __('Online payment is not available. Choose a send-money number.')];
        }

        $methodId = (int) ($ownCourier['payment_method_id'] ?? 0);

        if (! $service->paymentMethods($reseller->company)->contains(fn ($method): bool => (int) $method->getKey() === $methodId)) {
            $errors['data.payment_method_id'] = __('Choose how you paid.');
        }

        if (trim((string) ($ownCourier['sender'] ?? '')) === '') {
            $errors['data.sender'] = __('Enter the number or account you paid from.');
        }

        if (trim((string) ($ownCourier['transaction_id'] ?? '')) === '') {
            $errors['data.transaction_id'] = __('Enter the transaction ID.');
        }

        return $errors;
    }

    /**
     * What a portal order would cost after the reseller's edit, without
     * changing anything -- what the edit form shows live. For an order paid in
     * advance `extra` is what the order now needs above the money it holds,
     * `deposit_used` the part of it the reseller's deposit pays, `to_send` what
     * is left for them to send, and `credit_now` what a lower total gives back
     * (owner rules, 2026-11-08): `credit_earnings` of it to their earnings, the
     * rest to their deposit.
     *
     * @param  array<int, array{item_id?: mixed, product_id?: mixed, quantity?: mixed, price?: mixed}>  $lines
     * @return array{subtotal: float, shipping_fee: float, packaging_fee: float, vat: float, total: float, customer_total: float, commission: float, extra: float, deposit_used: float, to_send: float, credit_now: float, credit_earnings: float}
     */
    public function quoteEdit(Customer $reseller, Order $order, array $lines, ?string $address = null, ?string $method = null): array
    {
        return array_diff_key($this->planEdit($reseller, $order, $lines, $address, $method), ['kept' => 0, 'new' => 0, 'removed' => 0, 'delivery_area' => 0]);
    }

    /**
     * The reseller changes their portal order (owner rules, 2026-11-08):
     * their customer's details, any product (add, remove, a new quantity),
     * their customer's price and, for an own-courier order, the courier and
     * parcel ID -- on any delivery method, until the courier is booked (an
     * own-courier order: until the store packs the parcel), even after the
     * store verified a payment.
     *
     * A store-delivered order gets its delivery charge, VAT and commission
     * worked out again. An order paid in advance (own courier, zero
     * condition) keeps what the reseller already sent: a higher total asks
     * only for the extra (the deposit pays first, then $payment --
     * payment_method_id, sender, transaction_id -- records the rest), a lower
     * one credits the verified surplus to the reseller's deposit.
     *
     * @param  array{name: string, phone: string, address: string}  $buyer
     * @param  array<int, array{item_id?: mixed, product_id?: mixed, quantity?: mixed, price?: mixed}>  $lines
     * @param  array{courier_name?: ?string, parcel_id?: string}  $courier
     * @param  array{payment_method_id?: mixed, sender?: mixed, transaction_id?: mixed, amount?: mixed}  $payment
     */
    public function updateOrder(Customer $reseller, Order $order, array $buyer, array $lines, array $courier = [], array $payment = [], ?string $method = null): Order
    {
        abort_unless($reseller->isApprovedReseller() && (int) $order->reseller_customer_id === (int) $reseller->getKey(), 403);

        $courierService = app(ResellerOwnCourierService::class);

        return DB::transaction(function () use ($reseller, $order, $buyer, $lines, $courier, $payment, $courierService, $method): Order {
            // The order, then the reseller: the same order as a cancellation takes them, so the two never wait for each
            // other. Both before anything is read, so every balance below is the newest one.
            $order = Order::query()->lockForUpdate()->findOrFail($order->getKey());
            Customer::withoutGlobalScopes()->lockForUpdate()->find($reseller->getKey());

            if (! $courierService->canEdit($order)) {
                throw ValidationException::withMessages(['data.items' => __('This order can no longer be changed: the store has already booked the courier or packed the parcel.')]);
            }

            $method = $this->editMethod($order, $method);
            $changed = $method !== $this->currentMethod($order);
            $plan = $this->planEdit($reseller, $order, $lines, $buyer['address'], $method);
            $errors = [
                ...($method === 'own' ? $this->parcelErrors($reseller, $courier, (int) $order->getKey()) : []),
                ...($plan['to_send'] > 0 ? $this->paymentErrors($reseller, $payment) : []),
                ...($changed ? $this->methodChangeErrors($reseller, $order, $method) : []),
                ...($changed && $courierService->hasOpenCostVoucher($order)
                    ? ['data.delivery_method' => __('The store cost of this order is held from your balance, so its delivery method cannot be changed. Contact the store.')]
                    : []),
            ];

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            [$customer, $typed] = $this->buyer($buyer);
            $phoneChanged = (int) $customer->getKey() !== (int) $order->customer_id;
            $address = str_replace(["\r", "\n"], ' ', trim($buyer['address']));
            $note = preg_replace('/^Delivery address: .*$/m', 'Delivery address: '.$address, (string) $order->note, 1);
            $note = trim(preg_replace('/^Changed by the reseller on .*$/m', '', (string) $note)."\nChanged by the reseller on ".now()->format(\App\Support\LocalTime::dateTimeFormat()));

            if ($changed) {
                $label = match ($method) {
                    'zero' => 'Zero condition (paid in advance by the reseller, nothing to collect)',
                    'own' => 'Full advance by the reseller (reseller\'s own courier)',
                    default => 'Cash on delivery',
                };
                $note = preg_replace('/^Payment method: .*$/m', 'Payment method: '.$label, (string) $note, 1);
                $note = trim(preg_replace('/^Reseller\'s courier: .*$/m', '', (string) $note)."\nDelivery method changed by the reseller to: ".$label);

                // Back to store delivery: what the order took from the deposit is released first (nothing real was verified, see methodChangeErrors()).
                if ($method === 'store') {
                    $courierService->releaseAdvance($order);
                }
            }

            if ($method === 'own') {
                $note = trim((string) $note."\nReseller's courier: ".(trim((string) ($courier['courier_name'] ?? '')) ?: '-').', parcel ID: '.trim((string) ($courier['parcel_id'] ?? '')));
            }

            $order->forceFill([
                'customer_id' => $customer->getKey(),
                ...$typed,
                'packaging_fee' => $plan['packaging_fee'],
                'vat' => $plan['vat'],
                'shipping_fee' => $plan['shipping_fee'],
                'note' => $note,
                'reseller_own_courier' => $method === 'own',
                'reseller_zero_condition' => $method === 'zero',
                'reseller_courier_name' => $method === 'own' && filled($courier['courier_name'] ?? null) ? trim($courier['courier_name']) : null,
                'reseller_parcel_id' => $method === 'own' ? trim((string) $courier['parcel_id']) : null,
                // A non-null zone keeps the company's delivery charge off an own-courier order (as when it is placed).
                'shipping_zone' => $method === 'own' ? '' : $plan['delivery_area'],
            ])->save();

            // Removals first, so a stock-taking order never needs more stock than it will keep.
            foreach ($plan['removed'] as $item) {
                $item->delete();
            }

            foreach ($plan['kept'] as $line) {
                $line['item']->forceFill([
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'reseller_retail_price' => $line['retail_price'],
                ] + (array_key_exists('new_base', $line) ? ['reseller_base_price' => $line['new_base']] : [])
                    + (array_key_exists('new_share', $line) ? ['reseller_team_share' => $line['new_share']] : []))->save();
            }

            foreach ($plan['new'] as $line) {
                OrderItem::query()->create([
                    'order_id' => $order->getKey(),
                    'product_id' => $line['product']->getKey(),
                    'product_variant_id' => $line['variant']?->getKey(),
                    'variant_label' => $line['variant']?->label(),
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'unit_cost' => ($line['variant']?->cost_price ?? $line['product']->cost_price) ?? 0,
                    'reseller_base_price' => $line['base_price'],
                    'reseller_team_share' => $line['team_share'],
                    'reseller_retail_price' => $line['retail_price'],
                ]);
            }

            $order->refresh();
            app(OrderWorkflowService::class)->sync($order);
            $order->refresh();

            if ($order->isResellerPrepaid()) {
                // A lower total gives the verified surplus back (to the earnings first when it came from there); a higher one is paid from the deposit, then by the reseller.
                $courierService->creditSurplus($order, null, 'Lowered: order '.$order->order_number.' was changed by the reseller');
                $courierService->applyDeposit($order);

                if ($courierService->outstandingAmount($order) > 0) {
                    $courierService->submitPayment($order, [
                        'payment_method_id' => $payment['payment_method_id'] ?? null,
                        'sender' => (string) ($payment['sender'] ?? ''),
                        'transaction_id' => (string) ($payment['transaction_id'] ?? ''),
                        'amount' => $payment['amount'] ?? null,
                    ]);
                }
            } else {
                // The store cost held from the reseller's balance follows the changed order.
                $courierService->resettleHeldCost($order);
            }

            if (! $order->isResellerPrepaid() && ($phoneChanged || $changed)) {
                // A new phone number (or a switch back to cash on delivery) gets the same courier fraud look-up as a new order.
                CheckExternalCourierFraudJob::dispatch($order->getKey())->afterCommit();
            }

            return $order->refresh();
        });
    }

    /**
     * Why the order cannot change to $method, keyed to the form (owner rules, 2026-11-10). Paying in advance
     * needs a way to pay; going back to store delivery is only possible while the store has not received the
     * reseller's own money (money from the deposit and payments still waiting are released) -- money that
     * reached a store account stays with the order, its books are never rewound from here.
     *
     * @return array<string, string>
     */
    protected function methodChangeErrors(Customer $reseller, Order $order, string $method): array
    {
        $service = app(ResellerOwnCourierService::class);

        if ($method !== 'store' && $service->paymentOptions($reseller->company) === []) {
            return ['data.delivery_method' => __('Own courier and zero condition orders are not available yet: the store has no payment method set up.')];
        }

        if ($method === 'store' && $order->isResellerPrepaid() && $service->hasVerifiedMoney($order)) {
            return ['data.delivery_method' => __('The store has already received your payment for this order, so it cannot go back to store delivery. Contact the store.')];
        }

        return [];
    }

    /** The delivery method of a portal order: store, own (own courier) or zero (zero condition). */
    public function currentMethod(Order $order): string
    {
        return $order->reseller_own_courier ? 'own' : ($order->reseller_zero_condition ? 'zero' : 'store');
    }

    /** The method an edit asks for; the order's own when none (or an unknown one) is given. */
    protected function editMethod(Order $order, ?string $method): string
    {
        return in_array($method, ['store', 'own', 'zero'], true) ? $method : $this->currentMethod($order);
    }

    /**
     * Checks and prices an edit. Lines with an item_id are already on the
     * order: their product and the price the store charged stay, the quantity
     * and their customer's price can change; a store-delivered order's line
     * keeps its price at or above the base price it was sold at. Lines without
     * one are new products from the reseller's store at today's price. A line
     * left out is removed (at least one product must stay). Errors are keyed to
     * the repeater line.
     *
     * @param  array<int, array{item_id?: mixed, product_id?: mixed, quantity?: mixed, price?: mixed}>  $lines
     * @return array<string, mixed>
     */
    protected function planEdit(Customer $reseller, Order $order, array $lines, ?string $address = null, ?string $method = null): array
    {
        $wasPrepaid = $order->isResellerPrepaid();
        $method = $this->editMethod($order, $method);
        $prepaid = $method !== 'store';
        $own = $method === 'own';
        $existing = $order->items()->with(['product', 'productVariant'])->get()->keyBy('id');
        $catalog = $this->catalog($reseller)->keyBy('id');
        $lines = array_values($lines);
        // Products already on the order are never added a second time.
        $seen = collect($lines)
            ->map(fn (array $line): ?OrderItem => filled($line['item_id'] ?? null) ? $existing->get((int) $line['item_id']) : null)
            ->filter()
            ->mapWithKeys(fn (OrderItem $item): array => [$item->product_id.':'.(int) $item->product_variant_id => true])
            ->all();
        $errors = [];
        $kept = [];
        $new = [];

        foreach ($lines as $index => $line) {
            $key = "data.items.{$index}";
            $quantity = (int) ($line['quantity'] ?? 0);
            $item = filled($line['item_id'] ?? null) ? $existing->get((int) $line['item_id']) : null;

            if (filled($line['item_id'] ?? null) && ! $item) {
                $errors["{$key}.product_id"] = __('Choose a product from your store.');

                continue;
            }

            if ($item) {
                if ($quantity < 1) {
                    $errors["{$key}.quantity"] = __('Enter a quantity of at least 1.');

                    continue;
                }

                $baseOut = false;

                if ($prepaid && $wasPrepaid) {
                    // The reseller pays the store's price; only their customer's price changes.
                    $retail = filled($line['price'] ?? null) ? round((float) $line['price'], 2) : $item->buyerUnitPrice();

                    if ($retail < (float) $item->unit_price) {
                        $errors["{$key}.price"] = __('Your price must be at least :amount.', ['amount' => MoneyFormatter::number((float) $item->unit_price)]);

                        continue;
                    }

                    $unit = (float) $item->unit_price;
                } elseif ($prepaid) {
                    // Store delivery -> paid in advance: the reseller now pays the store (base) price; their selling price becomes their customer's price.
                    $storePrice = round((float) ($item->reseller_base_price ?? $item->unit_price), 2);
                    $retail = filled($line['price'] ?? null) ? round((float) $line['price'], 2) : round((float) $item->unit_price, 2);

                    if ($retail < $storePrice) {
                        $errors["{$key}.price"] = __('Your price must be at least :amount.', ['amount' => MoneyFormatter::number($storePrice)]);

                        continue;
                    }

                    $unit = $storePrice;
                    $baseOut = ['base' => null];
                } elseif ($wasPrepaid) {
                    // Paid in advance -> store delivery: their customer's price becomes the selling price, never below today's base price.
                    $base = $this->basePrice($reseller, $item->product, $item->productVariant);
                    $customerPrice = filled($line['price'] ?? null) ? round((float) $line['price'], 2) : $item->buyerUnitPrice();
                    $unit = $base !== null ? $customerPrice : round((float) $item->unit_price, 2);

                    if ($base !== null && $unit < $base) {
                        $errors["{$key}.price"] = __('Your price must be at least :amount.', ['amount' => MoneyFormatter::number($base)]);

                        continue;
                    }

                    $retail = null;
                    $baseOut = ['base' => $base, 'share' => $base === null ? null : $this->teamShare($reseller, $item->product, $item->productVariant)];
                } else {
                    // The reseller's own price: never below the base price it was sold at. A product with no base price keeps its price.
                    $base = $item->reseller_base_price !== null ? (float) $item->reseller_base_price : null;
                    $unit = $base !== null && filled($line['price'] ?? null) ? round((float) $line['price'], 2) : (float) $item->unit_price;

                    if ($base !== null && $unit < $base) {
                        $errors["{$key}.price"] = __('Your price must be at least :amount.', ['amount' => MoneyFormatter::number($base)]);

                        continue;
                    }

                    $retail = null;
                }

                $kept[(int) $item->getKey()] = ['item' => $item, 'quantity' => $quantity, 'unit_price' => $unit, 'retail_price' => $retail, 'index' => $index] + ($baseOut !== false ? ['new_base' => $baseOut['base']] : [])
                    + ($baseOut !== false && array_key_exists('share', $baseOut) ? ['new_share' => $baseOut['share']] : []);

                continue;
            }

            $productId = (int) ($line['product_id'] ?? 0);
            $product = $catalog->get($productId);

            if (! $product) {
                $errors["{$key}.product_id"] = __('Choose a product from your store.');

                continue;
            }

            $variant = $this->lineVariant($product, $line['variant_id'] ?? null);

            if ($variant === false) {
                $errors["{$key}.variant_id"] = __('Choose an option.');

                continue;
            }

            $seenKey = $productId.':'.($variant?->getKey() ?? 0);

            if (isset($seen[$seenKey])) {
                $errors["{$key}.product_id"] = __('This product is already on the order.');

                continue;
            }
            $seen[$seenKey] = true;

            if ($quantity < 1) {
                $errors["{$key}.quantity"] = __('Enter a quantity of at least 1.');

                continue;
            }

            $base = $this->basePrice($reseller, $product, $variant);
            $suggested = $this->suggestedPrice($product, $variant);

            if ($variant && $base === null) {
                $errors["{$key}.variant_id"] = __('This variation has no price yet, so it cannot be sold.');

                continue;
            }

            // A simple product with no wholesale rate has the normal price as its floor.
            if ($base === null && ! $product->has_variants && $suggested > 0) {
                $base = $suggested;
            }

            $price = filled($line['price'] ?? null) ? round((float) $line['price'], 2) : $this->defaultPrice($reseller, $product, $variant);

            if ($price === null) {
                $errors["{$key}.price"] = __('Enter your price.');

                continue;
            }

            if ($prepaid) {
                $storePrice = round($base ?? $this->suggestedPrice($product, $variant) ?? 0.0, 2);

                if ($price < $storePrice) {
                    $errors["{$key}.price"] = __('Your price must be at least :amount.', ['amount' => MoneyFormatter::number($storePrice)]);

                    continue;
                }

                $new[] = ['product' => $product, 'variant' => $variant, 'quantity' => $quantity, 'unit_price' => $storePrice, 'base_price' => null, 'team_share' => $this->teamShare($reseller, $product, $variant), 'retail_price' => $price, 'index' => $index];

                continue;
            }

            // Store-delivered: the normal price is the floor for a simple product
            // with no wholesale rate, and the reseller keeps the difference.
            if ($base !== null && $price < $base) {
                $errors["{$key}.price"] = __('Your price must be at least :amount.', ['amount' => MoneyFormatter::number($base)]);

                continue;
            }

            $new[] = ['product' => $product, 'variant' => $variant, 'quantity' => $quantity, 'unit_price' => $price, 'base_price' => $base, 'team_share' => $this->teamShare($reseller, $product, $variant), 'retail_price' => null, 'index' => $index];
        }

        $removed = $existing->except(collect($lines)->pluck('item_id')->filter()->map(fn ($id): int => (int) $id)->all());

        if ($kept === [] && $new === [] && $errors === []) {
            $errors['data.items'] = __('Add at least one product.');
        }

        // Pre-order products are not stock-checked, as at checkout. A confirmed order has its
        // current quantities booked already (the check subtracts them); a draft has booked
        // nothing, so only the pieces added to it need to be in stock.
        $stockRows = [];

        foreach ([...array_values($kept), ...$new] as $line) {
            $product = isset($line['item']) ? $line['item']->product : $line['product'];
            $quantity = isset($line['item']) && ! $order->isAccounted() ? $line['quantity'] - (int) $line['item']->quantity : $line['quantity'];

            if ($product && ! $product->is_preorder && $quantity > 0) {
                $stockRows[$line['index']] = [
                    'product_id' => $product->getKey(),
                    'product_variant_id' => isset($line['item']) ? $line['item']->product_variant_id : $line['variant']?->getKey(),
                    'quantity' => $quantity,
                ];
            }
        }

        foreach (app(OrderStockCheckService::class)->shortages($stockRows, $order) as $shortage) {
            $index = collect($stockRows)->search(fn (array $row): bool => (int) $row['product_id'] === $shortage['product_id']
                && (int) ($row['product_variant_id'] ?? 0) === (int) ($shortage['product_variant_id'] ?? 0));
            $errors["data.items.{$index}.quantity"] = __(':product does not have enough stock.', ['product' => $shortage['name']]);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $setting = $reseller->company->storefrontSetting;
        $final = collect([...array_values($kept), ...$new])->map(fn (array $line): array => [
            'product' => isset($line['item']) ? $line['item']->product : $line['product'],
            'variant' => isset($line['item']) ? $line['item']->productVariant : $line['variant'],
            'quantity' => $line['quantity'],
            'subtotal' => round($line['unit_price'] * $line['quantity'], 2),
            'customer_subtotal' => round(($line['retail_price'] ?? $line['unit_price']) * $line['quantity'], 2),
            'commission' => isset($line['item'])
                ? (($base = array_key_exists('new_base', $line) ? $line['new_base'] : $line['item']->reseller_base_price) === null ? 0.0 : ($line['unit_price'] - (float) $base) * $line['quantity'])
                : ($line['base_price'] === null ? 0.0 : ($line['unit_price'] - $line['base_price']) * $line['quantity']),
        ]);
        $this->assertDiscountFits($order, $existing, $prepaid ? null : round($final->sum('commission'), 2));
        $subtotal = round($final->sum('subtotal'), 2);
        $pieces = (int) $final->sum('quantity');
        $vat = $setting->vatAmountForItems($final);

        if ($own) {
            // No company delivery; the packaging charge per piece keeps the rate the order was charged at.
            $oldPieces = (int) $existing->sum('quantity');
            $rate = $wasPrepaid && $order->reseller_own_courier && $oldPieces > 0 && (float) $order->packaging_fee > 0
                ? (float) $order->packaging_fee / $oldPieces
                : (float) ($setting->reseller_packaging_cost_per_unit ?? 0);
            $packaging = round($pieces * $rate, 2);
            $area = null;
            $shipping = 0.0;
        } else {
            // The store delivers: the delivery charge follows the address and the weight of what is on the order.
            $packaging = 0.0;
            $address ??= (string) $order->deliveryAddress();
            $area = $this->deliveryAreas->resolve($address, $setting);
            $shipping = (float) $this->delivery->quote($final, $area, $setting)['fee'];
        }

        $total = round(max($subtotal - (float) $order->discount + $vat + $shipping + $packaging, 0), 2);
        $courier = app(ResellerOwnCourierService::class);
        $extra = $prepaid ? max(0.0, round($total - $courier->heldAmount($order), 2)) : 0.0;
        $depositUsed = $prepaid ? min($courier->spendableDeposit($reseller), $extra) : 0.0;
        // What a lower total gives back: verified money above it (not what is only waiting to be checked).
        $creditNow = $prepaid ? max(0.0, round($courier->verifiedAmount($order) - $total, 2)) : ($wasPrepaid ? $courier->verifiedAmount($order) : 0.0);

        return [
            'kept' => array_values($kept),
            'new' => $new,
            'removed' => $removed,
            'delivery_area' => $area,
            'subtotal' => $subtotal,
            'shipping_fee' => $shipping,
            'packaging_fee' => $packaging,
            'vat' => $vat,
            'total' => $total,
            'customer_total' => round($final->sum('customer_subtotal'), 2),
            // A discount on the order is the reseller's own: it comes off their profit (ResellerCommissionService::sync()).
            'commission' => $prepaid ? round($final->sum('commission'), 2) : max(0.0, round($final->sum('commission') - (float) $order->discount, 2)),
            'extra' => $extra,
            'deposit_used' => $depositUsed,
            'to_send' => round($extra - $depositUsed, 2),
            'credit_now' => $creditNow,
            // The part that was paid from the earnings goes back there; the rest goes to the deposit.
            'credit_earnings' => $prepaid && $creditNow > 0 ? $courier->surplusToEarnings($order, $creditNow) : 0.0,
            'method' => $method,
        ];
    }

    /**
     * A discount on the order is the reseller's own and comes off their profit, never off what the store gets
     * (owner rule 2026-11-16). So an edit may not lower the profit below the discount the order already has.
     *
     * @param  \Illuminate\Support\Collection<int, OrderItem>  $existing
     */
    protected function assertDiscountFits(Order $order, \Illuminate\Support\Collection $existing, ?float $profit): void
    {
        $discount = round((float) $order->discount, 2);

        if ($discount <= 0 || $profit === null || $profit >= $discount) {
            return;
        }

        $before = round($existing->sum(fn (OrderItem $item): float => $item->reseller_base_price === null
            ? 0.0
            : ((float) $item->unit_price - (float) $item->reseller_base_price) * (int) $item->quantity), 2);

        if ($profit < $before) {
            throw ValidationException::withMessages(['data.items' => __('This order has a discount of :discount, but your profit on it would be only :profit. Raise your price, or contact the store about the discount.', [
                'discount' => MoneyFormatter::number($discount),
                'profit' => MoneyFormatter::number($profit),
            ])]);
        }
    }

    /**
     * Validates every line and prices it. Errors are keyed to the repeater so
     * the form shows them next to the right line.
     *
     * @param  array<int, array{product_id?: mixed, quantity?: mixed, price?: mixed}>  $lines
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    public function resolveLines(Customer $reseller, array $lines, bool $ownCourier = false): \Illuminate\Support\Collection
    {
        $catalog = $this->catalog($reseller)->keyBy('id');
        $errors = [];
        $items = collect();
        $seen = [];

        foreach (array_values($lines) as $index => $line) {
            $productId = (int) ($line['product_id'] ?? 0);
            $quantity = (int) ($line['quantity'] ?? 0);
            $product = $catalog->get($productId);
            $key = "data.items.{$index}";

            if (! $product) {
                $errors["{$key}.product_id"] = __('Choose a product from your store.');

                continue;
            }

            $variant = $this->lineVariant($product, $line['variant_id'] ?? null);

            if ($variant === false) {
                $errors["{$key}.variant_id"] = __('Choose an option.');

                continue;
            }

            $seenKey = $productId.':'.($variant?->getKey() ?? 0);

            if (isset($seen[$seenKey])) {
                $errors["{$key}.product_id"] = __('This product is already on the order.');

                continue;
            }
            $seen[$seenKey] = true;

            if ($quantity < 1) {
                $errors["{$key}.quantity"] = __('Enter a quantity of at least 1.');

                continue;
            }

            if (! $product->is_preorder && $quantity > $this->lineStock($product, $variant)) {
                $errors["{$key}.quantity"] = __(':product does not have enough stock.', ['product' => $variant ? $product->name.' ('.$variant->label().')' : $product->name]);

                continue;
            }

            $base = $this->basePrice($reseller, $product, $variant);
            $suggested = $this->suggestedPrice($product, $variant);

            if ($variant && $base === null) {
                $errors["{$key}.variant_id"] = __('This variation has no price yet, so it cannot be sold.');

                continue;
            }

            // A simple product with no wholesale rate is charged at the normal
            // (suggested) price; the reseller's customer price may be higher.
            if ($base === null && ! $product->has_variants && $suggested > 0) {
                $base = $suggested;
            }

            if ($ownCourier) {
                // The reseller pays the store's price (no commission line);
                // their own retail price is kept for their customer, who
                // must never see the store's price (owner rule).
                $storePrice = round($base ?? $suggested ?? 0.0, 2);
                $retail = filled($line['price'] ?? null)
                    ? round((float) $line['price'], 2)
                    : $this->defaultPrice($reseller, $product, $variant);

                if ($retail === null) {
                    $errors["{$key}.price"] = __('Enter your price.');

                    continue;
                }

                if ($retail < $storePrice) {
                    $errors["{$key}.price"] = __('Your price must be at least :amount.', ['amount' => MoneyFormatter::number($storePrice)]);

                    continue;
                }

                $items->push([
                    'product' => $product,
                    'variant' => $variant,
                    'quantity' => $quantity,
                    'unit_price' => $storePrice,
                    'reseller_base_price' => null,
                    'team_share' => $this->teamShare($reseller, $product, $variant),
                    'retail_price' => $retail,
                    'subtotal' => round($storePrice * $quantity, 2),
                ]);

                continue;
            }

            $price = $this->defaultPrice($reseller, $product, $variant);

            if ($base !== null && filled($line['price'] ?? null)) {
                $price = round((float) $line['price'], 2);

                if ($price < $base) {
                    $errors["{$key}.price"] = __('Your price must be at least :amount.', ['amount' => MoneyFormatter::number($base)]);

                    continue;
                }
            }

            if ($price === null) {
                $errors["{$key}.price"] = __('Enter your price.');

                continue;
            }

            $items->push([
                'product' => $product,
                'variant' => $variant,
                'quantity' => $quantity,
                'unit_price' => $price,
                'reseller_base_price' => $base,
                'team_share' => $this->teamShare($reseller, $product, $variant),
                'subtotal' => round($price * $quantity, 2),
            ]);
        }

        if ($items->isEmpty() && $errors === []) {
            $errors['data.items'] = __('Add at least one product.');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $items;
    }

    /**
     * The buyer's customer record, found by phone like the storefront
     * checkout does. A phone that belongs to somebody who signs in (a
     * reseller, a registered customer) only receives the order: their record
     * is left alone and the name and address typed stay on the order.
     *
     * @param  array{name: string, phone: string, address: string}  $buyer
     * @return array{0: Customer, 1: array{customer_name: ?string, delivery_address: ?string}}
     */
    protected function buyer(array $buyer): array
    {
        $phone = trim($buyer['phone']);
        $phone = $this->checkoutPolicies->normalizeLocalPhone($phone) ?: $phone;

        return app(OrderBuyerService::class)->resolve(
            ['name' => $buyer['name'], 'phone' => $phone, 'address' => $buyer['address']],
            source: 'other',
            restamp: false,
        );
    }
}
