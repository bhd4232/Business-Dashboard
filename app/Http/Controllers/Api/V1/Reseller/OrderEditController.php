<?php

namespace App\Http\Controllers\Api\V1\Reseller;

use App\Models\Order;
use App\Models\OrderItem;
use App\Services\CompanySettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Changing and printing a placed order, as on the reseller portal (EditOrder, ResellerOrderPrintController).
 * What may change, and until when, is decided by ResellerOwnCourierService::canEdit() and
 * ResellerOrderPlacementService::updateOrder(). The owner and their staff may both use it.
 */
class OrderEditController extends OrderController
{
    /** The order as the edit form shows it. */
    public function edit(Request $request, string $number): JsonResponse
    {
        $reseller = $this->reseller($request);
        $order = $this->order($request, $number)->load(['customer', 'items.product', 'items.productVariant']);

        if (! $this->courier->canEdit($order)) {
            return $this->fail('order_locked', 409);
        }

        $prepaid = $order->isResellerPrepaid();

        return response()->json(['data' => [
            'number' => $order->order_number,
            'method' => $this->placement->currentMethod($order),
            'name' => $order->deliveryName(),
            'phone' => $order->customer?->phone,
            'address' => $this->deliveryAddress($order),
            'courier_name' => $order->reseller_courier_name,
            'parcel_id' => $order->reseller_parcel_id,
            'items' => $order->items->map(function (OrderItem $item) use ($reseller, $prepaid): array {
                $storeLeast = match (true) {
                    ! $prepaid => $item->reseller_base_price,
                    $item->product !== null => $this->placement->basePrice($reseller, $item->product, $item->productVariant),
                    default => null,
                };

                return [
                    'item_id' => (int) $item->getKey(),
                    'name' => $item->product?->name,
                    'option' => $item->variant_label,
                    'image' => $this->photo($item->product, $item->productVariant?->images),
                    'quantity' => (int) $item->quantity,
                    'price' => $item->buyerUnitPrice(),
                    // The lowest price by who delivers. Null: sold without a base price, so its price stays as it is.
                    'least_store' => $storeLeast === null ? null : round((float) $storeLeast, 2),
                    'least_advance' => round((float) ($item->reseller_base_price ?? $item->unit_price), 2),
                ];
            })->values()->all(),
        ]]);
    }

    /** Totals after the change. Nothing is saved. */
    public function quoteEdit(Request $request, string $number): JsonResponse
    {
        $data = $request->validate($this->lineRules() + ['address' => ['nullable', 'string', 'max:1000']]);
        $order = $this->order($request, $number);

        if (! $this->courier->canEdit($order)) {
            return $this->fail('order_locked', 409);
        }

        $method = $data['method'];
        $quote = $this->apiErrors(fn (): array => $this->placement->quoteEdit(
            $this->reseller($request), $order, $this->lines($data), filled($data['address'] ?? null) ? $this->oneLine($data['address']) : null, $method,
        ));

        return response()->json(['data' => [
            'subtotal' => $quote['subtotal'],
            'discount' => (float) $order->discount,
            'delivery' => $quote['shipping_fee'],
            'packaging' => $quote['packaging_fee'],
            'vat' => $quote['vat'],
            'total' => $quote['total'],
            // Sent before (verified, or waiting to be checked), as far as it goes towards the new total.
            'sent' => $method === 'store' ? 0.0 : round($quote['total'] - $quote['extra'], 2),
            'deposit' => $quote['deposit_used'],
            'to_send' => $quote['to_send'],
            'credit' => $quote['credit_now'],
            // The part of it that goes back to the earnings it was paid from; the rest goes to the deposit.
            'credit_earnings' => $quote['credit_earnings'],
            'collect' => match ($method) {
                'zero' => 0.0,
                'own' => $quote['customer_total'],
                default => $quote['total'],
            },
            'profit' => $method === 'store' && ! $this->isStaff($request) ? $quote['commission'] : null,
        ]]);
    }

    public function update(Request $request, string $number): JsonResponse
    {
        $data = $request->validate($this->lineRules() + $this->buyerRules() + $this->advanceRules());
        $reseller = $this->reseller($request);
        $order = $this->order($request, $number);

        return $this->once($request, 'order-edit-'.$order->getKey(), fn (): array => $this->apiErrors(fn (): array => $this->returningToPanel($data, fn (): array => [
            'number' => $this->placement->updateOrder(
                $reseller,
                $order,
                ['name' => trim($data['name']), 'phone' => $data['phone'], 'address' => $this->oneLine($data['address'])],
                $this->lines($data),
                ['courier_name' => $data['courier_name'] ?? null, 'parcel_id' => (string) ($data['parcel_id'] ?? '')],
                $this->payment($data),
                $data['method'],
            )->order_number,
        ] + $this->onlinePage($order->fresh()))));
    }

    /** The invoice as a whole page: the same one the portal prints, in the reseller's name and with their customer's prices. */
    public function invoice(Request $request, string $number): JsonResponse
    {
        $order = $this->order($request, $number)->load(['company', 'customer', 'items.product', 'latestCourierBooking.provider']);
        $settings = app(CompanySettingsService::class);

        $html = view('orders.print', [
            'order' => $order,
            'company' => $settings->profile($order->company),
            'invoice' => $settings->invoice($order->company),
        ])->render();

        // The page is shown on the panel's own address, so pictures kept on this server need the full link.
        return response()->json(['data' => ['html' => preg_replace('#(<img src=")/(?!/)#', '$1'.url('/').'/', $html)]]);
    }

    protected function order(Request $request, string $number): Order
    {
        return $this->reseller($request)->resellerOrders()->where('order_number', $number)->firstOrFail();
    }
}
