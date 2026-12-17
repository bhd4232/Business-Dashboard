<?php

namespace App\Services\TasneemImport\Importers;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSpec;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\ImportReport;
use App\Services\TasneemImport\TasneemExportFile;
use App\Services\TasneemImport\TasneemImporter;
use App\Support\StorefrontApi\MachineSpecLabels;
use Illuminate\Support\Str;

/**
 * The machines: the database rows and the machines the website kept in its code (`staticMachines`, only those the
 * database does not have), following docs/website-admin-move/tasneem-mapping.md.
 *
 * - A machine is remembered by its old id, which is also the product's address (slug), so old links keep working.
 * - A product already here (same address, or the old `erpItemCode` is the SKU of an ERP product: the website pushed
 *   its machines to the ERP; Trash counts) is NOT overwritten. Only when it has no specification rows at all are the
 *   machine's rows added, because the new website filters on them; this is noted.
 * - The machine columns (manufacturer, gauge, feeders …) become specification rows with the fixed labels of
 *   MachineSpecLabels, in that order; an empty column gets no row. `application` is one row, one item per line.
 * - `features` are added to the description as a list. The picture alt texts and `ogImage` are not kept.
 * - Price: the one price is the list and the sale price; a machine without a price never shows one.
 * - Availability: in-stock / contact-for-availability / out-of-stock become the pinned labels In stock / On request /
 *   Out of stock. `stockQuantity` becomes an opening stock movement, never a column.
 * - `status` published / draft becomes active / inactive.
 */
class ProductImporter extends TasneemImporter
{
    private const AVAILABILITY = [
        'in-stock' => Product::AVAILABILITY_IN_STOCK,
        'contact-for-availability' => Product::AVAILABILITY_ON_REQUEST,
        'out-of-stock' => Product::AVAILABILITY_OUT_OF_STOCK,
    ];

    /** The Bangla column of a specification row's value, where the old machine had one. */
    private const BANGLA_SPECS = ['fabricType' => 'fabricType_bn', 'application' => 'application_bn'];

    public function entity(): string
    {
        return 'product';
    }

    public function run(ImportContext $context): void
    {
        $export = $this->export($context);

        foreach (array_merge($export->rows('Machine'), $export->items('staticMachines')) as $row) {
            $id = trim((string) ($row['id'] ?? ''));
            $name = trim((string) ($row['name'] ?? ''));

            if ($id === '' || $name === '') {
                continue;
            }

            if ($context->known($this->entity(), $id) !== null) {
                $context->report->count($this->entity(), ImportReport::EXISTING);

                continue;
            }

            $slug = Str::slug($id) ?: Str::slug($name);
            $present = $this->presentAs($row, $slug);

            if ($present !== null) {
                $context->remember($this->entity(), $id, $present['product']);
                $context->report->count($this->entity(), ImportReport::EXISTING);
                $context->report->note($this->entity(), __('Product ":name" is already here (:how): kept as it is, nothing copied.', ['name' => $name, 'how' => $present['how']]));
                $this->completeSpecs($context, $present['product'], $row, $name);

                continue;
            }

            $made = ['image' => 0, 'spec' => 0, 'stock' => 0];

            $product = $this->create($context, $id, function () use ($context, $row, $name, $slug, &$made): Product {
                return $this->make($context, $row, $name, $slug, $made);
            });

            if ($product !== null) {
                foreach ($made as $part => $count) {
                    $context->report->count('product_'.$part, ImportReport::CREATED, $count);
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, int>  $made
     */
    private function make(ImportContext $context, array $row, string $name, string $slug, array &$made): Product
    {
        $price = round(max(0, (float) ($row['price'] ?? 0)), 2);
        $pictures = [];

        foreach ($this->pictures($row) as $position => $url) {
            $stored = $this->copy($context, $url, $position === 0 ? 'products' : 'products/gallery');

            if ($stored !== null) {
                $pictures[] = $stored;
            }
        }

        $made['image'] = count($pictures);

        $product = new Product([
            'name' => Str::limit($name, 255, ''),
            'slug' => $slug,
            'sku' => $this->sku($row, $slug),
            'brand' => $this->text($row['brand'] ?? null, 255),
            'description' => $this->description($row['description'] ?? null, $row['features'] ?? []),
            'availability_mode' => $this->availability($context, $row, $name),
            'show_price' => $price > 0,
            'meta_title' => $this->text($row['seoTitle_en'] ?? null, 191),
            'meta_description' => $this->text($row['seoDesc_en'] ?? null),
            'price' => $price,
            'sale_price' => $price,
            'is_active' => ($row['status'] ?? 'published') === 'published',
            'category_id' => $this->category($context, $row, $name),
            'image' => $pictures[0] ?? null,
            'gallery_images' => count($pictures) > 1 ? array_slice($pictures, 1) : null,
            'translations' => $this->bangla([
                'name' => $row['name_bn'] ?? null,
                'description' => $this->description($row['description_bn'] ?? null, $row['features_bn'] ?? []),
                'meta_title' => $this->text($row['seoTitle_bn'] ?? null, 191),
                'meta_description' => $row['seoDesc_bn'] ?? null,
            ]),
        ]);

        // A product keeps the date it was made on the old site.
        if (($created = $this->date($row['createdAt'] ?? null)) !== null) {
            $product->created_at = $created;
        }

        $product->save();

        $made['spec'] = $this->specs($product, $row);

        $stock = max(0, (int) ($row['stockQuantity'] ?? 0));

        if ($stock > 0) {
            $product->setStockFromProductForm(
                $stock,
                reason: 'Opening stock',
                note: 'Opening stock from the Tasneem Knit website import',
            );
            $made['stock'] = 1;
        }

        return $product;
    }

    /**
     * Writes the specification rows of one machine. @param array<string, mixed> $row
     */
    private function specs(Product $product, array $row): int
    {
        $made = 0;

        foreach (MachineSpecLabels::LABELS as $column => $label) {
            $value = $this->specValue($row[$column] ?? null);

            if ($value === null) {
                continue;
            }

            $bangla = isset(self::BANGLA_SPECS[$column]) ? $this->specValue($row[self::BANGLA_SPECS[$column]] ?? null) : null;

            ProductSpec::query()->create([
                'product_id' => $product->getKey(),
                'label' => $label,
                'value' => $value,
                'translations' => $this->bangla(['value' => $bangla]),
                'sort_order' => $made,
            ]);
            $made++;
        }

        return $made;
    }

    /** A product that was already here gets the machine's rows only when it has none. @param array<string, mixed> $row */
    private function completeSpecs(ImportContext $context, Product $product, array $row, string $name): void
    {
        if ($product->trashed() || ProductSpec::query()->where('product_id', $product->getKey())->exists()) {
            return;
        }

        $made = $this->specs($product, $row);

        if ($made > 0) {
            $context->report->count('product_spec', ImportReport::CREATED, $made);
            $context->report->note($this->entity(), __('Product ":name" had no specification rows: the :count rows of the old machine were added.', ['name' => $name, 'count' => $made]));
        }
    }

    private function specValue(mixed $value): ?string
    {
        if (is_array($value) || (is_string($value) && str_starts_with(trim($value), '['))) {
            $items = $this->texts($value);

            return $items === [] ? null : implode(MachineSpecLabels::LIST_SEPARATOR, $items);
        }

        return is_scalar($value) ? $this->text((string) $value) : null;
    }

    /** The description with the features as a list under it. */
    private function description(mixed $text, mixed $features): ?string
    {
        $text = trim((string) (is_string($text) ? $text : ''));
        $list = $this->texts($features);

        if ($list !== []) {
            $text = trim($text."\n\n".implode("\n", array_map(fn (string $feature): string => '- '.$feature, $list)));
        }

        return $text === '' ? null : $text;
    }

    /**
     * The pictures in order: `images`, then the gallery pictures not already in it; the gallery's primary one first.
     *
     * @param  array<string, mixed>  $row
     * @return list<string>
     */
    private function pictures(array $row): array
    {
        // A full link to the old website and its path are the same picture.
        $pictures = array_values(array_unique(array_map(TasneemExportFile::sitePath(...), $this->texts($row['images'] ?? []))));
        $primary = null;

        foreach ($this->list($row['galleryImages'] ?? []) as $image) {
            $url = is_array($image) ? TasneemExportFile::sitePath((string) ($image['url'] ?? '')) : '';

            if ($url === '') {
                continue;
            }

            if (! in_array($url, $pictures, true)) {
                $pictures[] = $url;
            }

            if ($primary === null && ($image['isPrimary'] ?? false) === true) {
                $primary = $url;
            }
        }

        if ($primary !== null) {
            $pictures = array_values(array_unique([$primary, ...$pictures]));
        }

        return $pictures;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{product: Product, how: string}|null
     */
    private function presentAs(array $row, string $slug): ?array
    {
        $product = Product::query()->withTrashed()->where('slug', $slug)->first();

        if ($product !== null) {
            return ['product' => $product, 'how' => __('same address ":slug"', ['slug' => $slug])];
        }

        $code = trim((string) ($row['erpItemCode'] ?? ''));

        if ($code !== '' && ($product = Product::query()->withTrashed()->where('sku', $code)->first()) !== null) {
            return ['product' => $product, 'how' => __('the old ERP item code ":code" is the SKU of this product', ['code' => $code])];
        }

        return null;
    }

    /** The old ERP item code when it is free here (Trash counts), else one made from the address. @param array<string, mixed> $row */
    private function sku(array $row, string $slug): string
    {
        $code = Str::limit(trim((string) ($row['erpItemCode'] ?? '')), 60, '');

        if ($code !== '' && ! Product::query()->withTrashed()->where('sku', $code)->exists()) {
            return $code;
        }

        $base = Str::limit(Str::upper($slug) ?: 'MACHINE', 60, '');
        $sku = $base;
        $suffix = 2;

        while (Product::query()->withTrashed()->where('sku', $sku)->exists()) {
            $sku = $base.'-'.$suffix++;
        }

        return $sku;
    }

    /** @param array<string, mixed> $row */
    private function availability(ImportContext $context, array $row, string $name): string
    {
        $value = strtolower(trim((string) ($row['availability'] ?? '')));

        if (isset(self::AVAILABILITY[$value])) {
            return self::AVAILABILITY[$value];
        }

        $context->report->note($this->entity(), __('Product ":name" has the stock status ":status", which is not known: set to "on request".', ['name' => $name, 'status' => $value]));

        return Product::AVAILABILITY_ON_REQUEST;
    }

    /** @param array<string, mixed> $row */
    private function category(ImportContext $context, array $row, string $name): ?int
    {
        $slug = Str::slug((string) ($row['category'] ?? ''));
        $known = $slug !== '' ? $context->known('category', $slug) : null;
        $category = $known !== null
            ? Category::query()->withTrashed()->find($known->record_id)
            : ($slug !== '' ? Category::query()->withTrashed()->where('slug', $slug)->first() : null);

        if ($category === null) {
            $context->report->note($this->entity(), __('Product ":name" has no category here (its category was not imported).', ['name' => $name]));

            return null;
        }

        return $category->getKey();
    }
}
