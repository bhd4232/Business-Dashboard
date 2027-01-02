<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Company;
use App\Models\MobileAppToken;
use App\Models\Product;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use App\Support\CompanyMedia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MobileAppProductsApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Storage::fake(CompanyMedia::publicDiskName());
    }

    public function test_inventory_staff_creates_views_edits_and_uploads_product_photo(): void
    {
        $company = $this->company('ZamZam');
        $staff = $this->staffOf($company, 'inventory_staff');
        $token = $this->tokenFor($staff);

        $category = app(CompanyContext::class)->within($company, fn (): Category => Category::query()->create([
            'company_id' => $company->id,
            'name' => 'Solar Fans',
            'slug' => 'solar-fans',
        ]));

        // Categories options
        $this->getJson('/api/v1/app/office/products/categories', $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('categories.0.id', $category->id);

        // Create product with opening stock + photo
        $created = $this->post("/api/v1/app/office/products/{$company->id}", [
            'name' => 'Table Solar Fan',
            'name_bn' => 'টেবিল সোলার ফ্যান',
            'sku' => 'TSF-01',
            'category_id' => $category->id,
            'cost_price' => 900,
            'sale_price' => 1650,
            'opening_stock' => 12,
            'reorder_level' => 5,
            'status' => Product::STATUS_AVAILABLE,
            'image' => UploadedFile::fake()->image('fan.jpg', 400, 400),
        ], [...$this->bearer($token), 'Accept' => 'application/json'])
            ->assertStatus(201)
            ->assertJsonPath('name', 'Table Solar Fan')
            ->assertJsonPath('name_bn', 'টেবিল সোলার ফ্যান')
            ->assertJsonPath('sale_price', '1650.00')
            ->assertJsonPath('stock', 12);

        $productId = (int) $created->json('id');
        $this->assertNotNull($created->json('image_url'));

        // List & search
        $this->getJson('/api/v1/app/office/products?q=TSF-01', $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('items.0.id', $productId)
            ->assertJsonPath('items.0.stock', 12);

        // Quick edit price & active status
        $this->patchJson("/api/v1/app/office/products/{$company->id}/{$productId}", [
            'sale_price' => 1800,
            'is_active' => false,
        ], $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('sale_price', '1800.00')
            ->assertJsonPath('is_active', false);

        // Replace photo
        $this->post("/api/v1/app/office/products/{$company->id}/{$productId}/image", [
            'image' => UploadedFile::fake()->image('fan-v2.png', 300, 300),
        ], [...$this->bearer($token), 'Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('id', $productId);
    }

    public function test_permissions_and_company_isolation_are_enforced(): void
    {
        $alpha = $this->company('Alpha');
        $beta = $this->company('Beta');

        $betaProduct = app(CompanyContext::class)->within($beta, fn (): Product => Product::query()->create([
            'company_id' => $beta->id,
            'name' => 'Secret Product',
            'sku' => 'SEC-1',
            'cost_price' => 100,
            'price' => 200,
            'sale_price' => 200,
            'stock' => 0,
            'unit' => 'pcs',
            'reorder_level' => 1,
            'vat_rate' => 0,
            'status' => Product::STATUS_AVAILABLE,
            'is_active' => true,
        ]));

        // Alpha inventory staff cannot see Beta product
        $alphaInv = $this->staffOf($alpha, 'inventory_staff');
        $alphaToken = $this->tokenFor($alphaInv);
        $this->getJson("/api/v1/app/office/products/{$beta->id}/{$betaProduct->id}", $this->bearer($alphaToken))->assertStatus(404);

        // Beta sales_staff has inventory.view but cannot create/update products
        $betaSales = $this->staffOf($beta, 'sales_staff');
        $salesToken = $this->tokenFor($betaSales);
        $this->getJson('/api/v1/app/office/products', $this->bearer($salesToken))->assertOk()->assertJsonPath('can_create', false);
        $this->postJson("/api/v1/app/office/products/{$beta->id}", [
            'name' => 'Blocked', 'cost_price' => 10, 'sale_price' => 20,
        ], $this->bearer($salesToken))->assertStatus(403);
        $this->patchJson("/api/v1/app/office/products/{$beta->id}/{$betaProduct->id}", [
            'sale_price' => 250,
        ], $this->bearer($salesToken))->assertStatus(403);
    }

    /** The buying price follows "Inventory: See product cost price", as the web product list and form do. */
    public function test_buying_price_is_only_shown_and_changed_with_the_cost_price_permission(): void
    {
        $company = $this->company('Gamma');
        $product = app(CompanyContext::class)->within($company, fn (): Product => Product::query()->create([
            'company_id' => $company->id,
            'name' => 'Solar Panel',
            'sku' => 'SP-1',
            'cost_price' => 700,
            'price' => 1000,
            'sale_price' => 1000,
            'stock' => 3,
            'unit' => 'pcs',
            'reorder_level' => 1,
            'vat_rate' => 0,
            'status' => Product::STATUS_AVAILABLE,
            'is_active' => true,
        ]));

        // Inventory staff (no built-in role has the permission): no buying price, and it cannot be changed.
        $plain = $this->tokenFor($this->staffOf($company, 'inventory_staff'));
        $this->getJson('/api/v1/app/office/products', $this->bearer($plain))
            ->assertOk()
            ->assertJsonPath('can_see_cost_price', false)
            ->assertJsonPath('items.0.cost_price', null);
        $this->getJson("/api/v1/app/office/products/{$company->id}/{$product->id}", $this->bearer($plain))
            ->assertOk()
            ->assertJsonPath('cost_price', null)
            ->assertJsonPath('can_see_cost_price', false);
        $this->patchJson("/api/v1/app/office/products/{$company->id}/{$product->id}", [
            'cost_price' => 5,
            'sale_price' => 1100,
        ], $this->bearer($plain))->assertOk()->assertJsonPath('sale_price', '1100.00');
        $this->assertSame('700.00', (string) $product->fresh()->cost_price);

        // A new product needs no buying price from them; it is saved as nought, as the web's hidden field.
        $created = $this->postJson("/api/v1/app/office/products/{$company->id}", [
            'name' => 'Inverter', 'sale_price' => 5000,
        ], $this->bearer($plain))->assertStatus(201)->assertJsonPath('cost_price', null);
        $this->assertSame('0.00', (string) Product::withoutGlobalScopes()->find($created->json('id'))->cost_price);

        // With the permission: shown and changed.
        UserRole::query()->create([
            'name' => 'Inventory with cost prices', 'slug' => 'inventory_cost', 'is_active' => true,
            'permissions' => [...User::ROLE_PERMISSIONS['inventory_staff'], 'inventory.view_cost_price'],
        ]);
        $allowed = $this->tokenFor($this->staffOf($company, 'inventory_cost'));
        $this->getJson("/api/v1/app/office/products/{$company->id}/{$product->id}", $this->bearer($allowed))
            ->assertOk()
            ->assertJsonPath('cost_price', '700.00')
            ->assertJsonPath('can_see_cost_price', true);
        $this->patchJson("/api/v1/app/office/products/{$company->id}/{$product->id}", [
            'cost_price' => 750,
        ], $this->bearer($allowed))->assertOk()->assertJsonPath('cost_price', '750.00');
        $this->postJson("/api/v1/app/office/products/{$company->id}", [
            'name' => 'Battery', 'sale_price' => 3000,
        ], $this->bearer($allowed))->assertStatus(422);
    }

    private function company(string $name): Company
    {
        return Company::query()->create([
            'name' => $name,
            'slug' => strtolower($name).'-'.uniqid(),
            'currency' => 'BDT',
            'is_active' => true,
        ]);
    }

    private function staffOf(Company $company, string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->sync([$company->id => ['role' => $role, 'is_default' => true]]);

        return $user;
    }

    private function tokenFor(User $user): string
    {
        [, $plain] = MobileAppToken::issue($user, 'Test', '127.0.0.1');

        return $plain;
    }

    /** @return array<string, string> */
    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }
}
