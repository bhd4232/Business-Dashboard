<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\CompanyContext;
use App\Services\WooCommerceImageRepairService;
use App\Support\WordPressBackup\WooBackupCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/**
 * Pictures the WooCommerce import saved and the server lost, put back from the
 * old site's WordPress backup (database dump + wp-content/uploads).
 */
class WooCommerceImageRepairTest extends TestCase
{
    use RefreshDatabase;

    private string $work;

    protected function setUp(): void
    {
        parent::setUp();

        $this->work = sys_get_temp_dir().'/woo-image-repair-'.bin2hex(random_bytes(6));
        mkdir($this->work.'/uploads/2024', 0777, true);
        Storage::fake('public');
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->work);

        parent::tearDown();
    }

    public function test_the_catalog_reads_products_pictures_and_variations_from_the_dump(): void
    {
        $this->backup();

        $catalog = WooBackupCatalog::fromDump($this->work.'/dump.sql');
        $bySku = collect($catalog->products())->keyBy('sku');

        // The trashed product is not in the list; main picture first, then the gallery.
        $this->assertFalse($bySku->has('TRASH-1'));
        $this->assertSame(['2024/01/fan-main.jpg', '2024/01/fan-g1.png', '2024/01/fan-g2-scaled.jpg'], $bySku['FAN-1']['images']);
        $this->assertSame('It\'s a "fan" (v2), ok; done', $bySku['FAN-1']['title']);

        // No SKU: found by its slug.
        $this->assertSame('slug-fan', $catalog->match('', 'slug-fan')['slug']);
        $this->assertSame('FAN-1', $catalog->match('fan-1', 'whatever')['sku']);
        $this->assertNull($catalog->match('NOPE', 'nope'));

        $this->assertSame(
            ['SHIRT-R' => '2024/03/shirt-red.jpg', 'SHIRT-B' => '2024/03/shirt-blue.jpg', '' => '2024/03/shirt-x.jpg'],
            collect($bySku['SHIRT']['variations'])->pluck('image', 'sku')->all(),
        );
    }

    public function test_the_catalog_names_a_wrong_table_prefix(): void
    {
        $this->backup();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('no [shop_posts] table');

        WooBackupCatalog::fromDump($this->work.'/dump.sql', 'shop_');
    }

    public function test_dry_run_lists_what_would_change_and_saves_nothing(): void
    {
        [$company, $products] = $this->shop();
        $this->backup();
        $filesBefore = Storage::disk('public')->allFiles();

        $this->artisan('woocommerce:repair-images', $this->args($company))
            ->expectsOutputToContain('Dry run: 6 pictures would be restored')
            ->assertSuccessful();

        $this->assertSame($filesBefore, Storage::disk('public')->allFiles());
        $this->assertSame('products/woo-AAAAAAAAAAAAAAAAAAAA.jpg', $products['fan']->fresh()->image);
        $this->assertSame([], Storage::disk('local')->files('image-repair'));
    }

    public function test_apply_restores_only_missing_importer_pictures_that_the_backup_can_prove(): void
    {
        [$company, $products, $other] = $this->shop();
        $this->backup();
        $report = $this->work.'/report.json';
        $list = $this->work.'/needed.txt';

        $this->artisan('woocommerce:repair-images', [...$this->args($company), '--apply' => true, '--allow-local' => true, '--report' => $report, '--list-files' => $list])
            ->expectsOutputToContain('Restored 6 pictures')
            ->assertSuccessful();

        $scoped = '~^companies/'.$company->storage_key.'/public/%s/woo-[A-Za-z0-9]{20}\.webp$~';

        // Main picture and gallery, found by SKU; the "-scaled" photo is read from its original file.
        $fan = $products['fan']->fresh();
        $this->assertMatchesRegularExpression(sprintf($scoped, 'products'), $fan->image);
        $this->assertCount(2, $fan->gallery_images);

        foreach ($fan->gallery_images as $path) {
            $this->assertMatchesRegularExpression(sprintf($scoped, 'products/gallery'), $path);
        }

        foreach ([$fan->image, ...$fan->gallery_images] as $path) {
            Storage::disk('public')->assertExists($path);
            $this->assertNotSame('', Storage::disk('public')->get($path));
        }

        // Found by slug when the ERP SKU differs.
        $this->assertMatchesRegularExpression(sprintf($scoped, 'products'), $products['byslug']->fresh()->image);

        // A variant is matched by its own SKU.
        $variants = ProductVariant::withoutGlobalScopes()->where('product_id', $products['shirt']->getKey())->get()->keyBy('sku');
        $this->assertMatchesRegularExpression(sprintf($scoped, 'products/variants'), $variants['SHIRT-R']->images[0]);

        // The main picture of a product whose gallery size differs is restored; its gallery is not guessed.
        $mismatch = $products['mismatch']->fresh();
        $this->assertMatchesRegularExpression(sprintf($scoped, 'products'), $mismatch->image);
        $this->assertSame(['products/gallery/woo-M2M2M2M2M2M2M2M2M2M2.jpg', 'products/gallery/woo-M3M3M3M3M3M3M3M3M3M3.jpg'], $mismatch->gallery_images);

        // Everything else is untouched.
        $this->assertSame($products['shirt']->image, $products['shirt']->fresh()->image, 'a picture that loads');
        $this->assertSame('products/variants/woo-BBBBBBBBBBBBBBBBBBBB.jpg', $variants['SHIRT-B']->images[0], 'the backup has no file');
        $this->assertSame('products/variants/woo-XXXXXXXXXXXXXXXXXXXX.jpg', ProductVariant::withoutGlobalScopes()->where('product_id', $products['shirt']->getKey())->whereNull('sku')->first()->images[0], 'no variant SKU');
        $this->assertSame('products/9f3e-handmade.webp', $products['hand']->fresh()->image, 'uploaded by hand');
        $this->assertSame('products/woo-GGGGGGGGGGGGGGGGGGGG.jpg', $products['ghost']->fresh()->image);
        $this->assertSame('products/woo-ZZZZZZZZZZZZZZZZZZZZ.jpg', $products['erponly']->fresh()->image, 'not in the backup');
        $this->assertSame('products/woo-EEEEEEEEEEEEEEEEEEEE.jpg', $products['escape']->fresh()->image, 'path outside uploads');
        $this->assertSame('products/woo-OOOOOOOOOOOOOOOOOOOO.jpg', $products['trashed']->fresh()->image, 'trashed on the old site');
        $this->assertSame('https://cdn.example.test/a.jpg', $products['external']->fresh()->image);
        $this->assertSame('products/woo-TTTTTTTTTTTTTTTTTTTT.jpg', $other->fresh()->image, 'another company');

        // Why each picture was kept is in the report; the needed-files list never names a path outside uploads.
        $rows = collect(json_decode((string) file_get_contents($report), true)['rows'])->groupBy('sku');
        $this->assertSame('not-from-import', $rows['HAND-1'][0]['reason']);
        $this->assertSame('no-match', $rows['ERP-ONLY'][0]['reason']);
        $this->assertSame('file-not-in-backup', $rows['GHOST-1'][0]['reason']);
        $this->assertSame('unsafe-path', $rows['ESC-1'][0]['reason']);
        $this->assertSame('gallery-count-differs', $rows['MISMATCH']->firstWhere('slot', 'gallery:0')['reason']);
        $this->assertSame('variant-no-sku', $rows['SHIRT']->firstWhere('reason', 'variant-no-sku')['reason']);

        $needed = array_filter(explode("\n", (string) file_get_contents($list)));
        $this->assertContains('2024/04/ghost.jpg', $needed);
        $this->assertContains('2024/03/shirt-blue.jpg', $needed);
        $this->assertNotContains('../outside.jpg', $needed);

        // The old paths and the new ones are kept for undo.
        $files = Storage::disk('local')->files('image-repair');
        $this->assertCount(2, $files);
        $before = collect($files)->first(fn (string $file): bool => ! str_ends_with($file, '-result.json'));
        $this->assertSame('products/woo-AAAAAAAAAAAAAAAAAAAA.jpg', collect(json_decode(Storage::disk('local')->get($before), true))->firstWhere('slot', 'image')['path_before']);
    }

    public function test_running_it_twice_changes_nothing_the_second_time(): void
    {
        [$company] = $this->shop();
        $this->backup();
        $args = [...$this->args($company), '--apply' => true, '--allow-local' => true];

        $this->artisan('woocommerce:repair-images', $args)->assertSuccessful();
        $filesAfterFirst = Storage::disk('public')->allFiles();

        $this->artisan('woocommerce:repair-images', $args)
            ->expectsOutputToContain('Nothing to restore')
            ->assertSuccessful();

        $this->assertSame($filesAfterFirst, Storage::disk('public')->allFiles());
    }

    public function test_apply_refuses_to_write_to_the_local_disk_unless_allowed(): void
    {
        [$company, $products] = $this->shop();
        $this->backup();

        $this->artisan('woocommerce:repair-images', [...$this->args($company), '--apply' => true])
            ->expectsOutputToContain('R2 is not active')
            ->assertFailed();

        $this->assertSame('products/woo-AAAAAAAAAAAAAAAAAAAA.jpg', $products['fan']->fresh()->image);
    }

    public function test_only_the_given_skus_are_repaired(): void
    {
        [$company, $products] = $this->shop();
        $this->backup();

        $this->artisan('woocommerce:repair-images', [...$this->args($company), '--apply' => true, '--allow-local' => true, '--sku' => ['WOO-RANDOM']])
            ->expectsOutputToContain('Restored 1 pictures')
            ->assertSuccessful();

        $this->assertSame('products/woo-AAAAAAAAAAAAAAAAAAAA.jpg', $products['fan']->fresh()->image);
        $this->assertStringStartsWith('companies/', $products['byslug']->fresh()->image);
    }

    public function test_a_picture_changed_since_the_check_is_left_alone(): void
    {
        [$company, $products] = $this->shop();
        $this->backup();

        $service = app(WooCommerceImageRepairService::class);
        $plan = $service->plan($company, WooBackupCatalog::fromDump($this->work.'/dump.sql'), $this->work.'/uploads');

        // The team replaces the picture after the check and before the write.
        $products['byslug']->forceFill(['image' => 'products/team-new-photo.webp'])->save();

        $result = $service->apply($company, $plan['rows'], $this->work.'/uploads');

        $this->assertSame(5, $result['restored']);
        $this->assertSame(1, $result['skipped']);
        $this->assertSame('products/team-new-photo.webp', $products['byslug']->fresh()->image);
    }

    public function test_apply_never_reads_a_file_outside_the_uploads_folder_even_from_a_hand_made_row(): void
    {
        [$company, $products] = $this->shop();
        $this->backup();
        $filesBefore = Storage::disk('public')->allFiles();

        $result = app(WooCommerceImageRepairService::class)->apply($company, [[
            'product_id' => $products['escape']->getKey(),
            'sku' => 'ESC-1',
            'slot' => 'image',
            'variant_id' => null,
            'index' => null,
            'area' => 'products',
            'current' => 'products/woo-EEEEEEEEEEEEEEEEEEEE.jpg',
            'action' => 'restore',
            'reason' => 'missing-file',
            'source' => '../outside.jpg',
        ]], $this->work.'/uploads');

        $this->assertSame(0, $result['restored']);
        $this->assertCount(1, $result['failed']);
        $this->assertStringContainsString('is not in the uploads folder', $result['failed'][0]['error']);
        $this->assertSame('products/woo-EEEEEEEEEEEEEEEEEEEE.jpg', $products['escape']->fresh()->image);
        $this->assertSame($filesBefore, Storage::disk('public')->allFiles());
    }

    public function test_missing_arguments_and_unknown_company_fail_clearly(): void
    {
        [$company] = $this->shop();

        $this->artisan('woocommerce:repair-images', ['company' => 'no-such-shop'])
            ->expectsOutputToContain("Company 'no-such-shop' not found")
            ->assertFailed();

        $this->artisan('woocommerce:repair-images', ['company' => $company->slug])
            ->expectsOutputToContain('Both --sql')
            ->assertFailed();

        $this->artisan('woocommerce:repair-images', ['company' => $company->slug, '--sql' => $this->work.'/none.sql', '--uploads' => $this->work.'/nope'])
            ->expectsOutputToContain('does not exist')
            ->assertFailed();
    }

    /** @return array<string, mixed> */
    private function args(Company $company): array
    {
        return ['company' => $company->slug, '--sql' => $this->work.'/dump.sql', '--uploads' => $this->work.'/uploads'];
    }

    /** @return array{0: Company, 1: array<string, Product>, 2: Product} */
    private function shop(): array
    {
        $company = $this->company('repair-shop', 'REP');
        $present = 'companies/'.$company->storage_key.'/public/products/woo-PRESENTPRESENTPRES.webp';
        Storage::disk('public')->put($present, 'still here');

        $products = [
            'fan' => $this->product($company, 'FAN-1', 'solar-fan', 'products/woo-AAAAAAAAAAAAAAAAAAAA.jpg', [
                'products/gallery/woo-BBBBBBBBBBBBBBBBBBBB.jpg',
                'products/gallery/woo-CCCCCCCCCCCCCCCCCCCC.png',
            ]),
            // The ERP SKU differs from the old site's (it had none), so it is matched by slug.
            'byslug' => $this->product($company, 'WOO-RANDOM', 'slug-fan', 'products/woo-DDDDDDDDDDDDDDDDDDDD.webp'),
            'shirt' => $this->product($company, 'SHIRT', 'shirt', $present),
            'hand' => $this->product($company, 'HAND-1', 'handmade', 'products/9f3e-handmade.webp'),
            'ghost' => $this->product($company, 'GHOST-1', 'ghost', 'products/woo-GGGGGGGGGGGGGGGGGGGG.jpg'),
            'erponly' => $this->product($company, 'ERP-ONLY', 'erp-only', 'products/woo-ZZZZZZZZZZZZZZZZZZZZ.jpg'),
            'mismatch' => $this->product($company, 'MISMATCH', 'mismatch', 'products/woo-MMMMMMMMMMMMMMMMMMMM.jpg', [
                'products/gallery/woo-M2M2M2M2M2M2M2M2M2M2.jpg',
                'products/gallery/woo-M3M3M3M3M3M3M3M3M3M3.jpg',
            ]),
            'escape' => $this->product($company, 'ESC-1', 'escape', 'products/woo-EEEEEEEEEEEEEEEEEEEE.jpg'),
            'trashed' => $this->product($company, 'TRASH-1', 'old', 'products/woo-OOOOOOOOOOOOOOOOOOOO.jpg'),
            'external' => $this->product($company, 'EXT-1', 'ext', 'https://cdn.example.test/a.jpg'),
        ];

        foreach ([
            ['SHIRT-R', 'products/variants/woo-RRRRRRRRRRRRRRRRRRRR.jpg'],
            ['SHIRT-B', 'products/variants/woo-BBBBBBBBBBBBBBBBBBBB.jpg'],
            [null, 'products/variants/woo-XXXXXXXXXXXXXXXXXXXX.jpg'],
        ] as $index => [$sku, $path]) {
            ProductVariant::withoutGlobalScopes()->create([
                'company_id' => $company->getKey(),
                'product_id' => $products['shirt']->getKey(),
                'sku' => $sku,
                'options' => ['Size' => 'Option '.$index],
                'sale_price' => 100,
                'stock' => 0,
                'images' => [$path],
                'is_active' => true,
                'sort_order' => $index,
            ]);
        }

        // A second company with the same SKU and a lost picture must never be touched.
        $otherCompany = $this->company('other-shop', 'OTH');
        $other = $this->product($otherCompany, 'FAN-1', 'solar-fan', 'products/woo-TTTTTTTTTTTTTTTTTTTT.jpg');

        return [$company, $products, $other];
    }

    private function company(string $slug, string $prefix): Company
    {
        return Company::query()->create([
            'name' => 'Shop '.$slug,
            'slug' => $slug,
            'invoice_prefix' => $prefix,
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
    }

    /** @param  list<string>  $gallery */
    private function product(Company $company, string $sku, string $slug, string $image, array $gallery = []): Product
    {
        app(CompanyContext::class)->clear();

        return Product::withoutGlobalScopes()->create([
            'company_id' => $company->getKey(),
            'name' => 'Product '.$sku,
            'slug' => $slug,
            'sku' => $sku,
            'unit' => 'pcs',
            'price' => 100,
            'sale_price' => 100,
            'cost_price' => 0,
            'stock' => 0,
            'reorder_level' => 0,
            'vat_rate' => 0,
            'image' => $image,
            'gallery_images' => $gallery ?: null,
        ]);
    }

    /** Writes the old site's database dump and its uploads folder. */
    private function backup(): void
    {
        $posts = [
            [10, 'It\'s a "fan" (v2), ok; done', 'solar-fan', 'product', 0, 'publish'],
            [20, 'Slug Fan', 'slug-fan', 'product', 0, 'publish'],
            [30, 'Shirt', 'shirt', 'product', 0, 'publish'],
            [31, 'Shirt red', 'shirt-red', 'product_variation', 30, 'publish'],
            [32, 'Shirt blue', 'shirt-blue', 'product_variation', 30, 'publish'],
            [33, 'Shirt x', 'shirt-x', 'product_variation', 30, 'publish'],
            [40, 'Ghost', 'ghost', 'product', 0, 'publish'],
            [50, 'Mismatch', 'mismatch', 'product', 0, 'publish'],
            [60, 'Escape', 'escape', 'product', 0, 'publish'],
            [70, 'Old', 'old', 'product', 0, 'trash'],
        ];

        $attachments = [
            101 => '2024/01/fan-main.jpg', 102 => '2024/01/fan-g1.png', 103 => '2024/01/fan-g2-scaled.jpg',
            201 => '2024/02/slug.jpg', 301 => '2024/03/shirt.jpg', 311 => '2024/03/shirt-red.jpg',
            321 => '2024/03/shirt-blue.jpg', 331 => '2024/03/shirt-x.jpg', 401 => '2024/04/ghost.jpg',
            501 => '2024/05/mm.jpg', 502 => '2024/05/mm-g.jpg', 601 => '../outside.jpg', 701 => '2024/07/old.jpg',
        ];

        $postRows = array_map(fn (array $post): string => $this->sqlRow([
            $post[0], 1, '2024-01-01 00:00:00', '2024-01-01 00:00:00', 'Long <b>description</b>, with (brackets) and \'quotes\'.', $post[1],
            '', $post[5], 'open', 'closed', '', $post[2], '', '', '2024-01-01 00:00:00', '2024-01-01 00:00:00', '', $post[4],
            'https://old.example.test/?p='.$post[0], 0, $post[3], '', 0,
        ]), $posts);

        foreach ($attachments as $id => $file) {
            $postRows[] = $this->sqlRow([
                $id, 1, '2024-01-01 00:00:00', '2024-01-01 00:00:00', '', basename($file), '', 'inherit', 'open', 'closed', '',
                basename($file), '', '', '2024-01-01 00:00:00', '2024-01-01 00:00:00', '', 0, 'https://old.example.test/'.$file, 0, 'attachment', 'image/jpeg', 0,
            ]);
        }

        $meta = [
            [10, '_sku', 'FAN-1'], [10, '_thumbnail_id', '101'], [10, '_product_image_gallery', '102,103'],
            [20, '_thumbnail_id', '201'],
            [30, '_sku', 'SHIRT'], [30, '_thumbnail_id', '301'],
            [31, '_sku', 'SHIRT-R'], [31, '_thumbnail_id', '311'],
            [32, '_sku', 'SHIRT-B'], [32, '_thumbnail_id', '321'],
            [33, '_thumbnail_id', '331'],
            [40, '_sku', 'GHOST-1'], [40, '_thumbnail_id', '401'],
            [50, '_sku', 'MISMATCH'], [50, '_thumbnail_id', '501'], [50, '_product_image_gallery', '502'],
            [60, '_sku', 'ESC-1'], [60, '_thumbnail_id', '601'],
            [70, '_sku', 'TRASH-1'], [70, '_thumbnail_id', '701'],
            [10, '_price', '100'], [10, '_edit_lock', '1:1'],
        ];

        foreach ($attachments as $id => $file) {
            $meta[] = [$id, '_wp_attached_file', $file];
            $meta[] = [$id, '_wp_attachment_metadata', 'a:1:{s:5:"width";i:40;}'];
        }

        $metaRows = [];

        foreach ($meta as $index => [$postId, $key, $value]) {
            $metaRows[] = $this->sqlRow([$index + 1, $postId, $key, $value]);
        }

        file_put_contents($this->work.'/dump.sql', implode("\n", [
            '-- WordPress backup',
            "INSERT INTO `wp_options` VALUES (1,'siteurl','https://old.example.test','yes');",
            'INSERT INTO `wp_posts` VALUES '.implode(',', $postRows).';',
            "INSERT INTO `wp_postmeta` VALUES\n".implode(",\n", $metaRows).';',
            '',
        ]));

        foreach ([
            '2024/01/fan-main.jpg', '2024/01/fan-g1.png', '2024/01/fan-g2.jpg', '2024/02/slug.jpg', '2024/03/shirt.jpg',
            '2024/03/shirt-red.jpg', '2024/03/shirt-x.jpg', '2024/05/mm.jpg', '2024/05/mm-g.jpg', '2024/07/old.jpg',
        ] as $file) {
            @mkdir(dirname($this->work.'/uploads/'.$file), 0777, true);
            file_put_contents($this->work.'/uploads/'.$file, str_ends_with($file, '.png') ? $this->picture('png') : $this->picture('jpeg'));
        }

        // A file next to the uploads folder, which a path with ".." would reach.
        file_put_contents($this->work.'/outside.jpg', $this->picture('jpeg'));
    }

    /** @param  list<int|string|null>  $values */
    private function sqlRow(array $values): string
    {
        return '('.implode(',', array_map(
            fn ($value): string => $value === null ? 'NULL' : (is_int($value) ? (string) $value : "'".str_replace(['\\', "'", "\n"], ['\\\\', "\\'", '\\n'], $value)."'"),
            $values,
        )).')';
    }

    private function picture(string $type): string
    {
        $image = imagecreatetruecolor(40, 30);
        imagefill($image, 0, 0, imagecolorallocate($image, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
        ob_start();
        $type === 'png' ? imagepng($image) : imagejpeg($image);

        return (string) ob_get_clean();
    }

    private function removeDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory.'/'.$entry;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }

        rmdir($directory);
    }
}
