<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\Customer;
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
 *   rate typed on the courier provider for the parcel's zone (`settings.delivery_costs`). The first rate used is kept
 *   on the booking (`courier_bookings.delivery_cost`), so changing a rate later never rewrites what past parcels
 *   cost. A returned parcel uses the provider's return cost when one is set. A booking cancelled or failed before the
 *   parcel was picked up costs nothing.
 *   The same holds for the COD percent and the return charge: what a parcel was first given stays with it.
 * - Zone: the order's delivery zone; when the order has none, the one found in the delivery address (the company's
 *   Shipping Zones keywords); only when neither says, "outside".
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

    /** $currentRates: forget the rate kept on the booking and take the provider's rate of today (a corrected rate). */
    public function sync(CourierBooking $booking, bool $currentRates = false): void
    {
        $plan = $this->plan($booking, $currentRates);

        if ($plan === null) {
            return;
        }

        DB::transaction(function () use ($booking, $plan): void {
            // The rate used now stays with the parcel.
            if ($plan['rate'] !== null && round((float) $booking->delivery_cost, 2) !== $plan['rate']) {
                $booking->forceFill(['delivery_cost' => $plan['rate']])->saveQuietly();
            }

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
     * What the booking's automatic costs should be, without writing anything. A kind of cost staff typed on the order
     * by hand counts instead, so it is planned as nothing here.
     *
     * - `rate`: the courier-settings rate to keep on the booking, or null when the charge did not come from a rate.
     * - `rateMissing`: the parcel should cost something but neither the courier nor the settings say what.
     * - `zoneGuessed`: a rate was used and nothing said the zone, so "outside" was taken.
     *
     * @return array{order: Order, rows: array<string, array{0: float, 1: string}>, rate: ?float, rateMissing: bool, zoneGuessed: bool}|null
     */
    public function plan(CourierBooking $booking, bool $currentRates = false): ?array
    {
        $order = Order::withoutGlobalScopes()->find($booking->order_id);

        if ($order === null) {
            return null;
        }

        $provider = CourierProvider::withoutGlobalScopes()->find($booking->courier_provider_id);
        $name = $provider?->name ?: 'Courier';
        $delivery = $this->deliveryCharge($booking, $order, $provider, $name, $currentRates);
        $rows = [
            OrderCost::HEAD_COURIER_DELIVERY => [$delivery['amount'], $delivery['note']],
            OrderCost::HEAD_COD => $this->codCharge($booking, $provider, $name, $currentRates),
        ];
        $typed = OrderCost::withoutGlobalScopes()
            ->where('order_id', $order->getKey())
            ->whereNull('courier_booking_id')
            ->whereIn('cost_head', array_keys($rows))
            ->pluck('cost_head')
            ->all();

        foreach ($typed as $head) {
            $rows[$head] = [0.0, ''];
        }

        $deliveryTyped = in_array(OrderCost::HEAD_COURIER_DELIVERY, $typed, true);

        return [
            'order' => $order,
            'rows' => $rows,
            'rate' => $delivery['rate'],
            'rateMissing' => $delivery['missing'] && ! $deliveryTyped,
            'zoneGuessed' => $delivery['zoneGuessed'] && ! $deliveryTyped,
        ];
    }

    /**
     * The delivery zone of a parcel: the order's own, else the one found in the delivery address by the company's
     * Shipping Zones keywords, else "outside". The second value says whether something actually named the zone.
     *
     * @return array{0: string, 1: bool}
     */
    public function zoneFor(CourierBooking $booking, Order $order): array
    {
        if (in_array($order->shipping_zone, ShippingFeeService::ZONES, true)) {
            return [$order->shipping_zone, true];
        }

        $company = Company::withoutGlobalScopes()->find($order->company_id);
        // The address the courier was given; the customer's own only when the booking holds none.
        $address = filled($booking->recipient_address)
            ? $booking->recipient_address
            : (filled($order->delivery_address) ? $order->delivery_address : Customer::withoutGlobalScopes()->find($order->customer_id)?->address);
        $zone = $company ? app(ShippingFeeService::class)->determineZone($address, $company) : null;

        return $zone !== null ? [$zone, true] : ['outside', false];
    }

    /** @return array{amount: float, note: string, rate: ?float, missing: bool, zoneGuessed: bool} */
    protected function deliveryCharge(CourierBooking $booking, Order $order, ?CourierProvider $provider, string $name, bool $currentRates): array
    {
        $status = (string) $booking->status;
        $result = fn (float $amount, string $note = '', ?float $rate = null, bool $missing = false, bool $zoneGuessed = false): array => compact('amount', 'note', 'rate', 'missing', 'zoneGuessed');

        if ($booking->courier_charge !== null) {
            return $result(round((float) $booking->courier_charge, 2), "{$name} delivery charge, as the courier reported it.");
        }

        if (in_array($status, [CourierBooking::STATUS_CANCELLED, CourierBooking::STATUS_FAILED], true) && ! $this->leftTheShop($booking)) {
            return $result(0.0);
        }

        [$zone, $known] = $this->zoneFor($booking, $order);
        $settings = $provider?->settings ?? [];
        $label = $known ? $zone : "{$zone}, the area is not known";

        if (in_array($status, [CourierBooking::STATUS_RETURNED, CourierBooking::STATUS_CANCELLED], true)) {
            $onOrder = $this->autoCost($booking, OrderCost::HEAD_COURIER_DELIVERY);

            // A return charge already on the order stays as it is.
            if (! $currentRates && $onOrder && str_contains((string) $onOrder->note, ' return charge ')) {
                return $result(round((float) $onOrder->amount, 2), (string) $onOrder->note);
            }

            $return = (float) data_get($settings, "return_costs.{$zone}", 0);

            if ($return > 0) {
                return $result(round($return, 2), "{$name} return charge ({$label}), from the courier settings.", zoneGuessed: ! $known);
            }
        }

        $rate = data_get($settings, "delivery_costs.{$zone}");
        $today = is_numeric($rate) && (float) $rate > 0 ? round((float) $rate, 2) : null;
        $fromSettings = "{$name} delivery charge ({$label}), from the courier settings.";
        // The rate kept for this parcel wins over today's rate; it is also what stays when today has none.
        $kept = round((float) $booking->delivery_cost, 2);

        if ($kept > 0 && (! $currentRates || $today === null)) {
            return $result($kept, $kept === $today ? $fromSettings : "{$name} delivery charge, the rate kept for this parcel.", $kept, zoneGuessed: ! $known);
        }

        if ($today === null) {
            return $result(0.0, missing: true);
        }

        return $result($today, $fromSettings, $today, zoneGuessed: ! $known);
    }

    /** The automatic cost of this kind the booking has on its order now. */
    protected function autoCost(CourierBooking $booking, string $head): ?OrderCost
    {
        return OrderCost::withoutGlobalScopes()->where('courier_booking_id', $booking->getKey())->where('cost_head', $head)->first();
    }

    /** @return array{0: float, 1: string} */
    protected function codCharge(CourierBooking $booking, ?CourierProvider $provider, string $name, bool $currentRates): array
    {
        $percent = data_get($provider?->settings ?? [], 'cod_charge_percent');
        // The percent this parcel was first given stays, also when the amount to collect changes.
        $onOrder = $currentRates ? null : $this->autoCost($booking, OrderCost::HEAD_COD);

        if ($onOrder && preg_match('/COD charge ([0-9.]+)% of Tk/', (string) $onOrder->note, $match)) {
            $percent = $match[1];
        }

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

        // Nothing to keep here: no charge, or staff typed this kind of cost by hand (plan()).
        if ($amount <= 0) {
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
