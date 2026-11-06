<?php

namespace App\Filament\Resources\Orders\Support;

use App\Models\CourierBooking;
use App\Models\Order;
use App\Models\OrderItem;
use App\Support\MoneyFormatter;
use Illuminate\Support\Carbon;

/**
 * Numbers and short texts for the redesigned Orders list (owner request 2026-11-06, design approved): the four cards
 * above the table, and the "what is in it / what is owed / what can I do next" texts on each row. Kept apart from
 * OrdersTable so the same texts feed the computer table and the phone cards, and so they can be tested on their own.
 * Every query runs through the Order model, so it already follows the company in use (CompanyScope).
 */
class OrderListData
{
    /** How many items a row names before it says "+N more". */
    private const ITEMS_SHOWN = 2;

    /**
     * The four cards: what needs a courier, what is on the road, what is still to collect, and what came back.
     *
     * @return array<int, array{key: string, label: string, value: string, note: string, tone: string}>
     */
    public static function cards(): array
    {
        $money = fn ($amount): string => MoneyFormatter::currency($amount, 'BDT');
        $notBooked = self::notBookedCount();

        $inTransit = Order::query()
            ->whereNotIn('status', [Order::STATUS_CANCELLED, Order::STATUS_RETURNED, Order::STATUS_REFUNDED])
            ->whereIn('delivery_status', [CourierBooking::STATUS_BOOKED, ...Order::SHIPPING_DELIVERY_STATUSES])
            ->count();

        $open = Order::query()->whereIn('status', [Order::STATUS_CONFIRMED, Order::STATUS_PROCESSING]);
        $dueOrders = (clone $open)->where('due_amount', '>', 0);

        $returned = Order::query()
            ->where('status', Order::STATUS_RETURNED)
            ->whereBetween('order_date', [Carbon::now()->startOfMonth()->toDateString(), Carbon::now()->endOfMonth()->toDateString()]);

        return [
            [
                'key' => 'not_booked',
                'label' => __('Not booked yet'),
                'value' => (string) $notBooked,
                'note' => __('Orders ready for a courier'),
                'tone' => $notBooked > 0 ? 'warn' : 'ok',
            ],
            [
                'key' => 'in_transit',
                'label' => __('In transit'),
                'value' => (string) $inTransit,
                'note' => __('Parcels with a courier now'),
                'tone' => 'info',
            ],
            [
                'key' => 'due',
                'label' => __('Due to collect'),
                'value' => $money((clone $dueOrders)->sum('due_amount')),
                'note' => __('Across :count open orders', ['count' => (clone $dueOrders)->count()]),
                'tone' => 'bad',
            ],
            [
                'key' => 'returned',
                'label' => __('Returned this month'),
                'value' => (string) (clone $returned)->count(),
                'note' => __(':amount in goods', ['amount' => $money((clone $returned)->sum('total_amount'))]),
                'tone' => 'plain',
            ],
        ];
    }

    /** Open orders with no courier yet: confirmed or processing, not booked, and not shipped by the reseller. */
    public static function notBookedCount(): int
    {
        return Order::query()
            ->whereIn('status', [Order::STATUS_CONFIRMED, Order::STATUS_PROCESSING])
            ->where('delivery_status', CourierBooking::STATUS_NOT_BOOKED)
            // Only courier orders wait for a booking; an instant rider or a pickup never does.
            ->where('delivery_method', Order::DELIVERY_COURIER)
            ->where(fn ($query) => $query->whereNull('reseller_own_courier')->orWhere('reseller_own_courier', false))
            ->count();
    }

    /** "Wireless Earbuds Pro × 2, Phone Stand × 1, +2 more": the first items, then how many are left. */
    public static function itemsText(Order $order): string
    {
        $items = $order->items;

        if ($items->isEmpty()) {
            return '';
        }

        $line = fn (OrderItem $item): string => trim(($item->product?->name ?? __('Deleted product')).($item->variant_label ? ' ('.$item->variant_label.')' : '')).' × '.$item->quantity;
        $text = $items->take(self::ITEMS_SHOWN)->map($line)->implode(', ');

        return $items->count() > self::ITEMS_SHOWN
            ? $text.', '.__('+:count more', ['count' => $items->count() - self::ITEMS_SHOWN])
            : $text;
    }

    /** Every item, one per line, for the tooltip on the Items column. */
    public static function itemsTooltip(Order $order): ?string
    {
        if ($order->items->count() <= self::ITEMS_SHOWN) {
            return null;
        }

        return $order->items->map(fn (OrderItem $item): string => ($item->product?->name ?? __('Deleted product')).' × '.$item->quantity)->implode("\n");
    }

    /**
     * The money line under the total: what is still owed, or that nothing is. Cancelled, returned and refunded
     * orders owe nothing the shop will collect, so they show no line.
     *
     * @return array{text: string, tone: string}|null
     */
    public static function dueLine(Order $order): ?array
    {
        if (in_array($order->status, [Order::STATUS_CANCELLED, Order::STATUS_RETURNED, Order::STATUS_REFUNDED], true)) {
            return null;
        }

        if ((float) $order->due_amount > 0) {
            return ['text' => __('Due :amount', ['amount' => MoneyFormatter::currency($order->due_amount, 'BDT')]), 'tone' => 'bad'];
        }

        return ['text' => __('Paid in full'), 'tone' => 'ok'];
    }

    /** "Pathao · PT-40917" under the delivery chip, or null when there is no booking. */
    public static function trackingText(Order $order): ?string
    {
        $booking = $order->latestCourierBooking;

        if (! $booking) {
            return null;
        }

        $parts = array_filter([$booking->provider?->name, $booking->tracking_id]);

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /** The one thing to do next on this order: book a courier, follow the parcel, or just open it. */
    public static function primaryAction(Order $order, bool $canBook): string
    {
        if ($canBook) {
            return 'book';
        }

        $booking = $order->latestCourierBooking;

        return $booking && ! in_array($booking->status, [CourierBooking::STATUS_CANCELLED, CourierBooking::STATUS_FAILED], true)
            && ! in_array($order->delivery_status, [CourierBooking::STATUS_DELIVERED, CourierBooking::STATUS_RETURNED], true)
            ? 'track'
            : 'open';
    }
}
