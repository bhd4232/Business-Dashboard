<?php

namespace App\Http\Controllers\Api\V1\Reseller;

use App\Filament\Reseller\Pages\Dashboard;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ProductReview;
use App\Models\StorefrontCartRecord;
use App\Services\CompanyContext;
use App\Services\ResellerIncompleteOrderService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The reseller's customers, unfinished orders from their store, reviews of their orders and the store's training
 * links, as the portal's My customers, Incomplete orders, Reviews and dashboard show them. Every query is filtered
 * by this reseller's id: one phone number is one shared customer row across resellers, so only counts of this
 * reseller's own orders are given, and never the shared row's address or balances.
 */
class CustomerController extends ResellerApiController
{
    private const PER_PAGE = 20;

    /** The portal's open statuses: still a customer to call. */
    private const OPEN = [StorefrontCartRecord::STATUS_ACTIVE, StorefrontCartRecord::STATUS_CHECKOUT_STARTED, StorefrontCartRecord::STATUS_REMINDED];

    public function customers(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $id = (int) $this->reseller($request)->getKey();
        $own = fn (Builder $query): Builder => $query->where('reseller_customer_id', $id);
        $q = trim((string) ($data['q'] ?? ''));

        $page = Customer::query()
            ->whereHas('orders', $own)
            // The name is searched on this reseller's own orders: the shared record may carry a name typed elsewhere.
            ->when($q !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner->where('phone', 'like', '%'.$q.'%')
                ->orWhereHas('orders', fn (Builder $orders): Builder => $own($orders)->where('customer_name', 'like', '%'.$q.'%'))))
            ->with(['orders' => fn ($query) => $query->where('reseller_customer_id', $id)->whereIn('status', Order::ACCOUNTED_STATUSES)->with('items')])
            ->withCount([
                'orders as own_orders_count' => $own,
                'orders as own_completed_count' => fn (Builder $query): Builder => $own($query)->delivered(),
                'orders as own_returned_count' => fn (Builder $query): Builder => $own($query)->where('status', Order::STATUS_RETURNED),
                'orders as own_cancelled_count' => fn (Builder $query): Builder => $own($query)->where('status', Order::STATUS_CANCELLED),
            ])
            ->withMax(['orders as own_last_order_date' => $own], 'order_date')
            ->orderByDesc('own_last_order_date')->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        // The name as typed on this reseller's latest order, never the shared record's.
        $names = Order::query()->where('reseller_customer_id', $id)
            ->whereIn('customer_id', collect($page->items())->map->getKey())
            ->orderBy('id')->pluck('customer_name', 'customer_id');

        return response()->json([
            'data' => collect($page->items())->map(fn (Customer $customer): array => [
                'id' => (int) $customer->getKey(),
                'name' => $names->get($customer->getKey()),
                'phone' => $customer->phone,
                'orders' => (int) $customer->own_orders_count,
                'delivered' => (int) $customer->own_completed_count,
                'returned' => (int) $customer->own_returned_count,
                'cancelled' => (int) $customer->own_cancelled_count,
                'spent' => round($customer->orders->sum(fn (Order $order): float => $order->buyerTotal()), 2),
                'last_order' => $customer->own_last_order_date ? (string) $customer->own_last_order_date : null,
            ])->all(),
            'page' => $page->currentPage(),
            'pages' => $page->lastPage(),
        ]);
    }

    public function incomplete(Request $request): JsonResponse
    {
        $page = $this->carts($request)->whereIn('status', self::OPEN)
            // Ones with a phone number first: those can be called.
            ->orderByRaw('phone IS NULL')->orderByDesc('last_activity_at')->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        return response()->json([
            'data' => collect($page->items())->map(fn (StorefrontCartRecord $record): array => [
                'id' => (int) $record->getKey(),
                'name' => $record->customer_name,
                'phone' => $record->phone,
                'address' => $record->address,
                'pieces' => $record->itemCount(),
                'amount' => round((float) $record->subtotal, 2),
                'items' => collect($record->items ?? [])->filter(fn ($item): bool => is_array($item))->map(fn (array $item): array => [
                    'name' => (string) ($item['name'] ?? $item['product_name'] ?? ''),
                    'quantity' => (int) ($item['quantity'] ?? 0),
                ])->values()->all(),
                'status' => $record->status,
                'contacted_at' => $record->contacted_at?->toIso8601String(),
                'last_activity_at' => $record->last_activity_at?->toIso8601String(),
            ])->all(),
            'page' => $page->currentPage(),
            'pages' => $page->lastPage(),
        ]);
    }

    public function contacted(Request $request, int $record): JsonResponse
    {
        $data = $request->validate(['contacted' => ['required', 'boolean']]);
        $cart = $this->carts($request)->findOrFail($record);
        $cart->forceFill(['contacted_at' => $data['contacted'] ? ($cart->contacted_at ?? now()) : null])->save();

        return response()->json(['data' => ['contacted_at' => $cart->contacted_at?->toIso8601String()]]);
    }

    /** One order from it, once: the Idempotency-Key and the service's own lock both guard a second tap. */
    public function order(Request $request, int $record, ResellerIncompleteOrderService $incomplete): JsonResponse
    {
        $reseller = $this->reseller($request);
        $cart = $this->carts($request)->findOrFail($record);

        return $this->once($request, 'incomplete-order', fn (): array => ['number' => $incomplete->convert($reseller, $cart)->order_number]);
    }

    /** Pending and approved reviews of this reseller's orders (never by product, which would show other stores'). */
    public function reviews(Request $request): JsonResponse
    {
        $id = (int) $this->reseller($request)->getKey();
        $page = ProductReview::query()
            ->whereHas('order', fn (Builder $query): Builder => $query->where('reseller_customer_id', $id))
            ->whereIn('status', [ProductReview::STATUS_PENDING, ProductReview::STATUS_APPROVED])
            ->with(['product:id,name', 'order:id,order_number'])
            ->orderByDesc('id')->paginate(self::PER_PAGE);

        return response()->json([
            'data' => collect($page->items())->map(fn (ProductReview $review): array => [
                'id' => (int) $review->getKey(),
                'product' => $review->product?->name,
                'order' => $review->order?->order_number,
                'rating' => (int) $review->rating,
                'comment' => $review->comment,
                'customer' => $review->customer_name,
                'status' => $review->status,
                'date' => $review->created_at?->toIso8601String(),
            ])->all(),
            'page' => $page->currentPage(),
            'pages' => $page->lastPage(),
        ]);
    }

    /** The store's training links and its notice for resellers, from Reseller Settings. Only web addresses. */
    public function help(CompanyContext $context): JsonResponse
    {
        $setting = $context->company()?->storefrontSetting;

        return response()->json(['data' => ['training' => Dashboard::trainingLinksOf($setting), 'announcement' => Dashboard::announcementOf($setting)]]);
    }

    protected function carts(Request $request): Builder
    {
        return StorefrontCartRecord::query()->where('reseller_customer_id', $this->reseller($request)->getKey());
    }
}
