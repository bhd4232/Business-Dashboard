<?php

namespace App\Support;

use App\Models\CourierBooking;
use App\Models\Order;

/**
 * The order behind a scanned or typed code, for the warehouse scan stations. A parcel's slip and lot stickers carry
 * the courier's parcel (consignment) ID in the barcode so the courier can scan them (owner request 2026-12-25); the
 * invoice itself keeps the invoice number, and a parcel may also show the courier's tracking code.
 */
class ScannedOrder
{
    public static function find(string $code): ?Order
    {
        $code = trim($code);

        if ($code === '') {
            return null;
        }

        $order = Order::query()->whereRaw('LOWER(order_number) = ?', [mb_strtolower($code)])->first();

        if ($order) {
            return $order;
        }

        $booking = CourierBooking::query()
            ->where(fn ($query) => $query->where('tracking_id', $code)->orWhere('provider_reference', $code))
            ->latest('id')
            ->first();

        return $booking ? Order::query()->find($booking->order_id) : null;
    }
}
