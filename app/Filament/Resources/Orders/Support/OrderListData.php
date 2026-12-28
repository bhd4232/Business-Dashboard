<?php

namespace App\Filament\Resources\Orders\Support;

use App\Models\CourierBooking;
use App\Models\Order;
use App\Models\OrderItem;
use App\Support\BanglaDigits;
use App\Support\MoneyFormatter;
use Illuminate\Support\Carbon;
use App\Support\Lang;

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

    /** How many items the phone card draws with a photo before it says "+N more". */
    private const ITEM_LINES = 3;

    /**
     * The four cards: what needs a courier, what is on the road, what is still to collect, and what came back.
     *
     * @return array<int, array{key: string, label: string, value: string, note: string, tone: string}>
     */
    public static function cards(): array
    {
        $money = fn ($amount): string => MoneyFormatter::screenCurrency($amount, 'BDT');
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
                'value' => BanglaDigits::number($notBooked),
                'note' => __('Orders ready for a courier'),
                'tone' => $notBooked > 0 ? 'warn' : 'ok',
            ],
            [
                'key' => 'in_transit',
                'label' => __('In transit'),
                'value' => BanglaDigits::number($inTransit),
                'note' => __('Parcels with a courier now'),
                'tone' => 'info',
            ],
            [
                'key' => 'due',
                'label' => __('Due to collect'),
                'value' => $money((clone $dueOrders)->sum('due_amount')),
                'note' => __('Across :count open orders', ['count' => BanglaDigits::number((clone $dueOrders)->count())]),
                'tone' => 'bad',
            ],
            [
                'key' => 'returned',
                'label' => __('Returned this month'),
                'value' => BanglaDigits::number((clone $returned)->count()),
                'note' => __(':amount in goods', ['amount' => $money((clone $returned)->sum('total_amount'))]),
                'tone' => 'plain',
            ],
        ];
    }

    /** Open orders with no courier yet: confirmed or processing, not booked, and not shipped by the reseller. */
    public static function notBookedCount(): int
    {
        return self::whereNotBooked(Order::query())->count();
    }

    /**
     * The orders notBookedCount() counts; the list's "Not booked yet" filter and the home page use the same.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Order>  $query
     * @return \Illuminate\Database\Eloquent\Builder<Order>
     */
    public static function whereNotBooked($query)
    {
        return $query
            ->whereIn('status', [Order::STATUS_CONFIRMED, Order::STATUS_PROCESSING])
            ->where('delivery_status', CourierBooking::STATUS_NOT_BOOKED)
            // Only courier orders wait for a booking; an instant rider or a pickup never does.
            ->where('delivery_method', Order::DELIVERY_COURIER)
            ->where(fn ($query) => $query->whereNull('reseller_own_courier')->orWhere('reseller_own_courier', false));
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
            return ['text' => __('Due :amount', ['amount' => MoneyFormatter::screenCurrency($order->due_amount, 'BDT')]), 'tone' => 'bad'];
        }

        return ['text' => __('Paid in full'), 'tone' => 'ok'];
    }

    /**
     * The courier's name and the parcel ID the courier gives the merchant (owner request 2026-11-07): the same
     * "Delivery Partner" and "Parcel ID" the invoice prints. For a courier booking that is the courier's own reference
     * (Steadfast's 9-digit consignment ID), falling back to the tracking ID when the courier gave none; for a
     * reseller's own courier it is what the reseller typed. Null when the order has no courier at all.
     *
     * @return array{name: ?string, parcel: ?string, logo: ?string}|null
     */
    public static function courierLine(Order $order): ?array
    {
        if ($order->reseller_own_courier && (filled($order->reseller_courier_name) || filled($order->reseller_parcel_id))) {
            return [
                'name' => filled($order->reseller_courier_name) ? (string) $order->reseller_courier_name : null,
                'parcel' => filled($order->reseller_parcel_id) ? (string) $order->reseller_parcel_id : null,
                'logo' => null,
            ];
        }

        $booking = $order->latestCourierBooking;

        if (! $booking) {
            return null;
        }

        $name = $booking->provider?->name;
        $parcel = filled($booking->provider_reference) ? (string) $booking->provider_reference : $booking->tracking_id;

        return filled($name) || filled($parcel)
            ? ['name' => filled($name) ? (string) $name : null, 'parcel' => filled($parcel) ? (string) $parcel : null, 'logo' => $booking->provider?->logoUrl()]
            : null;
    }

    /** Badge colour of the order status, shared by the computer table and the phone card. */
    public static function statusColor(?string $state): string
    {
        return match ($state) {
            Order::STATUS_CONFIRMED, Order::STATUS_COMPLETED => 'success',
            Order::STATUS_PROCESSING => 'warning',
            Order::STATUS_CANCELLED, Order::STATUS_RETURNED => 'danger',
            default => 'gray',
        };
    }

    /** Badge colour of the delivery (courier) status, shared by the computer table and the phone card. */
    public static function deliveryColor(?string $state): string
    {
        return match ($state) {
            CourierBooking::STATUS_DELIVERED => 'success',
            CourierBooking::STATUS_RETURNED, CourierBooking::STATUS_CANCELLED, CourierBooking::STATUS_FAILED => 'danger',
            CourierBooking::STATUS_BOOKED => 'info',
            CourierBooking::STATUS_PICKED_UP, CourierBooking::STATUS_IN_TRANSIT => 'warning',
            default => 'gray',
        };
    }

    /** The delivery badge's words: the courier status for a courier order, the method for a rider or a pickup. */
    public static function deliveryLabel(Order $order): string
    {
        return $order->usesCourier()
            ? (__(Lang::map(Order::DELIVERY_STATUSES)[$order->delivery_status ?? CourierBooking::STATUS_NOT_BOOKED] ?? str($order->delivery_status)->headline()->toString()))
            : $order->deliveryStatusLabel();
    }

    /** Photos and names of the items for the phone card: up to three lines, then how many are left. */
    public static function itemLines(Order $order): array
    {
        $lines = $order->items->take(self::ITEM_LINES)->map(fn (OrderItem $item): array => [
            'name' => trim(($item->product?->name ?? __('Deleted product')).($item->variant_label ? ' ('.$item->variant_label.')' : '')),
            'quantity' => (int) $item->quantity,
            'image' => $item->imageUrl(),
        ])->all();

        return ['lines' => $lines, 'more' => max($order->items->count() - self::ITEM_LINES, 0)];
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
