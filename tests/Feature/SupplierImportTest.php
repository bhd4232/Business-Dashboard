<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard;
use App\Filament\Resources\Products\Pages\ViewProduct;
use App\Filament\Resources\Products\RelationManagers\ProductVideosRelationManager;
use App\Filament\Resources\SupplierImports\Pages\ListSupplierImports;
use App\Filament\Resources\SupplierImports\SupplierImportResource;
use App\Http\Controllers\Api\V1\SupplierImportPairController;
use App\Jobs\ImportSupplierMediaJob;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductVideo;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\SupplierImport;
use App\Models\SupplierImportMedia;
use App\Models\SupplierImportToken;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CompanyContext;
use App\Services\PurchaseWorkflowService;
use App\Services\SupplierImportService;
use App\Support\CompanyMedia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class SupplierImportTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Supplier $supplier;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Import Co',
            'slug' => 'import-co-'.Str::random(5),
            'invoice_prefix' => 'IMP',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);
        $this->supplier = Supplier::query()->create(['name' => 'Shenzhen Source']);
        $this->warehouse = Warehouse::query()->where('company_id', $this->company->getKey())->sole();
        Queue::fake();
    }

    public function test_the_extension_pairs_with_a_one_time_code_and_posts_a_capture(): void
    {
        $pairing = SupplierImportToken::issuePairingCode($this->company);

        $pair = $this->postJson('/api/v1/purchase-import/pair', [
            'code' => $pairing['code'],
            'label' => 'Chrome test',
        ])->assertOk()->json('data.token');

        $this->assertNotEmpty($pair);
        $this->assertDatabaseHas('supplier_import_tokens', [
            'company_id' => $this->company->getKey(),
            'label' => 'Chrome test',
        ]);

        $this->withToken($pair)->postJson('/api/v1/purchase-import/items', [
            'source' => 'alibaba',
            'source_url' => 'https://www.alibaba.com/product-detail/example_123.html',
            'title' => 'Wireless Earbuds',
            'items' => [[
                'title' => 'Wireless Earbuds',
                'price' => 8.5,
                'currency' => 'USD',
                'moq' => 20,
                'description' => 'Bluetooth earbuds with charging case.',
                'images' => ['https://cbu01.alicdn.com/img/example.jpg'],
                'videos' => [],
                'variants' => [],
            ]],
        ])->assertCreated();

        $this->assertDatabaseHas('supplier_imports', [
            'company_id' => $this->company->getKey(),
            'source' => 'alibaba',
            'status' => SupplierImport::STATUS_PENDING,
        ]);
    }

    public function test_a_capture_cannot_be_posted_without_a_valid_token(): void
    {
        $this->postJson('/api/v1/purchase-import/items', [
            'source' => '1688',
            'source_url' => 'https://detail.1688.com/offer/123.html',
            'items' => [['title' => 'Item']],
        ])->assertUnauthorized();
    }

    public function test_the_extension_can_upload_media_and_attach_it_to_the_capture(): void
    {
        Storage::fake('local');

        $pairing = SupplierImportToken::issuePairingCode($this->company);
        $token = $this->postJson('/api/v1/purchase-import/pair', ['code' => $pairing['code']])->json('data.token');

        $upload = $this->withToken($token)
            ->post('/api/v1/purchase-import/media', [
                'kind' => 'image',
                'original_url' => 'https://cbu01.alicdn.com/img/example.jpg',
                'file' => UploadedFile::fake()->image('example.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('data.id');

        $this->assertDatabaseHas('supplier_import_media', [
            'id' => $upload,
            'company_id' => $this->company->getKey(),
            'kind' => 'image',
        ]);

        $this->withToken($token)->postJson('/api/v1/purchase-import/items', [
            'source' => 'alibaba',
            'source_url' => 'https://www.alibaba.com/product-detail/example_123.html',
            'items' => [[
                'title' => 'Uploaded Earbuds',
                'images' => ['https://cbu01.alicdn.com/img/example.jpg'],
                'uploaded_images' => [$upload],
            ]],
        ])->assertCreated();

        $import = SupplierImport::query()->latest('id')->sole();

        $this->assertSame([$upload], $import->payload['items'][0]['uploaded_images']);
        $this->assertSame($import->getKey(), SupplierImportMedia::query()->findOrFail($upload)->supplier_import_id);
    }

    public function test_media_upload_requires_a_paired_token(): void
    {
        $this->post('/api/v1/purchase-import/media', [
            'kind' => 'image',
            'file' => UploadedFile::fake()->image('example.jpg'),
        ], ['Accept' => 'application/json'])->assertUnauthorized();
    }

    public function test_discarding_a_capture_removes_its_private_uploads(): void
    {
        Storage::fake('local');

        $import = $this->capture();
        $media = SupplierImportMedia::query()->create([
            'company_id' => $this->company->getKey(),
            'supplier_import_id' => $import->getKey(),
            'kind' => SupplierImportMedia::KIND_IMAGE,
            'path' => 'supplier-import/discarded.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 10,
        ]);
        Storage::disk('local')->put($media->path, 'image-bytes');

        app(SupplierImportService::class)->discard($import);

        $this->assertSame(SupplierImport::STATUS_DISCARDED, $import->fresh()->status);
        $this->assertDatabaseMissing('supplier_import_media', ['id' => $media->getKey()]);
        $this->assertFalse(Storage::disk('local')->exists($media->path));
    }

    public function test_a_capture_outside_the_configured_marketplaces_is_refused(): void
    {
        $pairing = SupplierImportToken::issuePairingCode($this->company);
        $token = $this->postJson('/api/v1/purchase-import/pair', ['code' => $pairing['code']])->json('data.token');

        $this->withToken($token)->postJson('/api/v1/purchase-import/items', [
            'source' => 'alibaba',
            'source_url' => 'https://example.com/product',
            'items' => [['title' => 'Item']],
        ])->assertUnprocessable();
    }

    public function test_an_amazon_capture_is_accepted(): void
    {
        $pairing = SupplierImportToken::issuePairingCode($this->company);
        $token = $this->postJson('/api/v1/purchase-import/pair', ['code' => $pairing['code']])->json('data.token');

        $this->withToken($token)->postJson('/api/v1/purchase-import/items', [
            'source' => 'amazon',
            'source_url' => 'https://www.amazon.com/dp/B0TEST1234',
            'title' => 'Amazon Earbuds',
            'items' => [[
                'title' => 'Amazon Earbuds',
                'price' => 19.99,
                'currency' => 'USD',
                'moq' => 1,
                'images' => ['https://m.media-amazon.com/images/I/example.jpg'],
                'videos' => [],
                'variants' => [],
            ]],
        ])->assertCreated();

        $this->assertDatabaseHas('supplier_imports', [
            'company_id' => $this->company->getKey(),
            'source' => 'amazon',
            'status' => SupplierImport::STATUS_PENDING,
        ]);
    }

    public function test_an_amazon_lookalike_domain_is_refused(): void
    {
        $pairing = SupplierImportToken::issuePairingCode($this->company);
        $token = $this->postJson('/api/v1/purchase-import/pair', ['code' => $pairing['code']])->json('data.token');

        $this->withToken($token)->postJson('/api/v1/purchase-import/items', [
            'source' => 'amazon',
            'source_url' => 'https://amazon.com.evil.example/dp/B0TEST1234',
            'items' => [['title' => 'Item']],
        ])->assertUnprocessable();
    }

    public function test_importing_creates_an_upcoming_product_and_a_draft_purchase(): void
    {
        $import = $this->capture();

        $purchase = app(SupplierImportService::class)->import($import, [
            'product_name' => 'Imported Earbuds',
            'cost_price' => 8.5,
            'sale_price' => 18,
            'quantity' => 20,
            'preorder_advance_percent' => 50,
            'supplier_id' => $this->supplier->getKey(),
            'warehouse_id' => $this->warehouse->getKey(),
        ]);

        $product = Product::query()->where('name', 'Imported Earbuds')->sole();

        $this->assertSame(Product::STATUS_COMING_SOON, $product->status);
        $this->assertTrue($product->is_preorder);
        $this->assertSame(50, $product->preorder_advance_percent);
        $this->assertSame(18.0, (float) $product->sale_price);
        $this->assertSame(8.5, (float) $product->cost_price);
        $this->assertSame($purchase->getKey(), $product->awaiting_purchase_id);
        $this->assertSame('https://www.alibaba.com/product-detail/example_123.html', $product->supplier_url);
        $this->assertSame(Purchase::STATUS_DRAFT, $purchase->status);
        $this->assertSame(20, $purchase->items()->sole()->quantity);
        $this->assertSame(SupplierImport::STATUS_IMPORTED, $import->fresh()->status);
        $this->assertSame($purchase->getKey(), $import->fresh()->purchase_id);
        Queue::assertPushed(ImportSupplierMediaJob::class);
    }

    public function test_receiving_the_imported_purchase_makes_the_product_available(): void
    {
        $import = $this->capture();
        $purchase = app(SupplierImportService::class)->import($import, [
            'product_name' => 'Arriving Earbuds',
            'cost_price' => 8.5,
            'sale_price' => 18,
            'quantity' => 20,
            'preorder_advance_percent' => 50,
            'supplier_id' => $this->supplier->getKey(),
            'warehouse_id' => $this->warehouse->getKey(),
        ]);

        $purchase->update(['status' => Purchase::STATUS_WAREHOUSE_UNLOADED]);
        app(PurchaseWorkflowService::class)->transition($purchase->refresh(), Purchase::STATUS_RECEIVED);

        $product = Product::query()->where('name', 'Arriving Earbuds')->sole();

        $this->assertSame(Product::STATUS_AVAILABLE, $product->status);
        $this->assertFalse($product->is_preorder);
        $this->assertNull($product->awaiting_purchase_id);
        $this->assertSame(20, (int) $product->stock);
    }

    public function test_import_creates_the_captured_variations_by_default(): void
    {
        $import = $this->variantCapture();

        app(SupplierImportService::class)->import($import, [
            'product_name' => 'Variation Earbuds',
            'cost_price' => 8.5,
            'sale_price' => 18,
            'quantity' => 20,
            'preorder_advance_percent' => 50,
            'supplier_id' => $this->supplier->getKey(),
            'warehouse_id' => $this->warehouse->getKey(),
        ]);

        $product = Product::query()->where('name', 'Variation Earbuds')->sole();

        $this->assertTrue($product->has_variants);
        $this->assertSame(['Color', 'Size'], $product->variant_attributes);
        $this->assertCount(2, $product->variants);
        $this->assertSame(['Color' => 'Red', 'Size' => 'M'], $product->variants[0]->options);
    }

    public function test_the_reviewer_can_import_a_simple_product_when_the_captured_variations_are_wrong(): void
    {
        $import = $this->variantCapture();

        app(SupplierImportService::class)->import($import, [
            'product_name' => 'Simple Earbuds',
            'cost_price' => 8.5,
            'sale_price' => 18,
            'quantity' => 20,
            'preorder_advance_percent' => 50,
            'supplier_id' => $this->supplier->getKey(),
            'warehouse_id' => $this->warehouse->getKey(),
            'use_variants' => false,
        ]);

        $product = Product::query()->where('name', 'Simple Earbuds')->sole();

        $this->assertFalse($product->has_variants);
        $this->assertSame(0, $product->variants()->count());
    }

    public function test_catalog_only_import_creates_an_inactive_product_without_a_purchase(): void
    {
        $import = $this->capture();

        $product = app(SupplierImportService::class)->importCatalog($import, [
            'product_name' => 'Catalog Earbuds',
            'cost_price' => 8.5,
            'sale_price' => 18,
        ]);

        $this->assertFalse($product->is_active);
        $this->assertFalse($product->is_preorder);
        $this->assertSame(Product::STATUS_AVAILABLE, $product->status);
        $this->assertNull($product->supplier_id);
        $this->assertNull($product->awaiting_purchase_id);
        $this->assertSame(SupplierImport::STATUS_IMPORTED, $import->fresh()->status);
        $this->assertNull($import->fresh()->purchase_id);
        $this->assertDatabaseCount('purchases', 0);
        Queue::assertPushed(ImportSupplierMediaJob::class);
    }

    public function test_the_review_popup_previews_the_captured_variations(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $import = $this->variantCapture();

        $this->actingAs($admin)
            ->withSession(['current_company_id' => $this->company->getKey()]);

        $html = Livewire::test(ListSupplierImports::class)
            ->mountTableAction('review', $import)
            ->getMountedActionModalHtml();

        $this->assertStringContainsString('Detected variations', $html);
        $this->assertStringContainsString('Color: Red', $html);
        $this->assertStringContainsString('Create the detected variations', $html);
        $this->assertStringContainsString('Create a draft purchase too', $html);
    }

    public function test_media_is_downloaded_into_the_product(): void
    {
        $product = Product::query()->create([
            'name' => 'Media Item',
            'sku' => 'MEDIA-1',
            'price' => 100,
            'sale_price' => 100,
            'stock' => 0,
        ]);

        Storage::fake(CompanyMedia::publicDiskName());
        Http::fake([
            'https://cbu01.alicdn.com/*' => Http::response('fake-image-bytes', 200, ['Content-Type' => 'image/jpeg']),
        ]);

        $job = new ImportSupplierMediaJob(
            (int) $product->getKey(),
            (int) $this->company->getKey(),
            ['https://cbu01.alicdn.com/img/one.jpg'],
            [],
        );

        app()->call([$job, 'handle']);

        $product->refresh();
        $this->assertNotNull($product->image);
        $this->assertCount(1, $product->gallery_images ?? []);
        $this->assertTrue(Storage::disk(CompanyMedia::publicDiskName())->exists($product->image));
    }

    public function test_an_extension_uploaded_image_is_used_when_the_cdn_is_blocked(): void
    {
        Storage::fake('local');
        Storage::fake(CompanyMedia::publicDiskName());

        $product = Product::query()->create([
            'name' => 'Blocked CDN Item',
            'sku' => 'BLOCKED-1',
            'price' => 100,
            'sale_price' => 100,
            'stock' => 0,
        ]);

        $media = SupplierImportMedia::query()->create([
            'company_id' => $this->company->getKey(),
            'kind' => SupplierImportMedia::KIND_IMAGE,
            'path' => 'supplier-import/blocked.jpg',
            'original_url' => 'https://cbu01.alicdn.com/img/blocked.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 17,
        ]);
        Storage::disk('local')->put($media->path, 'local-image-bytes');

        Http::fake(['*' => Http::response('', 500)]);

        $job = new ImportSupplierMediaJob(
            (int) $product->getKey(),
            (int) $this->company->getKey(),
            ['https://cbu01.alicdn.com/img/blocked.jpg'],
            [],
            [(int) $media->getKey()],
            [],
        );

        app()->call([$job, 'handle']);

        $product->refresh();
        $this->assertNotNull($product->image);
        $this->assertTrue(Storage::disk(CompanyMedia::publicDiskName())->exists($product->image));
        $this->assertDatabaseMissing('supplier_import_media', ['id' => $media->getKey()]);
        $this->assertFalse(Storage::disk('local')->exists($media->path));
    }

    public function test_an_extension_uploaded_video_is_used_when_the_cdn_is_blocked(): void
    {
        Storage::fake('local');
        Storage::fake(CompanyMedia::publicDiskName());

        $product = Product::query()->create([
            'name' => 'Blocked CDN Video',
            'sku' => 'BLOCKED-VIDEO-1',
            'price' => 100,
            'sale_price' => 100,
            'stock' => 0,
        ]);

        $media = SupplierImportMedia::query()->create([
            'company_id' => $this->company->getKey(),
            'kind' => SupplierImportMedia::KIND_VIDEO,
            'path' => 'supplier-import/blocked.mp4',
            'original_url' => 'https://cbu01.alicdn.com/video/blocked.mp4',
            'mime_type' => 'video/mp4',
            'size' => 17,
        ]);
        Storage::disk('local')->put($media->path, 'local-video-bytes');

        Http::fake(['*' => Http::response('', 500)]);

        $job = new ImportSupplierMediaJob(
            (int) $product->getKey(),
            (int) $this->company->getKey(),
            [],
            ['https://cbu01.alicdn.com/video/blocked.mp4'],
            [],
            [(int) $media->getKey()],
        );

        app()->call([$job, 'handle']);

        // An earlier step cleared the company; look again as this company (audit SEC-18).
        app(CompanyContext::class)->set($this->company);
        $video = ProductVideo::query()->where('product_id', $product->getKey())->sole();

        $this->assertTrue(Storage::disk(CompanyMedia::publicDiskName())->exists($video->path));
        $this->assertDatabaseMissing('supplier_import_media', ['id' => $media->getKey()]);
        $this->assertFalse(Storage::disk('local')->exists($media->path));
    }

    public function test_imported_videos_are_listed_on_the_product_page(): void
    {
        $product = Product::query()->create([
            'name' => 'Video Item',
            'sku' => 'VIDEO-1',
            'price' => 100,
            'sale_price' => 100,
            'stock' => 0,
        ]);

        ProductVideo::query()->create([
            'company_id' => $this->company->getKey(),
            'product_id' => $product->getKey(),
            'path' => 'company/videos/imported.mp4',
            'sort_order' => 0,
        ]);

        Livewire::test(ProductVideosRelationManager::class, [
            'ownerRecord' => $product,
            'pageClass' => ViewProduct::class,
        ])
            ->assertOk()
            ->assertSee('Videos')
            ->assertSee('imported.mp4');
    }

    public function test_the_review_page_opens_for_a_company_manager(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $manager->companies()->attach($this->company->getKey(), ['role' => 'manager', 'is_default' => true]);

        $this->actingAs($manager)
            ->withSession(['current_company_id' => $this->company->getKey()])
            ->get(SupplierImportResource::getUrl('index'))
            ->assertOk();
    }

    public function test_the_extension_zip_can_be_downloaded_from_the_admin(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);

        $response = $this->actingAs($admin)->get(route('admin.supplier-import.extension'));

        $response->assertOk();
        $this->assertStringContainsString('application/octet-stream', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('zamzam-purchase-import-extension.zip', (string) $response->headers->get('content-disposition'));
    }

    public function test_the_extension_download_is_only_offered_in_the_pairing_popup(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);

        $this->actingAs($admin)
            ->withSession(['current_company_id' => $this->company->getKey()])
            ->get(Dashboard::getUrl())
            ->assertOk()
            ->assertDontSee('Download extension');

        $this->actingAs($admin)
            ->withSession(['current_company_id' => $this->company->getKey()])
            ->get(SupplierImportResource::getUrl('index'))
            ->assertOk()
            ->assertDontSee('Download extension');

        $component = Livewire::test(ListSupplierImports::class)
            ->mountAction('pairExtension')
            ->assertActionMounted('pairExtension');

        $html = $component->getMountedActionModalHtml();

        $this->assertStringContainsString('Download extension (.zip)', $html);
        $this->assertStringContainsString(route('admin.supplier-import.extension'), $html);
    }

    private function capture(): SupplierImport
    {
        return SupplierImport::query()->create([
            'company_id' => $this->company->getKey(),
            'source' => 'alibaba',
            'source_url' => 'https://www.alibaba.com/product-detail/example_123.html',
            'title' => 'Wireless Earbuds',
            'status' => SupplierImport::STATUS_PENDING,
            'payload' => ['items' => [[
                'title' => 'Wireless Earbuds',
                'price' => 8.5,
                'currency' => 'USD',
                'moq' => 20,
                'description' => 'Bluetooth earbuds.',
                'images' => ['https://cbu01.alicdn.com/img/example.jpg'],
                'videos' => [],
                'variants' => [],
            ]]],
        ]);
    }

    public function test_pairing_pauses_after_too_many_wrong_codes_from_any_address(): void
    {
        $pairing = SupplierImportToken::issuePairingCode($this->company);
        $wrong = $pairing['code'] === '000000' ? '000001' : '000000';

        for ($i = 0; $i < SupplierImportPairController::MAX_WRONG_CODES; $i++) {
            // A new address each time, so the per-address limit never trips.
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.'.($i + 1)])
                ->postJson('/api/v1/purchase-import/pair', ['code' => $wrong])
                ->assertStatus(422);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.200'])
            ->postJson('/api/v1/purchase-import/pair', ['code' => $pairing['code']])
            ->assertStatus(429);
    }

    private function variantCapture(): SupplierImport
    {
        $import = $this->capture();
        $payload = $import->payload;
        $payload['items'][0]['variants'] = [
            ['options' => ['Color' => 'Red', 'Size' => 'M'], 'price' => 9],
            ['options' => ['Color' => 'Blue', 'Size' => 'L'], 'price' => 10],
        ];
        $import->update(['payload' => $payload]);

        return $import->refresh();
    }
}
