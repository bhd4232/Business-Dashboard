<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\WordPressBackup\WooBackupCatalog;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Puts back product pictures the WooCommerce import saved and the server later
 * lost (the files were on a local disk that was wiped, never copied to R2),
 * using the pictures of the old site's WordPress backup.
 *
 * Only a picture whose file is really missing from every storage disk and
 * whose name is one the importer made (`woo-<random>.<ext>`) is touched, so a
 * picture the team uploaded by hand, a picture that still loads and a picture
 * given as a full web address are never replaced. The old site's product is
 * found like the importer found it (SKU, then slug) from the backup's database
 * dump, its picture list is main picture first and then the gallery, and a
 * gallery is only repaired when the ERP and the backup agree on how many
 * gallery pictures the product has (otherwise a position could point at the
 * wrong photo). A variation's picture is matched by the variation SKU only.
 *
 * The file is copied from the backup's `wp-content/uploads` folder to the
 * company's public storage (WebP for JPEG/PNG, like every admin upload) under
 * a new name, and the product keeps pointing at the new path. Company scoped;
 * running it twice changes nothing the second time.
 */
class WooCommerceImageRepairService
{
    /** Files the WooCommerce importer made start like this; nothing else is repaired. */
    public const IMPORTED_PREFIX = 'woo-';

    private const PICTURE_TYPES = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    public function __construct(
        protected CompanyContext $context,
        protected CompanyStorageService $storage,
        protected ImageOptimizerService $optimizer,
    ) {}

    /**
     * What is missing and what the backup can restore, picture by picture.
     * Nothing is written.
     *
     * @param  list<string>  $onlySkus  limit to these product SKUs (empty = every product of the company)
     * @return array{rows: list<array<string, mixed>>, stats: array{products: int, pictures: int, present: int, missing: int, restorable: int}}
     */
    public function plan(Company $company, WooBackupCatalog $catalog, string $uploadsDir, array $onlySkus = []): array
    {
        $this->context->set($company);

        $onlySkus = array_values(array_filter(array_map(fn (string $sku): string => mb_strtolower(trim($sku)), $onlySkus)));
        $rows = [];
        $stats = ['products' => 0, 'pictures' => 0, 'present' => 0, 'missing' => 0, 'restorable' => 0];

        Product::query()
            ->where('company_id', $company->getKey())
            ->with('variants')
            ->orderBy('id')
            ->chunkById(200, function ($products) use ($company, $catalog, $uploadsDir, $onlySkus, &$rows, &$stats): void {
                foreach ($products as $product) {
                    if ($onlySkus !== [] && ! in_array(mb_strtolower((string) $product->sku), $onlySkus, true)) {
                        continue;
                    }

                    $stats['products']++;
                    $woo = null;
                    $wooLooked = false;

                    foreach ($this->slotsOf($product) as $slot) {
                        $state = $this->state($company, $slot['path']);

                        if ($state === 'external') {
                            continue;
                        }

                        $stats['pictures']++;

                        if ($state === 'present') {
                            $stats['present']++;

                            continue;
                        }

                        $stats['missing']++;
                        $row = [
                            'product_id' => (int) $product->getKey(),
                            'sku' => (string) $product->sku,
                            'name' => (string) $product->name,
                            'slot' => $slot['slot'],
                            'variant_id' => $slot['variant_id'],
                            'index' => $slot['index'],
                            'area' => $slot['area'],
                            'current' => $slot['path'],
                            'action' => 'keep',
                            'reason' => 'invalid-path',
                            'source' => null,
                        ];

                        if ($state === 'invalid') {
                            $rows[] = $row;

                            continue;
                        }

                        if (! str_starts_with(basename($slot['path']), self::IMPORTED_PREFIX)) {
                            $rows[] = [...$row, 'reason' => 'not-from-import'];

                            continue;
                        }

                        if (! $wooLooked) {
                            $woo = $catalog->match((string) $product->sku, (string) $product->slug);
                            $wooLooked = true;
                        }

                        if ($woo === null) {
                            $rows[] = [...$row, 'reason' => 'no-match'];

                            continue;
                        }

                        [$source, $reason] = $this->wantedPicture($product, $woo, $slot);

                        if ($source === null) {
                            $rows[] = [...$row, 'reason' => $reason];

                            continue;
                        }

                        // A path from a backup is data: one that climbs out of the uploads folder is never read or listed.
                        if (! $this->isSafeRelativePath($source)) {
                            $rows[] = [...$row, 'reason' => 'unsafe-path'];

                            continue;
                        }

                        $found = $this->findUpload($uploadsDir, $source);

                        if ($found === null) {
                            $rows[] = [...$row, 'reason' => 'file-not-in-backup', 'source' => $source];

                            continue;
                        }

                        $stats['restorable']++;
                        $rows[] = [...$row, 'action' => 'restore', 'reason' => 'missing-file', 'source' => $found];
                    }
                }
            });

        return ['rows' => $rows, 'stats' => $stats];
    }

    /**
     * Copies the pictures of the rows a plan marked "restore". Each product is
     * read again and each picture checked again first, so a picture changed
     * since the plan was made is left alone. One bad file never stops the run.
     *
     * @param  list<array<string, mixed>>  $rows  the plan's rows
     * @return array{restored: int, skipped: int, failed: list<array<string, mixed>>, changes: list<array<string, mixed>>}
     */
    public function apply(Company $company, array $rows, string $uploadsDir): array
    {
        $this->context->set($company);

        $result = ['restored' => 0, 'skipped' => 0, 'failed' => [], 'changes' => []];

        $byProduct = [];

        foreach ($rows as $row) {
            if (($row['action'] ?? null) === 'restore') {
                $byProduct[(int) $row['product_id']][] = $row;
            }
        }

        foreach ($byProduct as $productId => $productRows) {
            $product = Product::query()->where('company_id', $company->getKey())->find($productId);

            if (! $product instanceof Product) {
                $result['skipped'] += count($productRows);

                continue;
            }

            $gallery = array_values((array) ($product->gallery_images ?? []));
            $productChanged = false;

            foreach ($productRows as $row) {
                try {
                    $before = $this->currentPath($product, $gallery, $row);

                    if ($before === null || $before !== $row['current'] || $this->state($company, $before) !== 'missing') {
                        $result['skipped']++;

                        continue;
                    }

                    $path = $this->copyPicture($company, (string) $row['area'], $uploadsDir, (string) $row['source']);

                    if ($row['slot'] === 'image') {
                        $product->image = $path;
                        $productChanged = true;
                    } elseif (str_starts_with((string) $row['slot'], 'gallery:')) {
                        $gallery[(int) $row['index']] = $path;
                        $productChanged = true;
                    } else {
                        $variant = ProductVariant::query()->where('product_id', $product->getKey())->find($row['variant_id']);
                        $images = array_values((array) ($variant?->images ?? []));

                        if (! $variant instanceof ProductVariant || ($images[0] ?? null) !== $before) {
                            $result['skipped']++;

                            continue;
                        }

                        $images[0] = $path;
                        $variant->images = $images;
                        $variant->save();
                    }

                    $result['restored']++;
                    $result['changes'][] = [
                        'product_id' => (int) $product->getKey(),
                        'sku' => (string) $product->sku,
                        'slot' => $row['slot'],
                        'before' => $before,
                        'after' => $path,
                    ];
                } catch (Throwable $exception) {
                    $result['failed'][] = [
                        'product_id' => (int) $product->getKey(),
                        'sku' => (string) $product->sku,
                        'slot' => $row['slot'],
                        'error' => $exception->getMessage(),
                    ];
                }
            }

            if ($productChanged) {
                $product->gallery_images = $gallery !== [] ? $gallery : $product->gallery_images;
                $product->save();
            }
        }

        return $result;
    }

    /**
     * Every picture a product points at that the importer could have made:
     * main picture, gallery, and the first picture of each variant.
     *
     * @return list<array{slot: string, path: string, area: string, index: ?int, variant_id: ?int}>
     */
    protected function slotsOf(Product $product): array
    {
        $slots = [];

        if (filled($product->image)) {
            $slots[] = ['slot' => 'image', 'path' => (string) $product->image, 'area' => 'products', 'index' => null, 'variant_id' => null];
        }

        foreach (array_values((array) ($product->gallery_images ?? [])) as $index => $path) {
            if (filled($path)) {
                $slots[] = ['slot' => 'gallery:'.$index, 'path' => (string) $path, 'area' => 'products/gallery', 'index' => $index, 'variant_id' => null];
            }
        }

        foreach ($product->variants as $variant) {
            $first = array_values((array) ($variant->images ?? []))[0] ?? null;

            if (filled($first)) {
                $slots[] = ['slot' => 'variant:'.$variant->getKey(), 'path' => (string) $first, 'area' => 'products/variants', 'index' => 0, 'variant_id' => (int) $variant->getKey()];
            }
        }

        return $slots;
    }

    /**
     * The backup's file (path inside uploads) this picture should be, or why none.
     *
     * @param  array{id: int, slug: string, sku: string, title: string, images: list<string>, variations: list<array{id: int, sku: string, image: ?string}>}  $woo
     * @param  array{slot: string, path: string, area: string, index: ?int, variant_id: ?int}  $slot
     * @return array{0: ?string, 1: string}
     */
    protected function wantedPicture(Product $product, array $woo, array $slot): array
    {
        if ($slot['slot'] === 'image') {
            $source = $woo['images'][0] ?? null;

            return [$source, $source === null ? 'no-image-in-backup' : ''];
        }

        if (str_starts_with($slot['slot'], 'gallery:')) {
            if (count((array) ($product->gallery_images ?? [])) !== max(0, count($woo['images']) - 1)) {
                return [null, 'gallery-count-differs'];
            }

            $source = $woo['images'][(int) $slot['index'] + 1] ?? null;

            return [$source, $source === null ? 'no-image-in-backup' : ''];
        }

        $variant = $product->variants->firstWhere('id', $slot['variant_id']);
        $variantSku = trim((string) $variant?->sku);

        if ($variantSku === '') {
            return [null, 'variant-no-sku'];
        }

        foreach ($woo['variations'] as $variation) {
            if (strcasecmp($variation['sku'], $variantSku) === 0) {
                return [$variation['image'], $variation['image'] === null ? 'no-image-in-backup' : ''];
            }
        }

        return [null, 'variant-no-match'];
    }

    /**
     * @param  list<mixed>  $gallery
     * @param  array<string, mixed>  $row
     */
    protected function currentPath(Product $product, array $gallery, array $row): ?string
    {
        if ($row['slot'] === 'image') {
            return filled($product->image) ? (string) $product->image : null;
        }

        if (str_starts_with((string) $row['slot'], 'gallery:')) {
            $value = $gallery[(int) $row['index']] ?? null;

            return filled($value) ? (string) $value : null;
        }

        $variant = ProductVariant::query()->where('product_id', $product->getKey())->find($row['variant_id']);
        $first = array_values((array) ($variant?->images ?? []))[0] ?? null;

        return filled($first) ? (string) $first : null;
    }

    /** 'external' (a web address), 'present', 'missing' or 'invalid' (a path this company may not read). */
    protected function state(Company $company, string $path): string
    {
        $path = trim($path);

        if (preg_match('#^https?://#i', $path) === 1) {
            return 'external';
        }

        try {
            return $this->storage->locatePublic($path, $company) === null ? 'missing' : 'present';
        } catch (InvalidArgumentException) {
            return 'invalid';
        }
    }

    /** The path inside the uploads folder of the first existing candidate, or null. */
    protected function findUpload(string $uploadsDir, string $relative): ?string
    {
        // WordPress keeps a large photo as "name-scaled.jpg" and the original as "name.jpg".
        foreach (array_unique([$relative, (string) preg_replace('/-scaled(\.[A-Za-z0-9]+)$/', '$1', $relative)]) as $candidate) {
            if ($this->uploadFile($uploadsDir, $candidate) !== null) {
                return $candidate;
            }
        }

        return null;
    }

    protected function isSafeRelativePath(string $relative): bool
    {
        return $relative !== ''
            && ! str_starts_with($relative, '/')
            && ! str_contains($relative, '\\')
            && ! str_contains($relative, "\0")
            && ! in_array('..', explode('/', $relative), true);
    }

    /** The absolute file inside the uploads folder, never anything outside it. */
    protected function uploadFile(string $uploadsDir, string $relative): ?string
    {
        if (! $this->isSafeRelativePath($relative)) {
            return null;
        }

        $base = realpath($uploadsDir);

        if ($base === false) {
            return null;
        }

        $full = realpath($base.'/'.$relative);

        if ($full === false || ! str_starts_with($full, $base.DIRECTORY_SEPARATOR) || ! is_file($full)) {
            return null;
        }

        return $full;
    }

    protected function copyPicture(Company $company, string $area, string $uploadsDir, string $source): string
    {
        $full = $this->uploadFile($uploadsDir, $source);

        if ($full === null) {
            throw new RuntimeException("The picture [{$source}] is not in the uploads folder.");
        }

        $extension = strtolower(pathinfo($full, PATHINFO_EXTENSION));

        if (! in_array($extension, self::PICTURE_TYPES, true)) {
            throw new RuntimeException("The picture [{$source}] is not a picture type the shop stores.");
        }

        $bytes = file_get_contents($full);

        if ($bytes === false || $bytes === '') {
            throw new RuntimeException("The picture [{$source}] could not be read.");
        }

        // Camera-size JPEG/PNG become the same compressed WebP every admin upload becomes;
        // GIF and WebP are kept as they are (they may be animated).
        if (in_array($extension, ['jpg', 'jpeg', 'png'], true)) {
            try {
                $bytes = $this->optimizer->optimizeBytes($bytes);
                $extension = 'webp';
            } catch (Throwable) {
                // Not decodable here: keep the original bytes.
            }
        }

        return $this->storage->putPublic(
            $company,
            $area,
            self::IMPORTED_PREFIX.Str::random(20).'.'.$extension,
            $bytes,
        );
    }
}
