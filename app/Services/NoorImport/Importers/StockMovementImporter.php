<?php

namespace App\Services\NoorImport\Importers;

use App\Models\Product;
use App\Models\StockMovement;
use App\Services\NoorImport\Concerns\ReadsOldRows;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\Importer;
use App\Services\NoorImport\ImportReport;
use App\Services\NoorImport\StaffMap;
use App\Support\StorefrontApi\Phone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * The staff app's stock ledger of the website (`StockMovement`) becomes rows of the ERP's own stock ledger, product by
 * product, so Inventory → Stock desk shows the old sales, goods in, returns and count corrections with their dates,
 * prices and buyers (step 1b import). Runs after `product` and `quote_request`.
 *
 * - IN → goods in (`purchase`), SALE → `sale`, RETURN → `return`, ADJUST → count correction (`adjustment`). The ERP
 *   computes the stock from its ledger, so the product ends at the old site's stock.
 * - Stock the website had before its ledger began (the first row's balance minus its change, or the whole stock of a
 *   product with no ledger rows) comes in as one **opening** row.
 * - A product that already has stock rows in the ERP is left alone (its stock would be counted twice) and listed.
 * - Afterwards the old buying price (`costPriceBdt`) and low-stock level (`lowStockAt`) are filled in where the ERP
 *   product has none. The level is set last, so replaying old sales raises no low-stock alert.
 * - A product is done in one piece: if one of its rows fails, none of them stays, and the product is listed.
 */
class StockMovementImporter extends Importer
{
    use ReadsOldRows;

    private const TYPES = [
        'IN' => 'purchase',
        'SALE' => 'sale',
        'RETURN' => 'return',
        'ADJUST' => 'adjustment',
    ];

    public function entity(): string
    {
        return 'stock_movement';
    }

    public function run(ImportContext $context): void
    {
        $staff = new StaffMap($context);
        $ledgers = [];

        foreach ($context->export->rows('StockMovement') as $row) {
            $ledgers[(string) ($row['productId'] ?? '')][] = $row;
        }

        $busy = [];
        $mismatch = [];

        foreach ($context->export->rows('Product') as $product) {
            $oldId = (string) ($product['id'] ?? '');
            $rows = $ledgers[$oldId] ?? [];
            $stockQty = (int) ($product['stockQty'] ?? 0);

            if ($oldId === '' || ($rows === [] && $stockQty === 0 && blank($product['costPriceBdt'] ?? null) && blank($product['lowStockAt'] ?? null))) {
                continue;
            }

            $productId = $this->knownId($context, 'product', $oldId);
            $erp = $productId !== null ? Product::query()->withTrashed()->find($productId) : null;

            if ($erp === null) {
                $context->report->count($this->entity(), ImportReport::SKIPPED, max(1, count($rows)));
                $context->report->note($this->entity(), __('The stock of ":name" was left out: the product is not in the ERP.', ['name' => (string) ($product['name'] ?? $oldId)]));

                continue;
            }

            if ($context->known('stock_product', $oldId) !== null) {
                $context->report->count($this->entity(), ImportReport::EXISTING, count($rows));

                continue;
            }

            if ($erp->has_variants || StockMovement::query()->where('product_id', $erp->getKey())->exists()) {
                $context->report->count($this->entity(), ImportReport::SKIPPED, count($rows));
                $busy[] = $erp->name.' ('.$stockQty.')';
                $context->remember('stock_product', $oldId, $erp);
                $this->fillProduct($erp, $product);

                continue;
            }

            usort($rows, fn (array $a, array $b): int => strcmp((string) ($a['createdAt'] ?? ''), (string) ($b['createdAt'] ?? '')));

            try {
                $made = DB::transaction(fn (): int => $this->replay($context, $staff, $erp, $product, $rows));
            } catch (Throwable $exception) {
                $context->report->count($this->entity(), ImportReport::FAILED, max(1, count($rows)));
                $context->report->note($this->entity(), __('The stock of ":name" was not imported: :reason', ['name' => $erp->name, 'reason' => Str::limit($exception->getMessage(), 200)]));

                continue;
            }

            $context->remember('stock_product', $oldId, $erp);
            $context->report->count($this->entity(), ImportReport::CREATED, $made);
            $this->fillProduct($erp, $product);

            $now = (int) Product::query()->withTrashed()->whereKey($erp->getKey())->value('stock');

            if ($now !== $stockQty) {
                $mismatch[] = $erp->name.' ('.$now.' / '.$stockQty.')';
            }
        }

        if ($busy !== []) {
            $context->report->note($this->entity(), __('These products already have stock entries in the ERP, so their old stock ledger was not brought in (the old stock in brackets; check it on the Stock desk): :list', ['list' => implode('; ', $busy)]));
        }

        if ($mismatch !== []) {
            $context->report->note($this->entity(), __('After the import these products have a stock that differs from the old website (ERP / old): :list', ['list' => implode('; ', $mismatch)]));
        }

        $staff->noteMissing($this->entity());
    }

    /**
     * Writes one product's ledger; returns how many rows were made.
     *
     * @param  array<string, mixed>  $product
     * @param  list<array<string, mixed>>  $rows
     */
    private function replay(ImportContext $context, StaffMap $staff, Product $erp, array $product, array $rows): int
    {
        $made = 0;
        $first = $rows[0] ?? null;
        $opening = $first === null
            ? (int) ($product['stockQty'] ?? 0)
            : (int) ($first['balanceAfter'] ?? 0) - (int) ($first['quantity'] ?? 0);

        if ($opening > 0) {
            $this->movement($erp, [
                'type' => 'opening',
                'quantity' => $opening,
                'note' => 'Stock on the old website before its stock ledger began',
            ], $this->date($first['createdAt'] ?? null)?->subSecond() ?? $this->date($product['createdAt'] ?? null) ?? now());
            $made++;
        } elseif ($opening < 0) {
            $context->report->note($this->entity(), __('The old ledger of ":name" starts below 0 (:count); it is brought in as it is.', ['name' => $erp->name, 'count' => $opening]));
        }

        foreach ($rows as $row) {
            $type = self::TYPES[strtoupper(trim((string) ($row['type'] ?? '')))] ?? null;
            $quantity = (int) ($row['quantity'] ?? 0);

            if ($type === null || $quantity === 0) {
                $context->report->count($this->entity(), ImportReport::SKIPPED);

                continue;
            }

            $actor = $staff->label($row['actor'] ?? null);
            $userId = $staff->userId($row['actor'] ?? null);
            $note = $this->text($row['note'] ?? null);

            if ($actor !== null && $userId === null) {
                $note = trim(($note ?? '').' ['.$actor.']');
            }

            $this->movement($erp, [
                'type' => $type,
                'quantity' => $quantity,
                'reason' => $type === 'adjustment' ? Str::limit($this->text($row['note'] ?? null) ?? 'Count correction on the old website', 255, '') : null,
                'note' => $note === null ? null : Str::limit($note, 1000, ''),
                'unit_price' => filled($row['unitPriceBdt'] ?? null) ? (float) $row['unitPriceBdt'] : null,
                'customer_name' => $this->text($row['customerName'] ?? null, 120),
                'customer_phone' => $this->text(Phone::normalize((string) ($row['customerPhone'] ?? '')), 30),
                'lead_id' => $this->knownId($context, 'quote_request', $row['quoteId'] ?? null),
                'created_by' => $userId,
            ], $this->date($row['createdAt'] ?? null) ?? now());
            $made++;
        }

        return $made;
    }

    /** @param array<string, mixed> $fields */
    private function movement(Product $erp, array $fields, Carbon $at): void
    {
        $movement = new StockMovement($fields + ['product_id' => $erp->getKey(), 'company_id' => $erp->company_id]);
        $movement->created_at = $at;
        $movement->updated_at = $at;
        $movement->save();
    }

    /**
     * The old buying price and low-stock level, where the ERP product has none.
     *
     * @param  array<string, mixed>  $product
     */
    private function fillProduct(Product $erp, array $product): void
    {
        $fill = [];

        if (filled($product['costPriceBdt'] ?? null) && (float) $erp->cost_price <= 0) {
            $fill['cost_price'] = (float) $product['costPriceBdt'];
        }

        if ((int) ($product['lowStockAt'] ?? 0) > 0 && (int) $erp->reorder_level <= 0) {
            $fill['reorder_level'] = (int) $product['lowStockAt'];
        }

        if ($fill !== []) {
            Product::query()->withTrashed()->whereKey($erp->getKey())->update($fill);
        }
    }
}
