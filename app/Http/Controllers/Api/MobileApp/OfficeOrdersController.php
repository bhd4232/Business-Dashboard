<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\CustomerOrderSummaryService;
use App\Services\MobileAppStaffAccess;
use App\Services\OrderDeliveryService;
use App\Services\OrderStatusWorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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

        $counts = ['all' => 0, 'confirmed' => 0, 'processing' => 0, 'shipping' => 0, 'completed' => 0];
        $items = [];

        foreach ($this->staffAccess->companiesFor($user) as $company) {
            if ($companyFilter > 0 && (int) $company->getKey() !== $companyFilter) {
                continue;
            }

            $this->context->within($company, function () use ($company, $status, $search, &$counts, &$items): void {
                $counts['all'] += Order::query()->count();
                $counts['confirmed'] += Order::query()->where('status', Order::STATUS_CONFIRMED)->count();
                $counts['processing'] += Order::query()
                    ->where('status', Order::STATUS_PROCESSING)
                    ->whereNotIn('delivery_status', Order::SHIPPING_DELIVERY_STATUSES)
                    ->count();
                $counts['shipping'] += Order::query()
                    ->where('status', Order::STATUS_PROCESSING)
                    ->whereIn('delivery_status', Order::SHIPPING_DELIVERY_STATUSES)
                    ->count();
                $counts['completed'] += Order::query()->where('status', Order::STATUS_COMPLETED)->count();

                $rows = Order::query()
                    ->with(['customer:id,name,phone', 'courierBookings' => fn ($q) => $q->latest('id')->limit(1)])
                    ->withCount('items')
                    ->when($status !== '' && $status !== 'all', function (Builder $query) use ($status): void {
                        if ($status === Order::STAGE_SHIPPING) {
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
                        'customer_name' => (string) ($order->customer?->name ?? $order->customer_name ?? ''),
                        'customer_phone' => $order->customer?->phone,
                        'order_date' => $order->order_date?->toDateString(),
                        'status' => (string) $order->status,
                        'stage' => $stage,
                        'stage_label' => __(Order::WORKFLOW_STAGES[$stage] ?? ucfirst($stage)),
                        'delivery_method' => (string) ($order->delivery_method ?? Order::DELIVERY_COURIER),
                        'delivery_status' => (string) ($order->delivery_status ?? CourierBooking::STATUS_NOT_BOOKED),
                        'tracking_code' => $booking?->tracking_code,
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
        ]);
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
        $items = [];

        foreach ($this->staffAccess->companiesFor($user) as $company) {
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
        return $this->inCompany($request, $company, 'sales.view', function (Company $company) use ($customer): JsonResponse {
            $record = Customer::query()->findOrFail($customer);
            $summary = $this->customerSummary->for($record);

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

            return response()->json([
                'ok' => true,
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
                'recent_orders' => $recentOrders,
            ]);
        });
    }

    /** @return array<string, mixed> */
    protected function orderDetailPayload(Company $company, User $user, Order $order): array
    {
        $stage = $order->workflowStage();
        $booking = $order->courierBookings->first();
        $canUpdate = $user->hasPermission('sales.update');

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
            'customer_name' => (string) ($order->customer?->name ?? $order->customer_name ?? ''),
            'customer_phone' => $order->customer?->phone,
            'customer_address' => $order->customer?->address,
            'subtotal' => $this->decimal($order->subtotal ?? 0),
            'discount' => $this->decimal($order->discount ?? 0),
            'shipping_fee' => $this->decimal($order->shipping_fee ?? 0),
            'total_amount' => $this->decimal($order->total_amount ?? 0),
            'paid_amount' => $this->decimal($order->paid_amount ?? 0),
            'due_amount' => $this->decimal($order->due_amount ?? 0),
            'courier' => $booking ? [
                'provider' => $booking->provider?->name,
                'tracking_code' => $booking->tracking_code,
                'status' => (string) $booking->status,
            ] : null,
            'can_update' => $canUpdate,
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

    /** @param  callable(Company, User): JsonResponse  $read */
    protected function inCompany(Request $request, int $companyId, string $permission, callable $read): JsonResponse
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

        return $this->context->within($company, fn (): JsonResponse => $read($company, $user));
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
