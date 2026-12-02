<?php

namespace App\Services\NoorImport\Importers;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductDocument;
use App\Models\ProductSpec;
use App\Models\StockMovement;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\Importer;
use App\Services\NoorImport\ImportReport;
use App\Services\NoorImport\MoqText;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * The products, with their pictures, specification rows and download documents.
 *
 * - A product already here (found by its address, or by the old `erpProductId` matching an ERP product's SKU or id;
 *   Trash counts) is NOT touched and not copied: it is listed, and the website fields of that product are completed
 *   by hand. Its reviews still go to it.
 * - A row flagged "demo" (the old table's default, switched off by the old admin on every save) is only imported when
 *   the owner confirmed it in the review file.
 * - The old `showPrice` is set on every product explicitly: it defaulted to OFF on the old site and defaults to ON here.
 *   A product with no price never shows one.
 * - `priceBdt` is one price: it becomes both the list price and the sale price, so no discount is shown.
 * - `isFeatured`, `sortOrder`, `erpProductId` and `erpSyncedAt` are not moved (UPDATE_NOTES 2026-11-22); the featured
 *   products are listed so the owner can put them into an offer.
 */
class ProductImporter extends Importer
{
    /** Old stockStatus => the ERP's availability_mode. */
    private const AVAILABILITY = [
        'IN_STOCK' => Product::AVAILABILITY_IN_STOCK,
        'INCOMING' => Product::AVAILABILITY_INCOMING,
        'ON_REQUEST' => Product::AVAILABILITY_ON_REQUEST,
        'OUT_OF_STOCK' => Product::AVAILABILITY_OUT_OF_STOCK,
    ];

    /** Old stock-ledger type => the ERP's stock movement type. */
    private const MOVEMENT_TYPES = [
        'IN' => 'purchase',
        'SALE' => 'sale',
        'RETURN' => 'return',
        'ADJUST' => 'adjustment',
    ];

    /** Old document key => the ERP's document kind, in the order the old product page printed them. */
    private const DOCUMENT_KINDS = [
        'datasheet' => ProductDocument::KIND_DATASHEET,
        'warranty' => ProductDocument::KIND_WARRANTY,
        'certificate' => ProductDocument::KIND_CERTIFICATE,
        'manual' => ProductDocument::KIND_MANUAL,
        'testReport' => ProductDocument::KIND_TEST_REPORT,
        'packingSheet' => ProductDocument::KIND_PACKING_SHEET,
    ];

    public function entity(): string
    {
        return 'product';
    }

    public function run(ImportContext $context): void
    {
        $images = $this->grouped($context->export->rows('ProductImage'));
        $specs = $this->grouped($context->export->rows('ProductSpec'));
        $movements = $this->groupedBy($context->export->rows('StockMovement'), 'productId');
        $featured = [];

        foreach ($context->export->rows('Product') as $row) {
            $id = (string) ($row['id'] ?? '');
            $name = trim((string) ($row['name'] ?? ''));

            if ($id === '' || $name === '') {
                continue;
            }

            if ($context->known($this->entity(), $id) !== null) {
                $context->report->count($this->entity(), ImportReport::EXISTING);

                continue;
            }

            $slug = Str::slug((string) ($row['slug'] ?? '')) ?: Str::slug($name);
            $present = $this->presentAs($row, $slug);

            if ($present !== null) {
                $context->remember($this->entity(), $id, $present['product']);
                $context->report->count($this->entity(), ImportReport::EXISTING);
                $context->report->note($this->entity(), __('Product ":name" is already here (:how): kept as it is, nothing copied.', ['name' => $name, 'how' => $present['how']]));

                continue;
            }

            if (($row['isDemo'] ?? false) === true) {
                $confirmed = $context->confirmed($this->entity(), $id);
                $context->report->review($this->entity(), $id, $this->label($row).' (demo flag ON)', $confirmed);

                if (! $confirmed) {
                    $context->report->count($this->entity(), ImportReport::UNCONFIRMED);

                    continue;
                }
            }

            $made = ['image' => 0, 'spec' => 0, 'document' => 0, 'stock_movement' => 0];

            $product = $this->create($context, $id, function () use ($context, $row, $id, $name, $slug, $images, $specs, $movements, &$made): Product {
                return $this->make($context, $row, $id, $name, $slug, $images[$id] ?? [], $specs[$id] ?? [], $movements[$id] ?? [], $made);
            });

            if ($product === null) {
                continue;
            }

            foreach ($made as $part => $count) {
                if ($part === 'stock_movement') {
                    $context->report->count('stock_movement', ImportReport::CREATED, $count);

                    continue;
                }

                $context->report->count('product_'.$part, ImportReport::CREATED, $count);
            }

            if ($row['isFeatured'] ?? false) {
                $featured[] = $name;
            }
        }

        if ($featured !== []) {
            $context->report->note($this->entity(), __('Marked "featured" on the old site (the ERP takes featured products from Offers, so put them into one): :names', ['names' => implode(', ', $featured)]));
        }
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<array<string, mixed>>  $images
     * @param  list<array<string, mixed>>  $specs
     * @param  list<array<string, mixed>>  $movements  the old stock ledger of this product, oldest first
     * @param  array<string, int>  $made  what was made besides the product itself
     */
    private function make(ImportContext $context, array $row, string $id, string $name, string $slug, array $images, array $specs, array $movements, array &$made): Product
    {
        $price = max(0, (int) ($row['priceBdt'] ?? 0));
        $showPrice = ($row['showPrice'] ?? false) === true;

        if ($showPrice && $price === 0) {
            $showPrice = false;
            $context->report->note($this->entity(), __('Product ":name" was set to show its price but has none: its price stays hidden.', ['name' => $name]));
        }

        $pictures = [];

        foreach ($images as $position => $image) {
            $stored = $context->copyPublicFile($image['url'] ?? null, $position === 0 ? 'products' : 'products/gallery', $this->entity());

            if ($stored !== null) {
                $pictures[] = $stored;
            }
        }

        $made['image'] = count($pictures);

        $product = new Product([
            'name' => Str::limit($name, 255, ''),
            'slug' => $slug !== '' ? $slug : null,
            'sku' => $this->sku($row, $slug),
            'brand' => $this->text($row['brand'] ?? null, 255),
            'model_number' => $this->text($row['model'] ?? null, 120),
            'short_description' => $this->text($row['shortDescription'] ?? null),
            'description' => $this->text($row['description'] ?? null),
            'lead_time' => $this->text($row['leadTime'] ?? null, 191),
            'moq_text' => $this->text($row['moq'] ?? null, 191),
            'availability_mode' => $this->availability($row, $name, $context),
            'show_price' => $showPrice,
            'meta_title' => $this->text($row['metaTitle'] ?? null, 191),
            'meta_description' => $this->text($row['metaDescription'] ?? null),
            'price' => $price,
            'sale_price' => $price,
            'moq' => $this->moq($row, $name, $context),
            'is_active' => (bool) ($row['isActive'] ?? true),
            'category_id' => $this->category($context, $row, $name),
            'image' => $pictures[0] ?? null,
            'gallery_images' => count($pictures) > 1 ? array_slice($pictures, 1) : null,
            'translations' => $this->translations($row, [
                'name' => 'nameBn', 'short_description' => 'shortDescriptionBn', 'description' => 'descriptionBn',
                'lead_time' => 'leadTimeBn', 'moq_text' => 'moqBn', 'meta_title' => 'metaTitleBn', 'meta_description' => 'metaDescriptionBn',
            ]),
        ]);

        // A product keeps the date it was made on the old site.
        if (filled($row['createdAt'] ?? null)) {
            $product->created_at = Carbon::parse((string) $row['createdAt']);
        }

        // The staff app's stock fields: the unit, the buying price and the low-stock limit have a home in the ERP.
        if (filled($row['stockUnit'] ?? null)) {
            $product->unit = $this->text($row['stockUnit'], 50);
        }

        if (is_numeric($row['costPriceBdt'] ?? null)) {
            $product->cost_price = max(0, (int) $row['costPriceBdt']);
        }

        if (is_numeric($row['lowStockAt'] ?? null)) {
            $product->reorder_level = max(0, (int) $row['lowStockAt']);
        }

        $product->save();

        $this->stock($context, $product, $row, $movements, $made);

        foreach ($specs as $spec) {
            $label = trim((string) ($spec['label'] ?? ''));
            $value = trim((string) ($spec['value'] ?? ''));

            if ($label === '' || $value === '') {
                continue;
            }

            ProductSpec::query()->create([
                'product_id' => $product->getKey(),
                'label' => Str::limit($label, 191, ''),
                'value' => $value,
                'translations' => $this->translations($spec, ['label' => 'labelBn', 'value' => 'valueBn']),
                'sort_order' => (int) ($spec['sortOrder'] ?? 0),
            ]);
            $made['spec']++;
        }

        $position = 0;

        foreach ($this->documents($row['datasheetUrl'] ?? null) as $kind => $url) {
            $path = $context->copyPublicFile($url, 'products/documents', $this->entity());

            if ($path === null) {
                continue;
            }

            ProductDocument::query()->create([
                'product_id' => $product->getKey(),
                'kind' => $kind,
                'path' => Str::limit($path, 500, ''),
                'sort_order' => $position++,
            ]);
            $made['document']++;
        }

        return $product;
    }

    /**
     * The product the ERP already has for this old one, with how it was found.
     *
     * @param  array<string, mixed>  $row
     * @return array{product: Product, how: string}|null
     */
    private function presentAs(array $row, string $slug): ?array
    {
        if ($slug !== '') {
            $product = Product::query()->withTrashed()->where('slug', $slug)->first();

            if ($product !== null) {
                return ['product' => $product, 'how' => __('same address ":slug"', ['slug' => $slug])];
            }
        }

        $reference = trim((string) ($row['erpProductId'] ?? ''));

        if ($reference !== '') {
            $product = Product::query()->withTrashed()->where('sku', $reference)->first()
                ?? (ctype_digit($reference) ? Product::query()->withTrashed()->find((int) $reference) : null);

            if ($product !== null) {
                return ['product' => $product, 'how' => __('the old ERP link ":reference" matches SKU :sku', ['reference' => $reference, 'sku' => $product->sku])];
            }
        }

        return null;
    }

    /**
     * An address for the stock list that is free in this company (Trash counts): the model number, else the address.
     *
     * @param  array<string, mixed>  $row
     */
    private function sku(array $row, string $slug): string
    {
        $base = Str::upper(trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', (string) ($row['model'] ?? '')), '-'));

        if ($base === '') {
            $base = Str::upper($slug) ?: 'PRODUCT';
        }

        $base = Str::limit($base, 60, '');
        $sku = $base;
        $suffix = 2;

        while (Product::query()->withTrashed()->where('sku', $sku)->exists()) {
            $sku = $base.'-'.$suffix++;
        }

        return $sku;
    }

    /** @param array<string, mixed> $row */
    private function availability(array $row, string $name, ImportContext $context): string
    {
        // The old "automatic" stock mode follows the real stock and shows "On request" when it is empty.
        if (strtoupper(trim((string) ($row['websiteStockMode'] ?? ''))) === 'AUTO') {
            return Product::AVAILABILITY_AUTO_ON_REQUEST;
        }

        $status = strtoupper(trim((string) ($row['stockStatus'] ?? '')));

        if (isset(self::AVAILABILITY[$status])) {
            return self::AVAILABILITY[$status];
        }

        $context->report->note($this->entity(), __('Product ":name" has the stock status ":status", which is not known: set to "on request".', ['name' => $name, 'status' => $status]));

        return Product::AVAILABILITY_ON_REQUEST;
    }

    /**
     * The old stock ledger becomes the ERP's stock movements (purchase, sale, return, adjustment), each with its own
     * date, so the ERP's stock is what the old site counted. The old table's customer, price and staff name have no
     * column of their own here: they are kept in the movement's note. When the ledger does not add up to the old
     * stock count (or there is no ledger at all), one opening movement (or a negative adjustment) closes the gap.
     * Only a product made by this import gets any of it: the stock of a product that was already here is never touched.
     *
     * @param  array<string, mixed>  $row
     * @param  list<array<string, mixed>>  $movements
     * @param  array<string, int>  $made
     */
    private function stock(ImportContext $context, Product $product, array $row, array $movements, array &$made): void
    {
        if (! array_key_exists('stockQty', $row) && $movements === []) {
            return;
        }

        $target = (int) ($row['stockQty'] ?? 0);
        $sum = 0;
        $earliest = $this->dateOf($row['createdAt'] ?? null) ?? now();
        $latest = $earliest;
        $ready = [];

        foreach ($movements as $movement) {
            $type = self::MOVEMENT_TYPES[strtoupper(trim((string) ($movement['type'] ?? '')))] ?? null;
            $quantity = (int) ($movement['quantity'] ?? 0);

            if ($type === null || $quantity === 0) {
                $context->report->count('stock_movement', ImportReport::SKIPPED);

                continue;
            }

            $at = $this->dateOf($movement['createdAt'] ?? null) ?? $earliest;
            $earliest = $at->lt($earliest) ? $at : $earliest;
            $latest = $at->gt($latest) ? $at : $latest;
            $sum += $type === 'sale' ? -abs($quantity) : ($type === 'adjustment' ? $quantity : abs($quantity));
            $ready[] = [$type, $quantity, $at, $this->movementNote($movement), $this->text($movement['note'] ?? null, 500)];
        }

        $gap = $target - $sum;

        if ($gap > 0) {
            $this->saveMovement($product, 'opening', $gap, $earliest->copy()->subSecond(), 'Stock carried over from the old website.', null);
            $made['stock_movement']++;
        }

        foreach ($ready as [$type, $quantity, $at, $note, $reason]) {
            $this->saveMovement($product, $type, $quantity, $at, $note, $reason);
            $made['stock_movement']++;
        }

        if ($gap < 0) {
            $this->saveMovement($product, 'adjustment', $gap, $latest->copy()->addSecond(), 'The old website counted less stock than its own ledger adds up to.', 'Matched to the old website\'s stock count');
            $made['stock_movement']++;
            $context->report->note($this->entity(), __('Product ":name": the old stock ledger added up to :ledger but the old stock count was :count: one adjustment of :gap matches it.', ['name' => $product->name, 'ledger' => $sum, 'count' => $target, 'gap' => $gap]));
        }
    }

    private function saveMovement(Product $product, string $type, int $quantity, Carbon $at, string $note, ?string $reason): void
    {
        $movement = new StockMovement([
            'product_id' => $product->getKey(),
            'type' => $type,
            'quantity' => $quantity,
            // An adjustment has to say why; the old ledger asked for the same.
            'reason' => $type === 'adjustment' ? ($reason ?? 'Imported from the old website') : null,
            'note' => Str::limit($note, 1000, ''),
        ]);
        // What happened on the old website already happened: it is recorded, not re-checked against today's stock.
        $movement->allowNegativeStock = true;
        $movement->created_at = $at;
        $movement->updated_at = $at;
        $movement->save();
    }

    /**
     * The movement's note: the old note, who it was for, the price, and who recorded it.
     *
     * @param  array<string, mixed>  $movement
     */
    private function movementNote(array $movement): string
    {
        $who = collect([$this->text($movement['customerName'] ?? null, 120), $this->text($movement['customerPhone'] ?? null, 30)])->filter()->implode(', ');

        return collect([
            $this->text($movement['note'] ?? null, 500),
            $who !== '' ? 'Customer: '.$who : null,
            is_numeric($movement['unitPriceBdt'] ?? null) ? 'Unit price: BDT '.number_format((int) $movement['unitPriceBdt']) : null,
            $this->text($movement['actor'] ?? null, 120) !== null ? 'Recorded by '.$this->text($movement['actor'], 120).' on the old website' : null,
        ])->filter()->implode(' · ');
    }

    /** @param array<string, mixed> $row */
    private function moq(array $row, string $name, ImportContext $context): ?int
    {
        $texts = array_values(array_filter([
            trim((string) ($row['moq'] ?? '')),
            trim((string) ($row['moqBn'] ?? '')),
        ], fn (string $text): bool => $text !== ''));

        foreach ($texts as $text) {
            $number = MoqText::read($text);

            if ($number !== null) {
                return $number;
            }
        }

        if ($texts !== []) {
            $context->report->note($this->entity(), __('Product ":name": the minimum order ":text" could not be read as a number, so the number is left empty (the text itself is kept for the website).', ['name' => $name, 'text' => $texts[0]]));
        }

        return null;
    }

    /** @param array<string, mixed> $row */
    private function category(ImportContext $context, array $row, string $name): ?int
    {
        $source = (string) ($row['categoryId'] ?? '');
        $known = $source !== '' ? $context->known('category', $source) : null;
        $category = $known !== null ? Category::query()->withTrashed()->find($known->record_id) : null;

        if ($category === null) {
            $context->report->note($this->entity(), __('Product ":name" has no category here (its category was not imported).', ['name' => $name]));

            return null;
        }

        return $category->getKey();
    }

    /**
     * The documents of the old `datasheetUrl`: a plain address (the datasheet) or a JSON text of up to six addresses.
     * Addresses the old site itself ignored ("#", example.com, no http or slash at the start) are ignored too.
     *
     * @return array<string, string> ERP document kind => address
     */
    private function documents(mixed $raw): array
    {
        $text = trim((string) $raw);

        if ($text === '') {
            return [];
        }

        $addresses = ['datasheet' => $text];

        if (str_starts_with($text, '{') && str_ends_with($text, '}')) {
            $decoded = json_decode($text, true);
            $addresses = is_array($decoded) ? $decoded : $addresses;
        }

        $found = [];

        foreach (self::DOCUMENT_KINDS as $key => $kind) {
            $address = is_string($addresses[$key] ?? null) ? trim($addresses[$key]) : '';

            if ($this->usableAddress($address)) {
                $found[$kind] = $address;
            }
        }

        return $found;
    }

    private function usableAddress(string $address): bool
    {
        if ($address === '' || in_array($address, ['#', '/#', '/'], true) || str_contains(strtolower($address), 'example.com')) {
            return false;
        }

        return str_starts_with($address, 'http://') || str_starts_with($address, 'https://') || str_starts_with($address, '/');
    }

    /**
     * Rows of a child table by the id of their product, in the old order.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, list<array<string, mixed>>>
     */
    private function grouped(array $rows): array
    {
        usort($rows, fn (array $a, array $b): int => (int) ($a['sortOrder'] ?? 0) <=> (int) ($b['sortOrder'] ?? 0));

        $grouped = [];

        foreach ($rows as $row) {
            $grouped[(string) ($row['productId'] ?? '')][] = $row;
        }

        return $grouped;
    }

    /** @param array<string, mixed> $row */
    private function label(array $row): string
    {
        $parts = array_filter([
            trim((string) ($row['name'] ?? '')),
            trim((string) ($row['model'] ?? '')),
            filled($row['priceBdt'] ?? null) ? ($row['priceBdt'].' BDT') : null,
            ($row['isActive'] ?? true) ? 'shown on the old site' : 'hidden on the old site',
        ]);

        return implode(', ', $parts);
    }
}
