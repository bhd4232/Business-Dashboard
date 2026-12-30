<?php

namespace App\Support;

use App\Models\OrderExtraShipment;
use App\Services\ShippingFeeService;

/**
 * Sentences the app writes into a record by itself (a courier's history line, why an order moved, the note on a cost,
 * a payment, a deposit line or a lead) are stored in English, whoever was working at the time, and said in the
 * reader's language where they are shown. Anything a person typed, or a courier or payment service answered, stays as
 * it was written, and the stored text never changes (some of it is read back by the code, as CourierCostService does).
 *
 * A chat's hand-over reasons have their own list: ConversationModeEvent::noteForScreen().
 */
class SystemText
{
    /** Fixed sentences; each is also a key in both language files. */
    private const SENTENCES = [
        'Manual courier booking created.',
        'Parcel details recorded by hand.',
        'Parcel entered by hand at the courier and recorded on the order.',
        'Steadfast consignment created.',
        'Pathao consignment created.',
        'RedX parcel created.',
        'E-Courier order placed.',
        'Updated by verified courier webhook.',
        'Return requested: submitted to Steadfast.',
        'Marked delivered from order list.',
        'Marked returned from order list.',
        'Marked delivered from order detail.',
        'Marked returned from order detail.',
        'Return parcel received via mobile app',
        'Courier reported the order as returned.',
        'Courier reported the order as cancelled.',
        'Confirmed automatically because the courier parcel was booked.',
        'Recorded at order creation.',
        'Added from the order edit page.',
        "Paid from the customer's credit.",
        "Paid from the reseller's deposit.",
        "Paid from the reseller's earnings.",
        'Follow-up cleared',
    ];

    public static function forScreen(?string $text): ?string
    {
        $text = trim((string) $text);

        if ($text === '') {
            return null;
        }

        // The stored sentence is the English one.
        if (app()->getLocale() === 'en') {
            return $text;
        }

        if (in_array($text, self::SENTENCES, true)) {
            return __($text);
        }

        return self::courierLine($text) ?? self::costLine($text) ?? self::moneyLine($text) ?? self::leadLine($text) ?? $text;
    }

    /** A courier booking's history, a return's reason or why an order moved. */
    private static function courierLine(string $text): ?string
    {
        return match (true) {
            preg_match('/^Number of lots changed from (\d+) to (\d+)\.$/', $text, $m) === 1 => __('Number of lots changed from :from to :to.', ['from' => BanglaDigits::number($m[1]), 'to' => BanglaDigits::number($m[2])]),
            preg_match('/^Amount to collect changed from (.+) to (.+)\.$/', $text, $m) === 1 => __('Amount to collect changed from :from to :to.', ['from' => BanglaDigits::localize($m[1]), 'to' => BanglaDigits::localize($m[2])]),
            preg_match('/^COD changed with the courier: (.+)$/s', $text, $m) === 1 => __('COD changed with the courier: :note', ['note' => $m[1]]),
            preg_match('/^Synced from WooCommerce order #(\S+?)\.$/', $text, $m) === 1 => __('Synced from WooCommerce order #:number.', ['number' => $m[1]]),
            preg_match('/^Synced from ([^:]+): (.+)$/s', $text, $m) === 1 => __('Synced from :courier: :status', ['courier' => $m[1], 'status' => $m[2]]),
            preg_match('/^Courier webhook: (.+)$/s', $text, $m) === 1 => __('Courier webhook: :status', ['status' => $m[1]]),
            preg_match('/^Return requested: (.+)$/s', $text, $m) === 1 => __('Return requested: :note', ['note' => $m[1]]),
            preg_match('/^Courier reported: (.+)$/s', $text, $m) === 1 => __('Courier reported: :status', ['status' => __($m[1])]),
            default => null,
        };
    }

    /** An order cost kept from a courier booking or an extra shipment (CourierCostService, OrderExtraShipmentService). */
    private static function costLine(string $text): ?string
    {
        return match (true) {
            preg_match('/^(.+) delivery charge, as the courier reported it\.$/', $text, $m) === 1 => __(':courier delivery charge, as the courier reported it.', ['courier' => $m[1]]),
            preg_match('/^(.+) delivery charge, the rate kept for this parcel\.$/', $text, $m) === 1 => __(':courier delivery charge, the rate kept for this parcel.', ['courier' => $m[1]]),
            preg_match('/^(.+) delivery charge \((.+)\), from the courier settings\.$/', $text, $m) === 1 => __(':courier delivery charge (:area), from the courier settings.', ['courier' => $m[1], 'area' => self::area($m[2])]),
            preg_match('/^(.+) return charge \((.+)\), from the courier settings\.$/', $text, $m) === 1 => __(':courier return charge (:area), from the courier settings.', ['courier' => $m[1], 'area' => self::area($m[2])]),
            preg_match('/^(.+) COD charge ([0-9.]+)% of Tk ([0-9.]+)\.$/', $text, $m) === 1 => __(':courier COD charge :percent% of Tk :amount.', ['courier' => $m[1], 'percent' => BanglaDigits::number($m[2]), 'amount' => BanglaDigits::number($m[3])]),
            preg_match('/^('.implode('|', array_map(fn (string $reason): string => preg_quote($reason, '/'), OrderExtraShipment::REASONS)).'): (.+)$/s', $text, $m) === 1 => __($m[1]).': '.$m[2],
            default => null,
        };
    }

    /** A courier rate's zone ("inside", "outside, the area is not known"). */
    private static function area(string $zone): string
    {
        $unknown = ', the area is not known';
        $known = ! str_ends_with($zone, $unknown);
        $zone = $known ? $zone : substr($zone, 0, -strlen($unknown));
        $name = in_array($zone, ShippingFeeService::ZONES, true) ? __(ucfirst($zone)) : $zone;

        return $known ? $name : __(':zone, the area is not known', ['zone' => $name]);
    }

    /** An order payment's note, an order's note, or a line of a reseller's deposit history. */
    private static function moneyLine(string $text): ?string
    {
        return match (true) {
            preg_match('/^Created from CRM quotation (\S+)$/', $text, $m) === 1 => __('Created from CRM quotation :number', ['number' => $m[1]]),
            preg_match('/^Nuport import(?: \((.*)\))?$/s', $text, $m) === 1 => isset($m[1]) ? __('Nuport import (:label)', ['label' => $m[1]]) : __('Nuport import'),
            preg_match('/^Reseller advance paid online \((.+?)\)\. (?:(.+?), )?transaction (.+)$/s', $text, $m) === 1 => __('Reseller advance paid online (:gateway).', ['gateway' => $m[1]])
                .' '.($m[2] !== '' ? $m[2].', ' : '').__('transaction :id', ['id' => $m[3]]),
            preg_match('/^Reseller advance payment\. (?:(.+?), )?sender (.*), transaction (.*)$/s', $text, $m) === 1 => __('Reseller advance payment.')
                .' '.($m[1] !== '' ? $m[1].', ' : '').__('sender :number, transaction :id', ['number' => $m[2], 'id' => $m[3]]),
            preg_match('/^Used for order (\S+)$/', $text, $m) === 1 => __('Used for order :number', ['number' => $m[1]]),
            preg_match('/^Delivery charge of an extra shipment on invoice (\S+)$/', $text, $m) === 1 => __('Delivery charge of an extra shipment on invoice :number', ['number' => $m[1]]),
            preg_match('/^Returned: order (\S+) \(delivery charge kept\)$/', $text, $m) === 1 => __('Returned: order :number (delivery charge kept)', ['number' => $m[1]]),
            preg_match('/^Returned: order (\S+) was cancelled$/', $text, $m) === 1 => __('Returned: order :number was cancelled', ['number' => $m[1]]),
            preg_match('/^Returned: order (\S+) changed to store delivery$/', $text, $m) === 1 => __('Returned: order :number changed to store delivery', ['number' => $m[1]]),
            preg_match('/^Return charge: order (\S+) was returned$/', $text, $m) === 1 => __('Return charge: order :number was returned', ['number' => $m[1]]),
            preg_match('/^Store cost of order (\S+) \(cash on delivery\)$/', $text, $m) === 1 => __('Store cost of order :number (cash on delivery)', ['number' => $m[1]]),
            preg_match('/^Store cost of order (\S+) given back$/', $text, $m) === 1 => __('Store cost of order :number given back', ['number' => $m[1]]),
            preg_match('/^Store cost of order (\S+) changed by the reseller$/', $text, $m) === 1 => __('Store cost of order :number changed by the reseller', ['number' => $m[1]]),
            default => null,
        };
    }

    /** A lead made from a website form or a quotation. */
    private static function leadLine(string $text): ?string
    {
        return match (true) {
            preg_match('/^Created from an unfinished (.+) \(form capture\)\.$/', $text, $m) === 1 => __('Created from an unfinished :form (form capture).', ['form' => __($m[1])]),
            preg_match('/^The customer accepted quotation (\S+) from the website\.$/', $text, $m) === 1 => __('The customer accepted quotation :number from the website.', ['number' => $m[1]]),
            preg_match('/^Staff note: (.+)$/s', $text, $m) === 1 => __('Staff note: :note', ['note' => $m[1]]),
            preg_match('/^Created by staff from an unfinished (.+)\.$/', $text, $m) === 1 => __('Created by staff from an unfinished :form.', ['form' => __($m[1])]),
            default => null,
        };
    }
}
