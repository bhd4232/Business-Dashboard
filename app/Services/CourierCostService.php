<?php

namespace App\Services;

use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\Order;
use App\Models\OrderCost;
use Illuminate\Support\Facades\DB;

/**
 * Keeps what a courier charges for a parcel as costs on its order (owner report 2026-12-17): the courier's delivery
 * charge and its COD charge (a percent of the cash it collects). They are taken out of the money the courier pays
 * back, so without them the order's profit and the sales / profit reports showed more than was really earned.
 *
 * The amounts, in order of trust:
 * - Delivery charge: what the courier itself reported for this parcel (`courier_bookings.courier_charge`), else the
 *   rate typed on the courier provider for the order's zone (`settings.delivery_costs`). A returned parcel uses the
 *   provider's return cost when one is set. A booking cancelled or failed before the parcel was picked up costs nothing.
 * - COD charge: `settings.cod_charge_percent` of the amount the courier collects. While the parcel is on its way it is
 *   the expected charge; a returned, cancelled or failed parcel collects nothing, so it has none.
 *
 * The rows are linked to the booking (`order_costs.courier_booking_id`) and rewritten on every change, never added
 * twice. When staff typed a cost of the same kind on the order by hand, that one counts and no automatic row is kept.
 * Nothing is made up: a provider without rates and a courier that reported nothing leave the order without that cost.
 */
class CourierCostService
{
    /** Courier statuses after which the parcel was with the courier (so a later cancel still costs the delivery). */
    protected const LEFT_THE_SHOP = [
        CourierBooking::STATUS_PICKED_UP,
        CourierBooking::STATUS_IN_TRANSIT,
        CourierBooking::STATUS_DELIVERED,
        CourierBooking::STATUS_PARTIAL_DELIVERED,
        CourierBooking::STATUS_RETURNED,
    ];

    public function sync(CourierBooking $booking): void
    {
        $plan = $this->plan($booking);

        if ($plan === null) {
            return;
        }

        DB::transaction(function () use ($booking, $plan): void {
            foreach ($plan['rows'] as $head => [$amount, $note]) {
                $this->put($plan['order'], $booking, $head, $amount, $note);
            }
        });
    }

    /** Removes the costs kept from a booking (the booking is gone). */
    public function forget(CourierBooking $booking): void
    {
        OrderCost::withoutGlobalScopes()->where('courier_booking_id', $booking->getKey())->delete();
    }

    /**
     * What the booking's costs should be, without writing anything.
     *
     * @return array{order: Order, rows: array<string, array{0: float, 1: string}>}|null
     */
    public function plan(CourierBooking $booking): ?array
    {
        $order = Order::withoutGlobalScopes()->find($booking->order_id);

        if ($order === null) {
            return null;
        }

        $provider = CourierProvider::withoutGlobalScopes()->find($booking->courier_provider_id);
        $name = $provider?->name ?: 'Courier';

        return [
            'order' => $order,
            'rows' => [
                OrderCost::HEAD_COURIER_DELIVERY => $this->deliveryCharge($booking, $order, $provider, $name),
                OrderCost::HEAD_COD => $this->codCharge($booking, $provider, $name),
            ],
        ];
    }

    /** @return array{0: float, 1: string} */
    protected function deliveryCharge(CourierBooking $booking, Order $order, ?CourierProvider $provider, string $name): array
    {
        $status = (string) $booking->status;

        if ($booking->courier_charge !== null) {
            return [round((float) $booking->courier_charge, 2), "{$name} delivery charge, as the courier reported it."];
        }

        if (in_array($status, [CourierBooking::STATUS_CANCELLED, CourierBooking::STATUS_FAILED], true) && ! $this->leftTheShop($booking)) {
            return [0.0, ''];
        }

        $zone = in_array($order->shipping_zone, ShippingFeeService::ZONES, true) ? $order->shipping_zone : 'outside';
        $settings = $provider?->settings ?? [];

        if (in_array($status, [CourierBooking::STATUS_RETURNED, CourierBooking::STATUS_CANCELLED], true)) {
            $return = (float) data_get($settings, "return_costs.{$zone}", 0);

            if ($return > 0) {
                return [round($return, 2), "{$name} return charge ({$zone}), from the courier settings."];
            }
        }

        $rate = data_get($settings, "delivery_costs.{$zone}");

        if (! is_numeric($rate) || (float) $rate <= 0) {
            return [0.0, ''];
        }

        return [round((float) $rate, 2), "{$name} delivery charge ({$zone}), from the courier settings."];
    }

    /** @return array{0: float, 1: string} */
    protected function codCharge(CourierBooking $booking, ?CourierProvider $provider, string $name): array
    {
        $percent = data_get($provider?->settings ?? [], 'cod_charge_percent');

        if (! is_numeric($percent) || (float) $percent <= 0) {
            return [0.0, ''];
        }

        // Nothing is collected on a parcel that came back or never went.
        if (in_array((string) $booking->status, [CourierBooking::STATUS_RETURNED, CourierBooking::STATUS_CANCELLED, CourierBooking::STATUS_FAILED], true)) {
            return [0.0, ''];
        }

        $collect = round((float) $booking->cod_amount, 2);

        if ($collect <= 0) {
            return [0.0, ''];
        }

        $percent = (float) $percent;
        $label = rtrim(rtrim(number_format($percent, 2, '.', ''), '0'), '.');
        $amount = round($collect * $percent / 100, 2);

        return [$amount, "{$name} COD charge {$label}% of Tk ".rtrim(rtrim(number_format($collect, 2, '.', ''), '0'), '.').'.'];
    }

    protected function leftTheShop(CourierBooking $booking): bool
    {
        return $booking->statusLogs()->whereIn('to_status', self::LEFT_THE_SHOP)->exists();
    }

    protected function put(Order $order, CourierBooking $booking, string $head, float $amount, string $note): void
    {
        $existing = OrderCost::withoutGlobalScopes()
            ->where('courier_booking_id', $booking->getKey())
            ->where('cost_head', $head)
            ->get();

        // A cost of this kind typed by staff on the order counts instead (never both).
        $typedByStaff = OrderCost::withoutGlobalScopes()
            ->where('order_id', $order->getKey())
            ->whereNull('courier_booking_id')
            ->where('cost_head', $head)
            ->exists();

        if ($amount <= 0 || $typedByStaff) {
            $existing->each->delete();

            return;
        }

        $row = $existing->shift();
        $existing->each->delete();

        if ($row === null) {
            OrderCost::query()->withoutGlobalScopes()->create([
                'company_id' => $order->company_id,
                'order_id' => $order->getKey(),
                'courier_booking_id' => $booking->getKey(),
                'cost_head' => $head,
                'amount' => $amount,
                'note' => $note,
            ]);

            return;
        }

        if (round((float) $row->amount, 2) !== $amount || $row->note !== $note) {
            $row->forceFill(['amount' => $amount, 'note' => $note])->save();
        }
    }
}
