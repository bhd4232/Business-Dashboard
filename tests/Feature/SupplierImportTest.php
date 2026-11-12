<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard;
use App\Filament\Resources\Products\Pages\ViewProduct;
use App\Filament\Resources\Products\RelationManagers\ProductVideosRelationManager;
use App\Filament\Resources\SupplierImports\SupplierImportResource;
use App\Http\Controllers\Api\V1\SupplierImportPairController;
use App\Jobs\ImportSupplierMediaJob;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductVideo;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\SupplierImport;
use App\Models\SupplierImportToken;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CompanyContext;
use App\Services\PurchaseWorkflowService;
use App\Services\SupplierImportService;
use App\Support\CompanyMedia;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_a_capture_outside_alibaba_or_1688_is_refused(): void
    {
        $pairing = SupplierImportToken::issuePairingCode($this->company);
        $token = $this->postJson('/api/v1/purchase-import/pair', ['code' => $pairing['code']])->json('data.token');

        $this->withToken($token)->postJson('/api/v1/purchase-import/items', [
            'source' => 'alibaba',
            'source_url' => 'https://example.com/product',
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

    public function test_the_admin_dashboard_has_the_extension_download_button(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);

        $this->actingAs($admin)
            ->withSession(['current_company_id' => $this->company->getKey()])
            ->get(Dashboard::getUrl())
            ->assertOk()
            ->assertSee('Download extension');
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
}
