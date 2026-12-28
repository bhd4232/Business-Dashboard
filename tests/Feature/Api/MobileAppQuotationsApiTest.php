<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Company;
use App\Models\MobileAppToken;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\Crm\QuotationPdfService;
use App\Support\UnitSerials;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Quick sale & quotation from the Staff home's "+" (owner 2026-12-27): quotation, battery codes, branded PDF, sale. */
class MobileAppQuotationsApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    public function test_lithium_products_are_marked_for_scanning(): void
    {
        $company = $this->company('Noor Solar Energy');

        app(CompanyContext::class)->within($company, function () use ($company): void {
            $this->assertTrue(UnitSerials::needsScan($this->product($company, 'LiFePO4 Battery 280Ah', 20000)));
            $this->assertTrue(UnitSerials::needsScan($this->product($company, '48V Li-ion pack', 90000)));
            $this->assertFalse(UnitSerials::needsScan($this->product($company, 'Solar Panel 550W', 15000)));

            $category = Category::query()->create(['company_id' => $company->id, 'name' => 'Lithium Battery', 'slug' => 'lithium-'.uniqid()]);
            $cell = $this->product($company, 'Cell 3.2V 280Ah', 9000);
            $cell->forceFill(['category_id' => $category->id])->save();
            $this->assertTrue(UnitSerials::needsScan($cell->fresh()));
        });
    }

    public function test_staff_makes_a_quotation_with_battery_codes_downloads_the_pdf_and_turns_it_into_a_sale(): void
    {
        $other = $this->company('Alpha Traders');
        $company = $this->company('Noor Solar Energy');
        $staff = $this->staffOf([$other, $company], 'sales_staff');
        $token = $this->tokenFor($staff);

        [$battery, $panel] = app(CompanyContext::class)->within($company, fn (): array => [
            $this->product($company, 'Lithium Battery 51.2V 100Ah', 85000),
            $this->product($company, 'Solar Panel 550W', 15000),
        ]);

        $options = $this->getJson('/api/v1/app/office/quotations/create-options', $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('company_id', $company->id) // Noor Solar first
            ->assertJsonPath('can_quote', true)
            ->assertJsonPath('can_sell', true)
            ->assertJsonPath('brand.name', 'Noor Solar Energy');
        $products = collect($options->json('products'))->keyBy('id');
        $this->assertTrue($products[$battery->id]['needs_serial']);
        $this->assertFalse($products[$panel->id]['needs_serial']);

        // A code scanned twice is refused.
        $this->postJson("/api/v1/app/office/quotations/{$company->id}", [
            'customer_name' => 'Karim',
            'items' => [['product_id' => $battery->id, 'quantity' => 2, 'serial_numbers' => ['QR-1', 'QR-1']]],
        ], $this->bearer($token))->assertStatus(422)->assertJsonPath('error', 'refused');

        // More codes than units is refused.
        $this->postJson("/api/v1/app/office/quotations/{$company->id}", [
            'customer_name' => 'Karim',
            'items' => [['product_id' => $battery->id, 'quantity' => 1, 'serial_numbers' => ['QR-1', 'QR-2']]],
        ], $this->bearer($token))->assertStatus(422);

        $created = $this->postJson("/api/v1/app/office/quotations/{$company->id}", [
            'customer_name' => 'Karim Uddin',
            'customer_phone' => '01711222333',
            'customer_address' => 'Uttara, Dhaka',
            'discount' => 5000,
            'note' => 'Installation included.',
            'items' => [
                ['product_id' => $battery->id, 'quantity' => 2, 'serial_numbers' => [' QR-A1 ', 'QR-A2']],
                ['product_id' => $panel->id, 'quantity' => 4, 'unit_price' => 14500],
            ],
        ], $this->bearer($token))
            ->assertCreated()
            ->assertJsonPath('status', 'sent')
            ->assertJsonPath('customer_name', 'Karim Uddin')
            ->assertJsonPath('subtotal', '228000.00')
            ->assertJsonPath('total', '223000.00')
            ->assertJsonPath('items.0.serial_numbers', ['QR-A1', 'QR-A2'])
            ->assertJsonPath('can_convert', true);
        $this->assertNotNull($created->json('share_url'));
        $id = $created->json('id');

        $this->getJson('/api/v1/app/office/quotations?q=01711222333', $this->bearer($token))
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $id);

        $pdf = $this->get("/api/v1/app/office/quotations/{$company->id}/{$id}/pdf", $this->bearer($token))->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        // The quotation becomes a sale; the codes go with it.
        $converted = $this->postJson("/api/v1/app/office/quotations/{$company->id}/{$id}/convert", [], $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('status', 'accepted')
            ->assertJsonPath('can_convert', false);
        $order = app(CompanyContext::class)->within($company, fn () => Order::query()->with('items')->findOrFail($converted->json('order_id')));
        $this->assertSame(['QR-A1', 'QR-A2'], $order->items->firstWhere('product_id', $battery->id)->serial_numbers);

        // A sold code cannot be sold again on a new sale.
        $this->postJson("/api/v1/app/office/orders/{$company->id}", [
            'customer_name' => 'Rahim',
            'delivery_method' => 'pickup',
            'items' => [['product_id' => $battery->id, 'quantity' => 1, 'serial_numbers' => ['QR-A2']]],
        ], $this->bearer($token))->assertStatus(422)->assertJsonPath('error', 'refused');
    }

    public function test_a_sale_keeps_scanned_codes(): void
    {
        $company = $this->company('Noor Solar Energy');
        $token = $this->tokenFor($this->staffOf([$company], 'sales_staff'));
        $battery = app(CompanyContext::class)->within($company, fn () => $this->product($company, 'Lithium Battery 12V', 30000));

        $order = $this->postJson("/api/v1/app/office/orders/{$company->id}", [
            'customer_name' => 'Rahim',
            'delivery_method' => 'pickup',
            'items' => [['product_id' => $battery->id, 'quantity' => 2, 'serial_numbers' => ['LB-1', 'LB-2']]],
        ], $this->bearer($token))->assertCreated();

        $item = app(CompanyContext::class)->within($company, fn () => OrderItem::query()->where('order_id', $order->json('id'))->first());
        $this->assertSame(['LB-1', 'LB-2'], $item->serial_numbers);
    }

    public function test_permissions_and_company_isolation(): void
    {
        $company = $this->company('Noor Solar Energy');
        $stranger = $this->company('Other Co');
        $inventory = $this->tokenFor($this->staffOf([$company], 'inventory_staff'));
        $sales = $this->tokenFor($this->staffOf([$company], 'sales_staff'));

        $this->getJson('/api/v1/app/office/quotations', $this->bearer($inventory))->assertForbidden();
        $this->postJson("/api/v1/app/office/quotations/{$company->id}", ['customer_name' => 'X', 'items' => []], $this->bearer($inventory))->assertForbidden();

        $quotation = app(CompanyContext::class)->within($stranger, fn () => Quotation::query()->create(['company_id' => $stranger->id]));
        $this->getJson("/api/v1/app/office/quotations/{$stranger->id}/{$quotation->id}", $this->bearer($sales))->assertNotFound();
        $this->get("/api/v1/app/office/quotations/{$stranger->id}/{$quotation->id}/pdf", $this->bearer($sales))->assertNotFound();
    }

    public function test_the_pdf_carries_the_company_letterhead(): void
    {
        $company = $this->company('Noor Solar Energy');
        $company->forceFill([
            'phone' => '01700000000',
            'email' => 'info@noorsolar.test',
            'settings' => ['invoice' => ['website' => 'https://noorsolar.test/']],
        ])->save();

        $brand = app(QuotationPdfService::class)->brand($company->fresh());
        $this->assertSame('Noor Solar Energy', $brand['name']);
        $this->assertSame('noorsolar.test', $brand['website']);
    }

    private function company(string $name): Company
    {
        return Company::query()->create([
            'name' => $name,
            'slug' => strtolower(str_replace(' ', '-', $name)).'-'.uniqid(),
            'currency' => 'BDT',
            'is_active' => true,
        ]);
    }

    /** @param list<Company> $companies */
    private function staffOf(array $companies, string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $sync = [];
        foreach ($companies as $i => $company) {
            $sync[$company->id] = ['role' => $role, 'is_default' => $i === 0];
        }
        $user->companies()->sync($sync);

        return $user;
    }

    private function product(Company $company, string $name, float $price): Product
    {
        $product = Product::query()->create([
            'company_id' => $company->id,
            'name' => $name,
            'sku' => 'NS-'.uniqid(),
            'cost_price' => $price * 0.7,
            'price' => $price,
            'sale_price' => $price,
            'stock' => 0,
            'unit' => 'pcs',
            'reorder_level' => 1,
            'vat_rate' => 0,
            'status' => Product::STATUS_AVAILABLE,
            'is_active' => true,
        ]);
        $product->setStockFromProductForm(20);

        return $product;
    }

    private function tokenFor(User $owner): string
    {
        [, $plain] = MobileAppToken::issue($owner, 'Test', '127.0.0.1');

        return $plain;
    }

    /** @return array<string, string> */
    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }
}
