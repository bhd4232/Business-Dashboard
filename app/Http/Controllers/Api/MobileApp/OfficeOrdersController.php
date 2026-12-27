<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Ims\Warehouse\SellingFigures;
use App\Models\Account;
use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\CourierManager;
use App\Services\CustomerOrderSummaryService;
use App\Services\MobileAppStaffAccess;
use App\Services\OrderDeliveryService;
use App\Services\OrderStatusWorkflowService;
use App\Services\OrderStockCheckService;
use App\Services\OrderSummaryCardPdfService;
use App\Support\UnitSerials;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * ERP Orders & Customers on the mobile app (docs/mobile-app/ORDERS-API-PLAN.md).
 *
 * Accessible to any active ERP staff member with `sales.view` (and `sales.update`
 * for stage transitions and order payments) across their assigned companies
 * (MobileAppStaffAccess), independent of `ims.office.access`. Every rule and
 * calculation comes straight from Order, OrderStatusWorkflowService,
 * OrderPayment, OrderDeliveryService and CustomerOrderSummaryService.
 */
class OfficeOrdersController extends Controller
{
    public const LIST_LIMIT = 80;

    public function __construct(
        protected MobileAppStaffAccess $staffAccess,
        protected CompanyContext $context,
        protected OrderStatusWorkflowService $workflow,
        protected OrderDeliveryService $delivery,
        protected CustomerOrderSummaryService $customerSummary,
        protected OrderStockCheckService $stockCheck,
        protected CourierManager $couriers,
        protected OrderSummaryCardPdfService $summaryPdf,
    ) {}

    public function orders(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission('sales.view')) {
            return $this->forbidden();
        }

        $status = trim((string) $request->query('status', ''));
        $search = trim((string) $request->query('q', ''));
        $companyFilter = (int) $request->query('company_id', 0);

        // Warehouse → Selling opens this list already narrowed (owner 2026-12-24): one source
        // (`source`, a website order also `site` = its storefront setting, 0 = none), the days
        // (`period` as SellingFigures::range()), and `counted=1` for only the orders the sales count.
        $source = trim((string) $request->query('source', ''));
        $site = $request->has('site') ? (int) $request->query('site') : null;
        $counted = $request->boolean('counted');
        $days = $request->filled('period')
            ? SellingFigures::range((string) $request->query('period'), $request->query('from'), $request->query('to'))
            : null;

        $narrow = function (Builder $query) use ($source, $site, $counted, $days): Builder {
            return $query
                ->when($source !== '', fn (Builder $q) => $source === Order::SOURCE_ADMIN
                    ? $q->where(fn (Builder $inner) => $inner->where('source', $source)->orWhereNull('source'))
                    : $q->where('source', $source))
                ->when($site !== null, fn (Builder $q) => $site > 0 ? $q->where('storefront_setting_id', $site) : $q->whereNull('storefront_setting_id'))
                ->when($counted, fn (Builder $q) => $q->whereIn('status', Order::ACCOUNTED_STATUSES))
                ->when($days !== null, fn (Builder $q) => $q
                    ->whereDate('order_date', '>=', $days[1]->toDateString())
                    ->whereDate('order_date', '<=', $days[2]->toDateString()));
        };

        $siteName = null;
        $counts = ['all' => 0, 'waiting' => 0, 'confirmed' => 0, 'processing' => 0, 'shipping' => 0, 'completed' => 0, 'cancelled' => 0, 'returned' => 0];
        $items = [];

        foreach ($this->staffAccess->companiesFor($user) as $company) {
            if ($companyFilter > 0 && (int) $company->getKey() !== $companyFilter) {
                continue;
            }

            $this->context->within($company, function () use ($company, $status, $search, $narrow, $site, &$siteName, &$counts, &$items): void {
                if ($site !== null && $site > 0 && $siteName === null) {
                    $setting = StorefrontSetting::query()->find($site);
                    $siteName = $setting instanceof StorefrontSetting ? ($setting->siteDomain() ?: $setting->siteTypeLabel()) : null;
                }

                $counts['all'] += $narrow(Order::query())->count();
                $counts['waiting'] += $narrow(Order::query())->where('status', Order::STATUS_DRAFT)->count();
                $counts['confirmed'] += $narrow(Order::query())->where('status', Order::STATUS_CONFIRMED)->count();
                $counts['processing'] += $narrow(Order::query())
                    ->where('status', Order::STATUS_PROCESSING)
                    ->whereNotIn('delivery_status', Order::SHIPPING_DELIVERY_STATUSES)
                    ->count();
                $counts['shipping'] += $narrow(Order::query())
                    ->where('status', Order::STATUS_PROCESSING)
                    ->whereIn('delivery_status', Order::SHIPPING_DELIVERY_STATUSES)
                    ->count();
                $counts['completed'] += $narrow(Order::query())->where('status', Order::STATUS_COMPLETED)->count();
                $counts['cancelled'] += $narrow(Order::query())->where('status', Order::STATUS_CANCELLED)->count();
                $counts['returned'] += $narrow(Order::query())->whereIn('status', [Order::STATUS_RETURNED, Order::STATUS_REFUNDED])->count();

                $rows = $narrow(Order::query())
                    ->with(['customer:id,name,phone', 'courierBookings' => fn ($q) => $q->latest('id')->limit(1)])
                    ->withCount('items')
                    ->when($status !== '' && $status !== 'all', function (Builder $query) use ($status): void {
                        if ($status === 'waiting') {
                            $query->where('status', Order::STATUS_DRAFT);
                        } elseif ($status === Order::STATUS_RETURNED) {
                            // Returned and refunded together, as Warehouse → Selling counts them.
                            $query->whereIn('status', [Order::STATUS_RETURNED, Order::STATUS_REFUNDED]);
                        } elseif ($status === Order::STAGE_SHIPPING) {
                            $query->where('status', Order::STATUS_PROCESSING)
                                ->whereIn('delivery_status', Order::SHIPPING_DELIVERY_STATUSES);
                        } elseif ($status === Order::STAGE_PROCESSING) {
                            $query->where('status', Order::STATUS_PROCESSING)
                                ->whereNotIn('delivery_status', Order::SHIPPING_DELIVERY_STATUSES);
                        } else {
                            $query->where('status', $status);
                        }
                    })
                    ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $q) => $q
                        ->where('order_number', 'like', '%'.$search.'%')
                        ->orWhere('customer_name', 'like', '%'.$search.'%')
                        ->orWhereHas('customer', fn (Builder $c) => $c
                            ->where('name', 'like', '%'.$search.'%')
                            ->orWhere('phone', 'like', '%'.$search.'%'))))
                    ->orderByDesc('order_date')
                    ->orderByDesc('id')
                    ->limit(self::LIST_LIMIT)
                    ->get();

                foreach ($rows as $order) {
                    $booking = $order->courierBookings->first();
                    $stage = $order->workflowStage();

                    $items[] = [
                        ...$this->companyKeys($company),
                        'id' => (int) $order->getKey(),
                        'order_number' => (string) $order->order_number,
                        'customer_name' => (string) ($order->deliveryName() ?? ''),
                        'customer_phone' => $order->customer?->phone,
                        'order_date' => $order->order_date?->toDateString(),
                        'status' => (string) $order->status,
                        'stage' => $stage,
                        'stage_label' => __(Order::WORKFLOW_STAGES[$stage] ?? ucfirst($stage)),
                        'delivery_method' => (string) ($order->delivery_method ?? Order::DELIVERY_COURIER),
                        'delivery_status' => (string) ($order->delivery_status ?? CourierBooking::STATUS_NOT_BOOKED),
                        'tracking_code' => $booking?->tracking_id,
                        'items_count' => (int) ($order->items_count ?? 0),
                        'total_amount' => $this->decimal($order->total_amount ?? 0),
                        'paid_amount' => $this->decimal($order->paid_amount ?? 0),
                        'due_amount' => $this->decimal($order->due_amount ?? 0),
                    ];
                }
            });
        }

        usort($items, fn (array $a, array $b): int => strcmp((string) ($b['order_date'] ?? ''), (string) ($a['order_date'] ?? '')) ?: ($b['id'] <=> $a['id']));

        return response()->json([
            'ok' => true,
            'counts' => $counts,
            'items' => array_slice($items, 0, self::LIST_LIMIT),
            // What the list was narrowed to, for the app's "filter on" pill; null for the full list.
            'narrowed' => ($source !== '' || $days !== null || $counted) ? [
                'source' => $source !== '' ? $source : null,
                'source_label' => $source !== '' ? SellingFigures::sourceLabel($source) : null,
                'site' => $siteName,
                'from' => $days ? $days[1]->toDateString() : null,
                'to' => $days ? $days[2]->toDateString() : null,
                'counted' => $counted,
            ] : null,
        ]);
    }

    public function createOptions(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission('sales.create')) {
            return $this->forbidden();
        }

        $companies = $this->staffAccess->companiesFor($user);

        if ($companies->isEmpty()) {
            return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);
        }

        $requestedId = (int) $request->query('company_id', 0);
        $company = $companies->first(fn (Company $c): bool => (int) $c->getKey() === $requestedId) ?? $companies->first();
        $search = trim((string) $request->query('q', ''));

        $payload = $this->context->within($company, function () use ($company, $search): array {
            $products = Product::query()
                ->where('is_active', true)
                ->with(['category:id,name', 'variants' => fn ($q) => $q->where('is_active', true)->orderBy('id')])
                ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $inner) => $inner
                    ->where('name', 'like', '%'.$search.'%')
                    ->orWhere('sku', 'like', '%'.$search.'%')))
                ->orderBy('name')
                ->limit(50)
                ->get()
                ->map(function (Product $product): array {
                    $unitPrice = (float) ($product->sale_price ?: $product->price ?: 0);

                    return [
                        'id' => (int) $product->getKey(),
                        'name' => (string) $product->name,
                        'sku' => $product->sku,
                        'price' => $this->decimal($unitPrice),
                        'stock' => (int) ($product->stock ?? 0),
                        // A lithium battery: each unit's QR code is scanned on the line (UnitSerials, owner 2026-12-27).
                        'needs_serial' => UnitSerials::needsScan($product),
                        'variants' => $product->variants->map(fn (ProductVariant $v): array => [
                            'id' => (int) $v->getKey(),
                            'label' => (string) ($v->name ?: $v->sku ?: '#'.$v->getKey()),
                            'price' => $this->decimal($v->sale_price ?: $v->price ?: $unitPrice),
                            'stock' => (int) ($v->stock ?? 0),
                        ])->values()->all(),
                    ];
                })->values()->all();

            $customers = Customer::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->limit(50)
                ->get(['id', 'name', 'phone', 'address'])
                ->map(fn (Customer $c): array => [
                    'id' => (int) $c->getKey(),
                    'name' => (string) $c->name,
                    'phone' => $c->phone,
                    'address' => $c->address,
                ])->values()->all();

            return [
                ...$this->companyKeys($company),
                'products' => $products,
                'customers' => $customers,
            ];
        });

        return response()->json([
            'ok' => true,
            ...$payload,
            'companies' => $companies->map(fn (Company $c): array => [
                'id' => (int) $c->getKey(),
                'name' => (string) $c->name,
                'currency' => strtoupper((string) ($c->currency ?: 'BDT')),
            ])->values()->all(),
            'delivery_methods' => array_values(array_map(fn (string $label, string $key): array => [
                'key' => $key,
                'label' => __($label),
            ], Order::DELIVERY_METHODS, array_keys(Order::DELIVERY_METHODS))),
            'payment_methods' => array_values(array_map(fn (string $label, string $key): array => [
                'key' => $key,
                'label' => __($label),
            ], OrderPayment::METHODS, array_keys(OrderPayment::METHODS))),
        ]);
    }

    public function store(Request $request, int $company): JsonResponse
    {
        return $this->inCompany($request, $company, 'sales.create', function (Company $company, User $user) use ($request): JsonResponse {
            $data = $request->validate([
                'customer_id' => ['nullable', 'integer'],
                'customer_name' => ['required_without:customer_id', 'nullable', 'string', 'max:150'],
                'customer_phone' => ['nullable', 'string', 'max:40'],
                'customer_address' => ['nullable', 'string', 'max:400'],
                'delivery_method' => ['required', 'string', Rule::in(array_keys(Order::DELIVERY_METHODS))],
                'shipping_fee' => ['nullable', 'numeric', 'min:0'],
                'discount' => ['nullable', 'numeric', 'min:0'],
                'advance_amount' => ['nullable', 'numeric', 'min:0'],
                'advance_method' => ['nullable', 'string', Rule::in(array_keys(OrderPayment::METHODS))],
                'note' => ['nullable', 'string', 'max:500'],
                'items' => ['required', 'array', 'min:1', 'max:40'],
                'items.*.product_id' => ['required', 'integer'],
                'items.*.product_variant_id' => ['nullable', 'integer'],
                'items.*.quantity' => ['required', 'integer', 'min:1'],
                'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
                'items.*.serial_numbers' => ['nullable', 'array', 'max:1000'],
                'items.*.serial_numbers.*' => ['nullable', 'string'],
            ]);

            // Each unit's scanned code (lithium batteries): cleaned, once per order, never one that already left.
            try {
                $serials = [];
                foreach (array_values($data['items']) as $i => $row) {
                    $serials[$i] = UnitSerials::clean($row['serial_numbers'] ?? null, (int) $row['quantity'], "items.$i.serial_numbers", __('A product'));
                }
                UnitSerials::assertUniqueAcross($serials);
                UnitSerials::assertNotSold(array_merge([], ...array_values($serials)));
            } catch (ValidationException $exception) {
                return response()->json(['ok' => false, 'error' => 'refused', 'message' => collect($exception->errors())->flatten()->first()], 422);
            }

            $customer = null;
            if (! empty($data['customer_id'])) {
                $customer = Customer::query()->find((int) $data['customer_id']);
                if (! $customer) {
                    return response()->json(['ok' => false, 'error' => 'refused', 'message' => __('Not found.')], 422);
                }
            } else {
                $phone = trim((string) ($data['customer_phone'] ?? ''));
                $name = trim((string) ($data['customer_name'] ?? ''));
                $address = trim((string) ($data['customer_address'] ?? ''));

                if ($phone !== '') {
                    $customer = Customer::matchOrRestore(fn (Builder $q) => $q->where('phone', $phone));
                }

                if (! $customer) {
                    $customer = Customer::query()->create([
                        'company_id' => $company->getKey(),
                        'name' => $name,
                        'phone' => $phone !== '' ? $phone : null,
                        'address' => $address !== '' ? $address : null,
                        'is_active' => true,
                    ]);
                } elseif ($address !== '' && blank($customer->address)) {
                    $customer->forceFill(['address' => $address])->save();
                }
            }

            $lines = [];
            foreach (array_values($data['items']) as $i => $row) {
                $product = Product::query()->find((int) $row['product_id']);
                if (! $product) {
                    return response()->json(['ok' => false, 'error' => 'refused', 'message' => __('Not found.')], 422);
                }
                $variant = null;
                if (! empty($row['product_variant_id'])) {
                    $variant = ProductVariant::query()
                        ->where('product_id', $product->getKey())
                        ->find((int) $row['product_variant_id']);
                    if (! $variant) {
                        return response()->json(['ok' => false, 'error' => 'refused', 'message' => __('Not found.')], 422);
                    }
                }
                $defaultPrice = (float) ($variant?->sale_price ?: $variant?->price ?: $product->sale_price ?: $product->price ?: 0);
                $lines[] = [
                    'product_id' => (int) $product->getKey(),
                    'product_variant_id' => $variant?->getKey() ? (int) $variant->getKey() : null,
                    'variant_label' => $variant?->name ?: null,
                    'quantity' => (int) $row['quantity'],
                    'unit_price' => isset($row['unit_price']) ? round((float) $row['unit_price'], 2) : round($defaultPrice, 2),
                    'unit_cost' => round((float) ($variant?->cost_price ?? $product->cost_price ?? 0), 2),
                    'serial_numbers' => $serials[$i] ?: null,
                ];
            }

            $shortages = $this->stockCheck->shortages($lines);
            if ($shortages !== []) {
                return response()->json([
                    'ok' => false,
                    'error' => 'refused',
                    'message' => __('Not enough stock: :products. Add stock or change the order first.', [
                        'products' => collect($shortages)
                            ->map(fn (array $line): string => __(':name (ordered :ordered, in stock :available)', $line))
                            ->implode('; '),
                    ]),
                ], 422);
            }

            try {
                $created = DB::transaction(function () use ($company, $customer, $data, $lines): Order {
                    $order = Order::query()->create([
                        'company_id' => $company->getKey(),
                        'customer_id' => $customer->getKey(),
                        'customer_name' => $customer->name,
                        'order_date' => now()->toDateString(),
                        'status' => Order::STATUS_CONFIRMED,
                        'delivery_method' => (string) $data['delivery_method'],
                        'shipping_fee' => round((float) ($data['shipping_fee'] ?? 0), 2),
                        'discount' => round((float) ($data['discount'] ?? 0), 2),
                        'note' => filled($data['note'] ?? null) ? trim((string) $data['note']) : null,
                        'source' => Order::SOURCE_ADMIN,
                    ]);

                    foreach ($lines as $line) {
                        OrderItem::query()->create([
                            'company_id' => $company->getKey(),
                            'order_id' => $order->getKey(),
                            ...$line,
                        ]);
                    }

                    $order->refresh();
                    $advance = round((float) ($data['advance_amount'] ?? 0), 2);
                    if ($advance > 0) {
                        $total = round((float) $order->total_amount, 2);
                        if ($advance > $total) {
                            throw ValidationException::withMessages([
                                'advance_amount' => __('Only :due is still due on this order.', ['due' => number_format($total, 2)]),
                            ]);
                        }
                        $order->payments()->create([
                            'company_id' => $company->getKey(),
                            'type' => $advance >= $total ? OrderPayment::TYPE_FINAL : OrderPayment::TYPE_ADVANCE,
                            'method' => (string) ($data['advance_method'] ?? 'cash'),
                            'amount' => $advance,
                            'paid_at' => now()->toDateString(),
                        ]);
                    }

                    return $order->refresh();
                });
            } catch (ValidationException $exception) {
                return response()->json([
                    'ok' => false,
                    'error' => 'refused',
                    'message' => collect($exception->errors())->flatten()->first() ?? __('Could not save order.'),
                ], 422);
            }

            $created->load([
                'customer:id,name,phone,email,address',
                'items.product:id,name,sku',
                'payments' => fn ($q) => $q->orderByDesc('paid_at')->orderByDesc('id'),
                'courierBookings' => fn ($q) => $q->with('provider:id,name')->latest('id')->limit(1),
            ]);

            return response()->json(['ok' => true, ...$this->orderDetailPayload($company, $user, $created)], 201);
        });
    }

    public function bookCourier(Request $request, int $company, int $order): JsonResponse
    {
        return $this->inCompany($request, $company, 'sales.update', function (Company $company, User $user) use ($request, $order): JsonResponse {
            $data = $request->validate([
                'provider_id' => ['required', 'integer'],
                'note' => ['nullable', 'string', 'max:300'],
            ]);

            $record = Order::query()->findOrFail($order);

            if ($blocker = $record->courierBookingBlocker()) {
                return response()->json(['ok' => false, 'error' => 'refused', 'message' => $blocker], 422);
            }

            $provider = CourierProvider::query()->where('is_active', true)->find((int) $data['provider_id']);
            if (! $provider) {
                return response()->json(['ok' => false, 'error' => 'refused', 'message' => __('Not found.')], 422);
            }

            try {
                $this->couriers->create($record, $provider, array_filter([
                    'note' => filled($data['note'] ?? null) ? trim((string) $data['note']) : null,
                ]));
            } catch (ValidationException $exception) {
                return response()->json([
                    'ok' => false,
                    'error' => 'refused',
                    'message' => collect($exception->errors())->flatten()->first() ?? __('Could not book courier.'),
                ], 422);
            } catch (RuntimeException $exception) {
                return response()->json([
                    'ok' => false,
                    'error' => 'refused',
                    'message' => $exception->getMessage(),
                ], 422);
            }

            $record->refresh()->load([
                'customer:id,name,phone,email,address',
                'items.product:id,name,sku',
                'payments' => fn ($q) => $q->orderByDesc('paid_at')->orderByDesc('id'),
                'courierBookings' => fn ($q) => $q->with('provider:id,name')->latest('id')->limit(1),
            ]);

            return response()->json(['ok' => true, ...$this->orderDetailPayload($company, $user, $record)]);
        });
    }

    public function handover(Request $request, int $company, int $order): JsonResponse
    {
        return $this->inCompany($request, $company, 'sales.update', function (Company $company, User $user) use ($request, $order): JsonResponse {
            $data = $request->validate([
                'reference' => ['nullable', 'string', 'max:150'],
            ]);

            $record = Order::query()->findOrFail($order);

            try {
                $updated = $this->delivery->markHandedOver($record, $data['reference'] ?? null);
            } catch (ValidationException $exception) {
                return response()->json([
                    'ok' => false,
                    'error' => 'refused',
                    'message' => collect($exception->errors())->flatten()->first() ?? __('Could not mark handed over.'),
                ], 422);
            }

            $updated->load([
                'customer:id,name,phone,email,address',
                'items.product:id,name,sku',
                'payments' => fn ($q) => $q->orderByDesc('paid_at')->orderByDesc('id'),
                'courierBookings' => fn ($q) => $q->with('provider:id,name')->latest('id')->limit(1),
            ]);

            return response()->json(['ok' => true, ...$this->orderDetailPayload($company, $user, $updated)]);
        });
    }

    public function summaryPdf(Request $request, int $company, int $order): Response
    {
        return $this->inCompany($request, $company, 'sales.view', function () use ($order): Response {
            $record = Order::query()->findOrFail($order);
            $bytes = $this->summaryPdf->render($record);

            if ($bytes === null) {
                return response()->json([
                    'ok' => false,
                    'error' => 'unavailable',
                    'message' => $this->summaryPdf->problem() ?? __('PDF is not available right now.'),
                ], 503);
            }

            $safeName = preg_replace('/[^A-Za-z0-9._-]/', '-', (string) $record->order_number) ?: 'order';

            return response($bytes, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="order-'.$safeName.'.pdf"',
            ]);
        });
    }

    public function recordCustomerPayment(Request $request, int $company, int $customer): JsonResponse
    {
        return $this->inCompany($request, $company, 'sales.create', function (Company $company, User $user) use ($request, $customer): JsonResponse {
            $data = $request->validate([
                'amount' => ['required', 'numeric', 'gt:0'],
                'account_id' => ['required', 'integer'],
                'method' => ['required', 'string', Rule::in(array_keys(CustomerPayment::METHODS))],
                'reference' => ['nullable', 'string', 'max:120'],
                'note' => ['nullable', 'string', 'max:300'],
            ]);

            $record = Customer::query()->findOrFail($customer);
            $account = Account::query()->where('is_active', true)->find((int) $data['account_id']);
            if (! $account) {
                return response()->json(['ok' => false, 'error' => 'refused', 'message' => __('Not found.')], 422);
            }

            try {
                CustomerPayment::query()->create([
                    'company_id' => $company->getKey(),
                    'customer_id' => $record->getKey(),
                    'account_id' => $account->getKey(),
                    'amount' => round((float) $data['amount'], 2),
                    'payment_date' => now()->toDateString(),
                    'method' => (string) $data['method'],
                    'reference' => filled($data['reference'] ?? null) ? trim((string) $data['reference']) : null,
                    'note' => filled($data['note'] ?? null) ? trim((string) $data['note']) : null,
                ]);
            } catch (ValidationException $exception) {
                return response()->json([
                    'ok' => false,
                    'error' => 'refused',
                    'message' => collect($exception->errors())->flatten()->first() ?? __('Could not record payment.'),
                ], 422);
            }

            return response()->json(['ok' => true, ...$this->customerDetailPayload($company, $user, $record->fresh())]);
        });
    }

    public function show(Request $request, int $company, int $order): JsonResponse
    {
        return $this->inCompany($request, $company, 'sales.view', function (Company $company, User $user) use ($order): JsonResponse {
            $record = Order::query()
                ->with([
                    'customer:id,name,phone,email,address',
                    'items.product:id,name,sku',
                    'payments' => fn ($q) => $q->orderByDesc('paid_at')->orderByDesc('id'),
                    'courierBookings' => fn ($q) => $q->with('provider:id,name')->latest('id')->limit(1),
                ])
                ->findOrFail($order);

            return response()->json(['ok' => true, ...$this->orderDetailPayload($company, $user, $record)]);
        });
    }

    public function transitionStage(Request $request, int $company, int $order): JsonResponse
    {
        return $this->inCompany($request, $company, 'sales.update', function (Company $company, User $user) use ($request, $order): JsonResponse {
            $data = $request->validate([
                'stage' => ['required', 'string', Rule::in(array_keys(Order::WORKFLOW_STAGES))],
                'reason' => ['nullable', 'string', 'max:500'],
            ]);

            $record = Order::query()->findOrFail($order);

            try {
                $updated = $this->workflow->transition(
                    $record,
                    (string) $data['stage'],
                    $data['reason'] ?? null,
                    'mobile_app',
                    (int) $user->getKey(),
                );
            } catch (ValidationException $exception) {
                return response()->json([
                    'ok' => false,
                    'error' => 'refused',
                    'message' => collect($exception->errors())->flatten()->first() ?? __('Could not update order stage.'),
                ], 422);
            }

            $updated->load([
                'customer:id,name,phone,email,address',
                'items.product:id,name,sku',
                'payments' => fn ($q) => $q->orderByDesc('paid_at')->orderByDesc('id'),
                'courierBookings' => fn ($q) => $q->with('provider:id,name')->latest('id')->limit(1),
            ]);

            return response()->json(['ok' => true, ...$this->orderDetailPayload($company, $user, $updated)]);
        });
    }

    public function recordPayment(Request $request, int $company, int $order): JsonResponse
    {
        return $this->inCompany($request, $company, 'sales.update', function (Company $company, User $user) use ($request, $order): JsonResponse {
            $data = $request->validate([
                'amount' => ['required', 'numeric', 'gt:0'],
                'method' => ['required', 'string', Rule::in(array_keys(OrderPayment::METHODS))],
                'note' => ['nullable', 'string', 'max:300'],
            ]);

            $record = Order::query()->findOrFail($order);
            $due = round(max((float) $record->total_amount - (float) $record->paid_amount, 0), 2);
            $amount = round((float) $data['amount'], 2);

            if ($due <= 0) {
                return response()->json([
                    'ok' => false,
                    'error' => 'refused',
                    'message' => __('Only :due is still due on this order.', ['due' => number_format(0, 2)]),
                ], 422);
            }

            if ($amount > $due) {
                return response()->json([
                    'ok' => false,
                    'error' => 'refused',
                    'message' => __('Only :due is still due on this order.', ['due' => number_format($due, 2)]),
                ], 422);
            }

            DB::transaction(function () use ($record, $amount, $due, $data): void {
                $record->payments()->create([
                    'company_id' => $record->company_id,
                    'type' => $amount >= $due ? OrderPayment::TYPE_FINAL : OrderPayment::TYPE_PARTIAL,
                    'method' => (string) $data['method'],
                    'amount' => $amount,
                    'note' => filled($data['note'] ?? null) ? trim((string) $data['note']) : null,
                    'paid_at' => now()->toDateString(),
                ]);
            });

            $record->refresh();
            if (! $record->usesCourier()) {
                $record = $this->delivery->completeWhenSettled($record);
            }

            $record->load([
                'customer:id,name,phone,email,address',
                'items.product:id,name,sku',
                'payments' => fn ($q) => $q->orderByDesc('paid_at')->orderByDesc('id'),
                'courierBookings' => fn ($q) => $q->with('provider:id,name')->latest('id')->limit(1),
            ]);

            return response()->json(['ok' => true, ...$this->orderDetailPayload($company, $user, $record)]);
        });
    }

    public function customers(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission('sales.view')) {
            return $this->forbidden();
        }

        $search = trim((string) $request->query('q', ''));
        // One company only, when Warehouse → Selling opens the list (owner 2026-12-24).
        $companyFilter = (int) $request->query('company_id', 0);
        $items = [];

        foreach ($this->staffAccess->companiesFor($user) as $company) {
            if ($companyFilter > 0 && (int) $company->getKey() !== $companyFilter) {
                continue;
            }

            $this->context->within($company, function () use ($company, $search, &$items): void {
                $rows = Customer::query()
                    ->withCount(['orders' => fn (Builder $q) => $q->whereIn('status', Order::ACCOUNTED_STATUSES)])
                    ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $inner) => $inner
                        ->where('name', 'like', '%'.$search.'%')
                        ->orWhere('phone', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%')))
                    ->orderBy('name')
                    ->limit(self::LIST_LIMIT)
                    ->get();

                foreach ($rows as $customer) {
                    $items[] = [
                        ...$this->companyKeys($company),
                        'id' => (int) $customer->getKey(),
                        'name' => (string) $customer->name,
                        'phone' => $customer->phone,
                        'address' => $customer->address,
                        'customer_type' => (string) ($customer->customer_type ?? 'regular'),
                        'orders_count' => (int) ($customer->orders_count ?? 0),
                        'due_amount' => $this->decimal($customer->current_balance ?? 0),
                    ];
                }
            });
        }

        usort($items, fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return response()->json(['ok' => true, 'items' => array_slice($items, 0, self::LIST_LIMIT)]);
    }

    public function customerShow(Request $request, int $company, int $customer): JsonResponse
    {
        return $this->inCompany($request, $company, 'sales.view', function (Company $company, User $user) use ($customer): JsonResponse {
            $record = Customer::query()->findOrFail($customer);

            return response()->json(['ok' => true, ...$this->customerDetailPayload($company, $user, $record)]);
        });
    }

    /** @return array<string, mixed> */
    protected function customerDetailPayload(Company $company, User $user, Customer $record): array
    {
        $summary = $this->customerSummary->for($record);
        $canRecord = $user->hasPermission('sales.create');

        $recentOrders = $record->orders()
            ->orderByDesc('order_date')
            ->orderByDesc('id')
            ->limit(25)
            ->get()
            ->map(function (Order $order): array {
                $stage = $order->workflowStage();

                return [
                    'id' => (int) $order->getKey(),
                    'order_number' => (string) $order->order_number,
                    'order_date' => $order->order_date?->toDateString(),
                    'stage' => $stage,
                    'stage_label' => __(Order::WORKFLOW_STAGES[$stage] ?? ucfirst($stage)),
                    'total_amount' => $this->decimal($order->total_amount ?? 0),
                    'due_amount' => $this->decimal($order->due_amount ?? 0),
                ];
            })->values()->all();

        $accounts = $canRecord
            ? Account::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])->map(fn (Account $a): array => [
                'id' => (int) $a->getKey(),
                'name' => (string) $a->name,
            ])->values()->all()
            : [];

        return [
            ...$this->companyKeys($company),
            'id' => (int) $record->getKey(),
            'name' => (string) $record->name,
            'phone' => $record->phone,
            'email' => $record->email,
            'address' => $record->address,
            'customer_type' => (string) ($record->customer_type ?? 'regular'),
            'orders_count' => (int) $summary['orders'],
            'total_purchased' => $this->decimal($summary['purchased']),
            'total_paid' => $this->decimal($summary['paid']),
            'due_amount' => $this->decimal($summary['due']),
            'can_record_payment' => $canRecord && $accounts !== [],
            'accounts' => $accounts,
            'payment_methods' => array_values(array_map(fn (string $label, string $key): array => [
                'key' => $key,
                'label' => __($label),
            ], CustomerPayment::METHODS, array_keys(CustomerPayment::METHODS))),
            'recent_orders' => $recentOrders,
        ];
    }

    /** @return array<string, mixed> */
    protected function orderDetailPayload(Company $company, User $user, Order $order): array
    {
        $stage = $order->workflowStage();
        $booking = $order->courierBookings->first();
        $canUpdate = $user->hasPermission('sales.update');
        $activeBooking = $booking && in_array($booking->status, CourierBooking::ACTIVE_STATUSES, true);
        $canBookCourier = $canUpdate && $order->usesCourier() && ! $activeBooking && $order->courierBookingBlocker() === null;
        $canHandover = $canUpdate
            && ! $order->usesCourier()
            && in_array($order->status, [Order::STATUS_CONFIRMED, Order::STATUS_PROCESSING], true)
            && $order->delivery_status !== CourierBooking::STATUS_DELIVERED;
        $providers = $canBookCourier
            ? CourierProvider::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get(['id', 'name', 'driver'])
                ->map(fn (CourierProvider $p): array => ['id' => (int) $p->getKey(), 'name' => (string) $p->name, 'driver' => (string) $p->driver])
                ->values()->all()
            : [];

        return [
            ...$this->companyKeys($company),
            'id' => (int) $order->getKey(),
            'order_number' => (string) $order->order_number,
            'order_date' => $order->order_date?->toDateString(),
            'status' => (string) $order->status,
            'stage' => $stage,
            'stage_label' => __(Order::WORKFLOW_STAGES[$stage] ?? ucfirst($stage)),
            'delivery_method' => (string) ($order->delivery_method ?? Order::DELIVERY_COURIER),
            'delivery_status' => (string) ($order->delivery_status ?? CourierBooking::STATUS_NOT_BOOKED),
            'note' => $order->note,
            'customer_id' => $order->customer_id ? (int) $order->customer_id : null,
            'customer_name' => (string) ($order->deliveryName() ?? ''),
            'customer_phone' => $order->customer?->phone,
            'customer_address' => $order->deliveryAddress(),
            'subtotal' => $this->decimal($order->subtotal ?? 0),
            'discount' => $this->decimal($order->discount ?? 0),
            'shipping_fee' => $this->decimal($order->shipping_fee ?? 0),
            'total_amount' => $this->decimal($order->total_amount ?? 0),
            'paid_amount' => $this->decimal($order->paid_amount ?? 0),
            'due_amount' => $this->decimal($order->due_amount ?? 0),
            'courier' => $booking ? [
                'provider' => $booking->provider?->name,
                'tracking_code' => $booking->tracking_id,
                'status' => (string) $booking->status,
            ] : null,
            'can_update' => $canUpdate,
            'can_book_courier' => $canBookCourier && $providers !== [],
            'can_handover' => $canHandover,
            'courier_providers' => $providers,
            'allowed_stages' => $canUpdate
                ? array_values(array_map(fn (string $s): array => [
                    'key' => $s,
                    'label' => __(Order::WORKFLOW_STAGES[$s] ?? ucfirst($s)),
                    'reason_required' => in_array($s, Order::REASON_REQUIRED_STAGES, true),
                ], $order->allowedWorkflowStages()))
                : [],
            'payment_methods' => array_values(array_map(fn (string $label, string $key): array => [
                'key' => $key,
                'label' => __($label),
            ], OrderPayment::METHODS, array_keys(OrderPayment::METHODS))),
            'items' => $order->items->map(fn (OrderItem $item): array => [
                'id' => (int) $item->getKey(),
                'name' => (string) ($item->product?->name ?? __('Product')),
                'variant' => $item->variant_label,
                'quantity' => (int) $item->quantity,
                'unit_price' => $this->decimal($item->unit_price ?? 0),
                'subtotal' => $this->decimal($item->subtotal ?? 0),
            ])->values()->all(),
            'payments' => $order->payments->map(fn (OrderPayment $payment): array => [
                'id' => (int) $payment->getKey(),
                'amount' => $this->decimal($payment->amount ?? 0),
                'method' => OrderPayment::methodLabel($payment->method),
                'type' => (string) ($payment->type ?? ''),
                'paid_at' => $payment->paid_at?->toDateString(),
                'note' => $payment->note,
            ])->values()->all(),
        ];
    }

    /** @param  callable(Company, User): Response  $read */
    protected function inCompany(Request $request, int $companyId, string $permission, callable $read): Response
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission($permission)) {
            return $this->forbidden();
        }

        $company = $this->staffAccess->companiesFor($user)
            ->first(fn (Company $open): bool => (int) $open->getKey() === $companyId);

        if (! $company) {
            return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);
        }

        return $this->context->within($company, fn (): Response => $read($company, $user));
    }

    /** @return array{company_id: int, company_name: string, currency: string} */
    protected function companyKeys(Company $company): array
    {
        return [
            'company_id' => (int) $company->getKey(),
            'company_name' => (string) $company->name,
            'currency' => strtoupper((string) ($company->currency ?: 'BDT')),
        ];
    }

    protected function forbidden(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'no_permission', 'message' => __('You do not have permission to open this.')], 403);
    }

    protected function decimal(float|int|string $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
