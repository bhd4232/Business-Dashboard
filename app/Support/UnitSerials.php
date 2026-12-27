<?php

namespace App\Support;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Validation\ValidationException;

/**
 * Per-unit serial numbers (owner 2026-12-27, Quick sale & quotation on the app's Staff portal): every lithium-ion
 * battery carries its own unique QR code. When a lithium battery is put on a quotation or a sale, each unit gets a
 * scan button and the code read from the battery is kept on that line (`serial_numbers`, one per unit).
 *
 * Which products: a product whose name or category says lithium (Lithium, Li-ion, LiFePO4, LFP). Scanning is
 * offered, never forced: a quotation is often made before the battery is picked from the shelf.
 * Rules: a code is kept once per document, a line holds no more codes than its quantity, and a code that already
 * left on another sale (not cancelled / returned / refunded) cannot be sold again.
 */
class UnitSerials
{
    public const MAX_LENGTH = 120;

    private const LITHIUM = '/lithium|li[\s\-]?ion|lifepo\s*4?|\blfp\b/i';

    public static function needsScan(Product $product): bool
    {
        $text = $product->name.' '.($product->category_id ? (string) $product->category?->name : '');

        return (bool) preg_match(self::LITHIUM, $text);
    }

    /**
     * The codes of one line, cleaned: trimmed, blanks dropped, duplicates in the line refused.
     *
     * @param  array<int, mixed>|null  $raw
     * @return list<string>
     */
    public static function clean(?array $raw, int $quantity, string $field, string $productName): array
    {
        $codes = [];

        foreach ($raw ?? [] as $value) {
            $code = trim((string) $value);

            if ($code === '') {
                continue;
            }

            if (mb_strlen($code) > self::MAX_LENGTH) {
                throw ValidationException::withMessages([$field => __('A scanned code is too long (at most :max characters).', ['max' => self::MAX_LENGTH])]);
            }

            if (in_array($code, $codes, true)) {
                throw ValidationException::withMessages([$field => __('The code :code is scanned twice.', ['code' => $code])]);
            }

            $codes[] = $code;
        }

        if (count($codes) > $quantity) {
            throw ValidationException::withMessages([$field => __(':product has more scanned codes than its quantity.', ['product' => $productName])]);
        }

        return $codes;
    }

    /**
     * Refuses a code used on two lines of the same document.
     *
     * @param  list<list<string>>  $lines
     */
    public static function assertUniqueAcross(array $lines, string $field = 'items'): void
    {
        $seen = [];

        foreach ($lines as $codes) {
            foreach ($codes as $code) {
                if (isset($seen[$code])) {
                    throw ValidationException::withMessages([$field => __('The code :code is scanned twice.', ['code' => $code])]);
                }
                $seen[$code] = true;
            }
        }
    }

    /**
     * Refuses codes that already left on another sale of this company that still stands.
     *
     * @param  list<string>  $codes
     */
    public static function assertNotSold(array $codes, ?int $exceptOrderId = null, string $field = 'items'): void
    {
        if ($codes === []) {
            return;
        }

        $sold = OrderItem::query()
            ->whereNotNull('serial_numbers')
            ->when($exceptOrderId, fn ($q) => $q->where('order_id', '!=', $exceptOrderId))
            ->whereHas('order', fn ($q) => $q->whereNotIn('status', [Order::STATUS_CANCELLED, Order::STATUS_RETURNED, Order::STATUS_REFUNDED]))
            ->where(function ($q) use ($codes): void {
                foreach ($codes as $code) {
                    $q->orWhereJsonContains('serial_numbers', $code);
                }
            })
            ->with('order:id,order_number')
            ->get(['id', 'order_id', 'serial_numbers']);

        foreach ($sold as $item) {
            $hit = array_values(array_intersect($codes, (array) $item->serial_numbers));

            if ($hit !== []) {
                throw ValidationException::withMessages([$field => __('The code :code was already sold on order :order.', [
                    'code' => $hit[0],
                    'order' => (string) ($item->order?->order_number ?: '#'.$item->order_id),
                ])]);
            }
        }
    }
}
