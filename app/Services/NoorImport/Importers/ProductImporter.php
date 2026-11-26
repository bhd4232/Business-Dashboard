<?php

namespace App\Services\NoorImport\Importers;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductDocument;
use App\Models\ProductSpec;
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

            $made = ['image' => 0, 'spec' => 0, 'document' => 0];

            $product = $this->create($context, $id, function () use ($context, $row, $id, $name, $slug, $images, $specs, &$made): Product {
                return $this->make($context, $row, $id, $name, $slug, $images[$id] ?? [], $specs[$id] ?? [], $made);
            });

            if ($product === null) {
                continue;
            }

            foreach ($made as $part => $count) {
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
     * @param  array<string, int>  $made  what was made besides the product itself
     */
    private function make(ImportContext $context, array $row, string $id, string $name, string $slug, array $images, array $specs, array &$made): Product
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

        $product->save();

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
        $status = strtoupper(trim((string) ($row['stockStatus'] ?? '')));

        if (isset(self::AVAILABILITY[$status])) {
            return self::AVAILABILITY[$status];
        }

        $context->report->note($this->entity(), __('Product ":name" has the stock status ":status", which is not known: set to "on request".', ['name' => $name, 'status' => $status]));

        return Product::AVAILABILITY_ON_REQUEST;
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
