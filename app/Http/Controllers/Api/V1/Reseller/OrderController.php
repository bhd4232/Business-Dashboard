<?php

namespace App\Http\Controllers\Api\V1\Reseller;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ResellerCommission;
use App\Models\ResellerProduct;
use App\Models\StorefrontPayment;
use App\Models\StorefrontPaymentMethod;
use App\Services\ResellerCommissionService;
use App\Services\ResellerOrderPlacementService;
use App\Services\ResellerOwnCourierService;
use App\Services\ResellerPricing;
use App\Services\StorefrontCheckoutPolicyService;
use App\Services\StorefrontOrderTrackingService;
use App\Services\StorefrontPaymentService;
use App\Support\ResellerBuyingRate;
use App\Support\StorefrontApi\Signing;
use App\Support\StorxStoreAddress;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A reseller's own orders, and placing one for their customer. Every figure
 * comes from ResellerOrderPlacementService / Order, the same as the portal.
 * Staff logins may use all of it; a placed order's profit is sent to the owner only.
 */
class OrderController extends ResellerApiController
{
    private const PER_PAGE = 20;

    /** Waiting for the store to confirm it: every order starts here, before the workflow stages. */
    private const STAGES = [Order::STATUS_DRAFT, ...self::WORKFLOW];

    private const WORKFLOW = [
        Order::STAGE_CONFIRMED, Order::STAGE_PROCESSING, Order::STAGE_SHIPPING, Order::STAGE_DELIVERED,
        Order::STAGE_COMPLETED, Order::STAGE_CANCELLED, Order::STAGE_RETURNED, Order::STAGE_REFUNDED,
    ];

    public function __construct(
        protected ResellerOrderPlacementService $placement,
        protected ResellerOwnCourierService $courier,
        protected ResellerCommissionService $commissions,
        protected StorefrontCheckoutPolicyService $policies,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'stage' => ['nullable', Rule::in(self::STAGES)],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);
        $matching = fn (): Builder => $this->matching($request, trim((string) ($data['q'] ?? '')));

        $counts = ['all' => 0] + array_fill_keys(self::STAGES, 0);
        $matching()->toBase()
            ->selectRaw('status, delivery_status, count(*) as total')->groupBy('status', 'delivery_status')->get()
            ->each(function (object $row) use (&$counts): void {
                $stage = (new Order)->forceFill(['status' => $row->status, 'delivery_status' => $row->delivery_status])->workflowStage();
                $counts['all'] += (int) $row->total;
                $counts[$stage] = ($counts[$stage] ?? 0) + (int) $row->total;
            });

        $page = $matching()
            ->when($data['stage'] ?? null, fn (Builder $query, string $stage): Builder => $query->inWorkflowStage($stage))
            ->with(['customer', 'items.product', 'items.productVariant', 'resellerCommission'])
            ->latest('order_date')->latest('id')
            ->paginate(self::PER_PAGE, ['*'], 'page', $data['page'] ?? 1);

        return response()->json([
            'data' => $page->getCollection()->map(fn (Order $order): array => $this->summary($order, $this->isStaff($request)))->all(),
            'counts' => $counts,
            'page' => $page->currentPage(),
            'pages' => $page->lastPage(),
        ]);
    }

    public function show(Request $request, string $number): JsonResponse
    {
        $order = $this->reseller($request)->resellerOrders()
            ->where('order_number', $number)
            ->with(['customer', 'items.product', 'items.productVariant', 'resellerCommission', 'resellerAdvancePayments', 'latestCourierBooking.provider'])
            ->firstOrFail();

        return response()->json(['data' => $this->detail($order, $this->isStaff($request))]);
    }

    /** What the order form needs: the reseller's products, regular customers and where to send an advance. */
    public function options(Request $request): JsonResponse
    {
        $reseller = $this->reseller($request);
        $catalog = $this->placement->catalog($reseller);
        $picks = ResellerProduct::query()->where('customer_id', $reseller->getKey())->get()->keyBy('product_id');
        $rate = ResellerBuyingRate::for($reseller);

        return response()->json(['data' => [
            'products' => $catalog->map(function (Product $product) use ($picks, $rate): array {
                $pick = $picks->get($product->getKey());
                $suggested = $this->placement->suggestedPrice($product);
                // With no wholesale rate the normal price is the lowest one (as the order is priced).
                $cost = $product->has_variants ? null : ResellerPricing::basePrice($product, $rate) ?? $suggested;

                return [
                    'id' => (int) $product->getKey(),
                    'name' => $product->name,
                    'image' => $this->photo($product),
                    'stock' => (int) $product->stock,
                    'preorder' => (bool) $product->is_preorder,
                    'cost' => $cost,
                    'price' => $product->has_variants ? null : round(max((float) ($pick?->price ?? $suggested), $cost), 2),
                    'options' => $product->has_variants
                        ? $product->activeVariants->map(fn (ProductVariant $variant): array => [
                            'id' => (int) $variant->getKey(),
                            'name' => $variant->label() ?: ($variant->sku ?: '#'.$variant->getKey()),
                            'stock' => (int) $variant->stock,
                            'cost' => $variant->resellerCost($rate),
                            'price' => ResellerPricing::variantPrice($variant, isset($pick?->variant_prices[$variant->getKey()]) ? (float) $pick->variant_prices[$variant->getKey()] : null, $rate),
                        ])->values()->all()
                        : [],
                ];
            })->values()->all(),
            'customers' => $this->regularCustomers($reseller),
            'pay_to' => $this->courier->paymentMethods($reseller->company)->map(fn (StorefrontPaymentMethod $method): array => [
                'id' => (int) $method->getKey(),
                'name' => $method->name,
                'number' => $method->account_number,
                'instructions' => $method->instructions,
            ])->values()->all(),
            // The store's active online gateway, when it has one set up (owner decision 2026-10-14): id "online".
            'online' => ($gateway = $this->courier->onlineGateway($reseller->company)) ? ResellerOwnCourierService::ONLINE_GATEWAYS[$gateway] : null,
        ]]);
    }

    /** Live totals. Nothing is saved. A line that cannot be priced yet answers 422 with what is wrong. */
    public function quote(Request $request): JsonResponse
    {
        $data = $request->validate($this->lineRules() + ['address' => ['nullable', 'string', 'max:1000']]);
        $method = $data['method'];
        $isStaff = $this->isStaff($request);
        $quote = $this->apiErrors(fn (): array => $this->placement->quote(
            $this->reseller($request), $this->lines($data), (string) ($data['address'] ?? ''), $method === 'own', $method === 'zero',
        ));

        return response()->json(['data' => [
            // The profit is the owner's own money: their staff do not see it, as on the portal.
            'lines' => array_map(fn (array $item): array => [
                'subtotal' => $item['subtotal'],
                'profit' => $isStaff || $item['reseller_base_price'] === null ? null : round(($item['unit_price'] - $item['reseller_base_price']) * $item['quantity'], 2),
            ], $quote['items']),
            'area' => blank($data['address'] ?? null) || $method === 'own' ? null : $quote['delivery_area'],
            'subtotal' => $quote['subtotal'],
            'delivery' => $quote['shipping_fee'],
            'packaging' => $quote['packaging_fee'],
            'vat' => $quote['vat'],
            'total' => $quote['total'],
            'deposit' => $quote['deposit_used'],
            'to_send' => $quote['to_send'],
            'balance_covers' => $method === 'zero' && $quote['to_send'] <= max(0.0, $this->commissions->balances($this->reseller($request))['available']),
            'collect' => match ($method) {
                'zero' => 0.0,
                'own' => $quote['customer_total'],
                default => $quote['total'],
            },
            'profit' => $method === 'store' && ! $isStaff ? $quote['commission'] : null,
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->lineRules() + $this->buyerRules() + $this->advanceRules() + ['note' => ['nullable', 'string', 'max:1000'], 'separate_order' => ['nullable', 'boolean']]);
        $reseller = $this->reseller($request);

        return $this->once($request, 'order', fn (): array => $this->apiErrors(fn (): array => $this->returningToPanel($data, function () use ($reseller, $data): array {
            $payment = $this->payment($data);
            $order = $this->placement->place(
                $reseller,
                ['name' => $data['name'], 'phone' => $data['phone'], 'address' => $this->oneLine($data['address']), 'note' => $data['note'] ?? null],
                $this->lines($data),
                $data['method'] === 'own' ? $payment + ['courier_name' => $data['courier_name'] ?? null, 'parcel_id' => (string) ($data['parcel_id'] ?? '')] : null,
                $data['method'] === 'zero' ? $payment : null,
                // Said when the customer already has an order from this reseller today with the same product.
                (bool) ($data['separate_order'] ?? false),
            );

            return ['number' => $order->order_number] + $this->onlinePage($order);
        })));
    }

    /**
     * Sends the advance of an order already made again: after a rejected or short payment, or to pay online instead
     * (the portal's "Send payment again"). Only while the order still asks for one.
     */
    public function pay(Request $request, string $number): JsonResponse
    {
        $data = $request->validate($this->advanceRules());
        $order = $this->ownOrder($request, $number);

        if (! $order->isResellerPrepaid() || $order->status === Order::STATUS_CANCELLED
            || ! in_array($this->courier->paymentState($order), ['rejected', 'short', 'paying', 'missing'], true)) {
            return $this->fail('nothing_to_pay', 422);
        }

        return $this->once($request, 'order-payment-'.$order->getKey(), fn (): array => $this->apiErrors(fn (): array => $this->returningToPanel($data, function () use ($order, $data): array {
            $this->courier->submitPayment($order, $this->payment($data), '');

            return ['number' => $order->order_number] + $this->onlinePage($order->fresh());
        })));
    }

    /**
     * Back from the gateway: the gateway itself is asked whether the money arrived (nothing on the address is
     * trusted), as on the portal's return page. Safe to repeat; the webhook enters it as well.
     */
    public function finishPayment(Request $request, string $number): JsonResponse
    {
        $data = $request->validate(['payment' => ['required', 'integer'], 'ref' => ['required', 'string', 'max:128'], 'trx_id' => ['nullable', 'string', 'max:100']]);
        $order = $this->ownOrder($request, $number);
        $payment = $order->resellerAdvancePayments()->reorder()->whereKey($data['payment'])->first();

        if (! $payment || ! $this->courier->isOnline($payment) || ! Signing::matches(Signing::paymentRef($payment), $data['ref'])) {
            return $this->fail('payment_not_found', 404);
        }

        if ($payment->status !== StorefrontPayment::STATUS_COMPLETED) {
            try {
                app(StorefrontPaymentService::class)->verifyAndFinalize($payment, $payment->siteSetting(), transactionId: $data['trx_id'] ?? null);
            } catch (\Throwable $exception) {
                Log::warning('StorX reseller online advance could not be verified on return', ['payment' => $payment->getKey(), 'error' => $exception->getMessage()]);
            }
        }

        return response()->json(['data' => ['paid' => $payment->refresh()->status === StorefrontPayment::STATUS_COMPLETED]]);
    }

    /** This reseller's order with that number, or a 404 (another reseller's too). */
    protected function ownOrder(Request $request, string $number): Order
    {
        return Order::query()->where('reseller_customer_id', $this->reseller($request)->getKey())->where('order_number', $number)->firstOrFail();
    }

    /**
     * An online payment returns to the StorX panel's own page for the order, never to an address of the caller's
     * choosing: `return_url` must be https on `app.<STORX_DOMAIN>` (http on app.localhost while developing).
     *
     * @param  array<string, mixed>  $data
     */
    protected function returningToPanel(array $data, Closure $run): mixed
    {
        if (($data['payment_method_id'] ?? null) !== ResellerOwnCourierService::ONLINE) {
            return $run();
        }

        $base = (string) ($data['return_url'] ?? '');
        $parts = parse_url($base) ?: [];
        $host = strtolower((string) ($parts['host'] ?? ''));
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $local = app()->environment(['local', 'testing']) && $scheme === 'http' && $host === 'app.localhost';

        if (! $local && ! ($scheme === 'https' && $host === StorxStoreAddress::host('app') && ! isset($parts['port']))
            || isset($parts['user']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw ValidationException::withMessages(['return_url' => __('The return address must be the StorX panel\'s own.')]);
        }

        return ResellerOwnCourierService::returningTo(
            fn (StorefrontPayment $payment): string => $base.'?'.http_build_query(['order' => $payment->order?->order_number, 'payment' => $payment->getKey(), 'ref' => Signing::paymentRef($payment)]),
            $run,
        );
    }

    /** @return array{payment_url?: string} the gateway's page, when this order waits for an online payment */
    protected function onlinePage(Order $order): array
    {
        $url = $this->courier->pendingOnlinePayment($order)?->payload['payment_url'] ?? null;

        return is_string($url) && str_starts_with($url, 'https://') ? ['payment_url' => $url] : [];
    }

    /** One order in a list. @return array<string, mixed> */
    public function summary(Order $order, bool $isStaff): array
    {
        $first = $order->items->first();

        return [
            'number' => $order->order_number,
            'stage' => $order->workflowStage(),
            'method' => $this->placement->currentMethod($order),
            'date' => $order->created_at?->toIso8601String(),
            'customer' => $order->deliveryName(),
            'phone' => $order->customer?->phone,
            'image' => $this->photo($first?->product, $first?->productVariant?->images),
            'collect' => $order->reseller_zero_condition ? 0.0 : $order->buyerTotal(),
            'profit' => $isStaff ? null : $this->profit($order),
        ];
    }

    /** @return array<string, mixed> */
    protected function detail(Order $order, bool $isStaff): array
    {
        $prepaid = $order->isResellerPrepaid();
        $booking = $order->reseller_own_courier ? null : $order->latestCourierBooking;

        return [
            ...$this->summary($order, $isStaff),
            'address' => $this->deliveryAddress($order),
            'note' => preg_match('/^Customer note: (.+)$/m', (string) $order->note, $found) ? trim($found[1]) : null,
            'items' => $order->items->map(fn (OrderItem $item): array => [
                'name' => $item->product?->name,
                'option' => $item->variant_label,
                'image' => $this->photo($item->product, $item->productVariant?->images),
                'quantity' => (int) $item->quantity,
                'price' => $order->lineUnitPrice($item),
                'subtotal' => $order->lineSubtotal($item),
            ])->all(),
            // What the bill is made of: the customer's prices, or on an advance order what the reseller pays the store.
            'bill' => [
                'subtotal' => round((float) $order->items->sum(fn (OrderItem $item): float => (float) $item->subtotal), 2),
                'discount' => (float) $order->discount,
                'vat' => (float) $order->vat,
                'delivery' => (float) $order->shipping_fee,
                'packaging' => (float) $order->packaging_fee,
                'total' => (float) $order->total_amount,
            ],
            'payment' => $prepaid ? $this->courier->paymentState($order) : null,
            'courier' => $order->reseller_own_courier ? $order->reseller_courier_name : $booking?->provider?->name,
            'parcel' => $order->reseller_own_courier ? $order->reseller_parcel_id : $booking?->tracking_id,
            'history' => $this->history($order),
            'can_edit' => $this->courier->canEdit($order),
            // An online payment started and not finished: back to the gateway's page (the portal's "Pay now").
            'pay_url' => $prepaid && $order->status !== Order::STATUS_CANCELLED ? ($this->onlinePage($order)['payment_url'] ?? null) : null,
            // The advance can be sent again (the portal's "Send payment again").
            'can_pay' => $prepaid && $order->status !== Order::STATUS_CANCELLED && in_array($this->courier->paymentState($order), ['rejected', 'short', 'paying', 'missing'], true),
            // What is still to be sent for it (the portal's "Send :amount").
            'to_send' => $prepaid && $order->status !== Order::STATUS_CANCELLED ? $this->courier->outstandingAmount($order) : null,
        ];
    }

    /** The commission; null when there is none to show (cancelled, or paid in advance: the reseller keeps the difference). */
    protected function profit(Order $order): ?float
    {
        $commission = $order->resellerCommission;

        return ! $commission || $commission->status === ResellerCommission::STATUS_CANCELLED || $order->isResellerPrepaid() ? null : (float) $commission->amount;
    }

    /** The address this order goes to; the customer's record may hold another one by now, or a reseller's own. */
    protected function deliveryAddress(Order $order): ?string
    {
        return preg_match('/^Delivery address: (.*?)(?=^Payment method: |\n|\z)/ms', (string) $order->note, $found) && filled(trim($found[1]))
            ? trim($found[1])
            : $order->deliveryAddress();
    }

    /** The stages the order went through, oldest first. @return list<array{stage: string, at: ?string}> */
    protected function history(Order $order): array
    {
        $steps = [['stage' => Order::STATUS_DRAFT, 'at' => $order->created_at?->toIso8601String()]];

        foreach (app(StorefrontOrderTrackingService::class)->updates($order)->reverse() as $update) {
            $stage = match (true) {
                $update['type'] === StorefrontOrderTrackingService::TYPE_ORDER => $update['status'],
                in_array($update['status'], Order::SHIPPING_DELIVERY_STATUSES, true) => Order::STAGE_SHIPPING,
                default => null,
            };

            // The delivery field, the courier log and the order's own status can all report one step.
            if (in_array($stage, self::WORKFLOW, true) && ! in_array($stage, array_column($steps, 'stage'), true)) {
                $steps[] = ['stage' => $stage, 'at' => $update['time']?->toIso8601String()];
            }
        }

        // Imported or bulk-changed orders may have no log of the stage they are in.
        if (! in_array($order->workflowStage(), array_column($steps, 'stage'), true)) {
            $steps[] = ['stage' => $order->workflowStage(), 'at' => null];
        }

        return $steps;
    }

    /** @return Builder<Order> */
    protected function matching(Request $request, string $search): Builder
    {
        $like = '%'.addcslashes($search, '%_\\').'%';

        return $this->reseller($request)->resellerOrders()->getQuery()->when($search !== '', fn (Builder $query): Builder => $query
            ->where(fn (Builder $any): Builder => $any
                ->where('order_number', 'like', $like)
                ->orWhere('customer_name', 'like', $like)
                ->orWhereHas('customer', fn (Builder $customer): Builder => $customer->where('name', 'like', $like)->orWhere('phone', 'like', $like))));
    }

    /** The people this reseller sent the latest orders to. @return list<array<string, mixed>> */
    public function regularCustomers(Customer $reseller, int $limit = 6): array
    {
        return $reseller->resellerOrders()->with('customer')->latest('id')->limit(60)->get()
            ->filter(fn (Order $order): bool => $order->customer !== null)
            ->unique('customer_id')->take($limit)
            ->map(fn (Order $order): array => [
                'id' => (int) $order->customer_id,
                'name' => $order->deliveryName(),
                'phone' => $order->customer->phone,
                'address' => $this->deliveryAddress($order),
            ])->values()->all();
    }

    /** @return array<string, mixed> */
    protected function lineRules(): array
    {
        return [
            'method' => ['required', 'in:store,own,zero'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            // Changing an order: a line that is already on it.
            'items.*.item_id' => ['nullable', 'integer'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.variant_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['nullable', 'integer', 'max:99999'],
            'items.*.price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ];
    }

    /** @return array<string, mixed> */
    protected function buyerRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:40', function (string $attribute, mixed $value, Closure $fail): void {
                if ($this->policies->normalizeLocalPhone((string) $value) === null) {
                    $fail(__('Enter a valid phone number.'));
                }
            }],
            'address' => ['required', 'string', 'max:1000'],
        ];
    }

    /** The parcel and the advance payment of an own-courier or zero condition order. @return array<string, mixed> */
    protected function advanceRules(): array
    {
        return [
            'courier_name' => ['nullable', 'string', 'max:100'],
            'parcel_id' => ['nullable', 'string', 'max:100'],
            // A send-money method's id, "balance", or "online" (the store's gateway; then `return_url` is needed).
            'payment_method_id' => ['nullable', 'regex:/^(\d{1,18}|balance|online)$/'],
            'return_url' => ['nullable', 'string', 'max:500'],
            'sender' => ['nullable', 'string', 'max:40'],
            'transaction_id' => ['nullable', 'string', 'max:100'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ];
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    protected function payment(array $data): array
    {
        return [
            'payment_method_id' => $data['payment_method_id'] ?? null,
            'sender' => (string) ($data['sender'] ?? ''),
            'transaction_id' => (string) ($data['transaction_id'] ?? ''),
            'amount' => $data['amount'] ?? null,
        ];
    }

    /** An address is kept as one line of the order's note. */
    protected function oneLine(string $address): string
    {
        return trim(preg_replace('/\s+/u', ' ', $address));
    }

    /** @param array<string, mixed> $data */
    protected function lines(array $data): array
    {
        return array_map(fn (array $line): array => [
            'item_id' => $line['item_id'] ?? null,
            'product_id' => $line['product_id'] ?? null,
            'variant_id' => $line['variant_id'] ?? null,
            'quantity' => $line['quantity'] ?? null,
            'price' => $line['price'] ?? null,
        ], array_values($data['items']));
    }
}
