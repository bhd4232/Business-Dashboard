<?php

namespace App\Services;

use App\Models\CourierBooking;
use App\Models\Order;
use App\Models\OrderCost;
use App\Models\OrderPayment;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Orders that do not go by courier (owner request 2026-11-06): an instant rider (Pathao Parcel, Lalamove, Uber
 * Parcel...) or a pickup from the office. The delivery state is only "waiting" and "handed over" (stored as the
 * courier states Not Booked and Delivered, so the storefront tracking, the website webhook and the filters keep
 * working); the order becomes Completed when it is handed over AND paid in full, whichever happens last.
 */
class OrderDeliveryService
{
    /** Stages an order must be in to be handed over or completed by this service. */
    private const OPEN_STATUSES = [Order::STATUS_CONFIRMED, Order::STATUS_PROCESSING];

    /**
     * The parcel left with the rider, or the customer collected it. The order is Completed at once when nothing is due.
     */
    public function markHandedOver(Order $order, ?string $reference = null, ?CarbonInterface $at = null): Order
    {
        $this->assertInHouse($order);

        if (! in_array($order->status, self::OPEN_STATUSES, true)) {
            throw ValidationException::withMessages([
                'order' => __('Confirm the order first. A :status order cannot be handed over.', [
                    'status' => mb_strtolower(__(Order::STATUSES[$order->status] ?? $order->status)),
                ]),
            ]);
        }

        if ($order->delivery_status === CourierBooking::STATUS_DELIVERED) {
            throw ValidationException::withMessages(['order' => __('This order is already handed over.')]);
        }

        $order->forceFill([
            'delivery_status' => CourierBooking::STATUS_DELIVERED,
            'handed_over_at' => $at ?? now(),
            'delivery_reference' => filled($reference) ? trim($reference) : $order->delivery_reference,
        ]);
        $order->statusTransitionSource = 'delivery';
        $order->save();
        $order->clearStatusTransitionContext();

        return $this->completeWhenSettled($order->refresh());
    }

    /**
     * Money received for an instant or pickup order. The full due amount settles it ("Payment complete"); a smaller
     * amount is recorded as a part payment and the order keeps showing what is still due.
     */
    public function recordPayment(Order $order, float $amount, ?int $accountId = null, ?string $note = null, ?string $paidAt = null): OrderPayment
    {
        $this->assertInHouse($order);

        $due = round(max((float) $order->total_amount - (float) $order->paid_amount, 0), 2);
        $amount = round($amount, 2);

        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => __('Enter the amount that was received.')]);
        }

        if ($amount > $due) {
            throw ValidationException::withMessages([
                'amount' => __('Only :due is still due on this order.', ['due' => number_format($due, 2)]),
            ]);
        }

        return DB::transaction(function () use ($order, $amount, $accountId, $note, $paidAt, $due): OrderPayment {
            // Saving the payment recalculates the order and completes it when it is handed over and nothing is due.
            return $order->payments()->create(array_filter([
                'company_id' => $order->company_id,
                'type' => $amount >= $due ? OrderPayment::TYPE_FINAL : OrderPayment::TYPE_PARTIAL,
                'account_id' => $accountId,
                'amount' => $amount,
                'note' => filled($note) ? $note : null,
                'paid_at' => $paidAt,
            ], fn ($value): bool => $value !== null));
        });
    }

    /** The rider fee the shop paid for an instant delivery: an order cost, so the order value is adjusted by it. */
    public function recordShopPaidFee(Order $order, float $amount, ?string $note = null): OrderCost
    {
        if (! $order->isInstantDelivery()) {
            throw ValidationException::withMessages(['order' => __('Only an instant delivery has a rider fee.')]);
        }

        if (round($amount, 2) <= 0) {
            throw ValidationException::withMessages(['amount' => __('Enter the fee that was paid.')]);
        }

        return $order->costs()->create([
            'company_id' => $order->company_id,
            'cost_head' => OrderCost::HEAD_INSTANT_DELIVERY,
            'amount' => round($amount, 2),
            'note' => filled($note) ? $note : null,
        ]);
    }

    /**
     * Completed = handed over + paid in full. Called after a hand-over and after every payment change; does nothing
     * for a courier order, a draft, or an order that is not handed over or still has a due amount.
     */
    public function completeWhenSettled(Order $order): Order
    {
        if ($order->usesCourier()
            || ! in_array($order->status, self::OPEN_STATUSES, true)
            || $order->delivery_status !== CourierBooking::STATUS_DELIVERED
            || (float) $order->due_amount > 0) {
            return $order;
        }

        return app(OrderStatusWorkflowService::class)->transition(
            $order,
            Order::STAGE_COMPLETED,
            null,
            'delivery',
        );
    }

    private function assertInHouse(Order $order): void
    {
        if ($order->usesCourier()) {
            throw ValidationException::withMessages([
                'order' => __('This order goes by courier. Use the courier booking instead.'),
            ]);
        }
    }
}
