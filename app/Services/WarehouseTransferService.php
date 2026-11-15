<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Moves stock from one warehouse to another as a pair of stock movements
 * (a negative adjustment at the source and a positive one at the
 * destination). No separate transfer table: the ledger already has the
 * audit trail, and the source validation refuses a move the shelf cannot
 * cover.
 */
class WarehouseTransferService
{
    public function transfer(
        Product $product,
        ?ProductVariant $variant,
        Warehouse $from,
        Warehouse $to,
        int $quantity,
        ?string $note = null,
    ): void {
        if ($quantity <= 0) {
            throw ValidationException::withMessages([
                'quantity' => __('The quantity must be greater than zero.'),
            ]);
        }

        if ((int) $from->getKey() === (int) $to->getKey()) {
            throw ValidationException::withMessages([
                'to_warehouse_id' => __('Choose two different warehouses.'),
            ]);
        }

        if ((int) $from->company_id !== (int) $to->company_id || (int) $product->company_id !== (int) $from->company_id) {
            throw ValidationException::withMessages([
                'product_id' => __('The product and both warehouses must belong to the current company.'),
            ]);
        }

        if ($variant && (int) $variant->product_id !== (int) $product->getKey()) {
            throw ValidationException::withMessages([
                'product_variant_id' => __('Please select a variation of this product.'),
            ]);
        }

        $reference = 'warehouse_transfer';
        $transferGroup = (string) Str::uuid();
        $reason = __('Warehouse transfer: :from → :to', [
            'from' => $from->name,
            'to' => $to->name,
        ]);
        $note = filled($note) ? trim((string) $note) : null;

        DB::transaction(function () use ($product, $variant, $from, $to, $quantity, $reference, $transferGroup, $reason, $note): void {
            StockMovement::query()->create([
                'company_id' => $product->company_id,
                'warehouse_id' => $from->getKey(),
                'product_id' => $product->getKey(),
                'product_variant_id' => $variant?->getKey(),
                'type' => 'adjustment',
                'quantity' => -$quantity,
                'reason' => $reason,
                'reference_type' => $reference,
                'transfer_group' => $transferGroup,
                'note' => $note,
            ]);

            StockMovement::query()->create([
                'company_id' => $product->company_id,
                'warehouse_id' => $to->getKey(),
                'product_id' => $product->getKey(),
                'product_variant_id' => $variant?->getKey(),
                'type' => 'adjustment',
                'quantity' => $quantity,
                'reason' => $reason,
                'reference_type' => $reference,
                'transfer_group' => $transferGroup,
                'note' => $note,
            ]);
        });
    }
}
