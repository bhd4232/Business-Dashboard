<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Category;
use App\Models\Company;
use App\Models\MobileAppToken;
use App\Models\Product;
use App\Models\PurchaseReceipt;
use App\Models\PurchaseReceiptItem;
use App\Models\StorefrontSetting;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use App\Services\SupplierAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Warehouse → Purchasing → Suppliers → one supplier (ERP audit A6 + A9): the web's Supplier Account, the goods
 * receipts (GRN) it reads from and the payments, with the Suppliers list's permission.
 */
class MobileAppSupplierAccountTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'a-strong-password-1';

    private static int $prefix = 9800;

    private Company $company;

    /** @var array<string, string> */
    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config(['login_protection.enabled' => false, 'security.staff_two_factor_required' => false]);

        $this->company = $this->company('Tasneem Trading');
        $this->headers = $this->bearer($this->tokenFor($this->staff([$this->company], ['ims.office.access', 'purchasing.view'], 'buyer')));
    }

    public function test_one_supplier_shows_the_web_account_the_receipts_and_the_payments(): void
    {
        [$supplier, $first, $second] = $this->in($this->company, function (): array {
            $category = Category::query()->create(['name' => 'Flowers', 'slug' => 'flowers']);
            $rose = Product::query()->create([
                'name' => 'Love Rose', 'sku' => 'ROSE-1', 'unit' => 'pcs', 'cost_price' => 0, 'sale_price' => 100, 'price' => 100,
                'stock' => 0, 'reorder_level' => 0, 'is_active' => true, 'category_id' => $category->id,
            ]);
            $supplier = Supplier::query()->create(['name' => 'Shahin Khan', 'phone' => '01700000000', 'opening_balance' => 0, 'is_active' => true]);
            $first = PurchaseReceipt::query()->create(['supplier_id' => $supplier->id, 'received_on' => '2026-12-05', 'reference' => 'Challan 7']);
            PurchaseReceiptItem::query()->create(['purchase_receipt_id' => $first->id, 'product_id' => $rose->id, 'quantity' => 100, 'short_quantity' => 5, 'damage_quantity' => 0, 'unit_cost' => 80]);
            $second = PurchaseReceipt::query()->create(['supplier_id' => $supplier->id, 'received_on' => '2026-12-20']);
            PurchaseReceiptItem::query()->create(['purchase_receipt_id' => $second->id, 'product_id' => $rose->id, 'quantity' => 50, 'short_quantity' => 0, 'damage_quantity' => 2, 'unit_cost' => 80]);
            $cash = Account::query()->create(['name' => 'Cash', 'type' => 'cash', 'opening_balance' => 100000, 'is_active' => true]);
            SupplierPayment::query()->create(['supplier_id' => $supplier->id, 'account_id' => $cash->id, 'amount' => 5000, 'payment_date' => '2026-12-21', 'method' => 'cash', 'for_supplier_account' => true]);

            return [$supplier, $first, $second];
        });

        $expected = $this->in($this->company, fn () => app(SupplierAccountService::class)->statement($supplier->fresh()));

        $page = $this->getJson("/api/v1/app/office/warehouse/suppliers/{$this->company->id}/{$supplier->id}", $this->headers)->assertOk()
            ->assertJsonPath('supplier.name', 'Shahin Khan')
            // 150 pieces at 80 received, 5,000 given: 7,000 still owed — the web report's own figure.
            ->assertJsonPath('balance', '7000.00')
            ->assertJsonPath('balance', number_format($expected->balance(), 2, '.', ''))
            ->assertJsonPath('balance_note', 'We still owe the supplier')
            ->assertJsonPath('is_final', true)
            ->assertJsonPath('lines.0.label', 'Value of goods received')
            ->assertJsonPath('lines.0.value', '12000.00')
            ->assertJsonPath('products.0.name', 'Love Rose')
            ->assertJsonPath('products.0.received', 150)
            ->assertJsonPath('products.0.short', 5)
            ->assertJsonPath('receipts_total', 2)
            // Newest delivery first, with its pieces, short, damage and value.
            ->assertJsonPath('receipts.0.number', $second->receipt_number)
            ->assertJsonPath('receipts.0.pieces', 50)
            ->assertJsonPath('receipts.0.damage', 2)
            ->assertJsonPath('receipts.0.value', '4000.00')
            ->assertJsonPath('receipts.1.number', $first->receipt_number)
            ->assertJsonPath('receipts.1.short', 5)
            ->assertJsonPath('receipts.1.reference', 'Challan 7')
            ->assertJsonPath('payments.0.amount', '5000.00')
            ->json();
        $this->assertCount(count($expected->lines()), $page['lines']);
    }

    public function test_it_needs_the_purchasing_permission_and_an_open_company(): void
    {
        $other = $this->company('Other Trading');
        $theirs = $this->in($other, fn () => Supplier::query()->create(['name' => 'Elsewhere', 'opening_balance' => 0, 'is_active' => true]));
        $mine = $this->in($this->company, fn () => Supplier::query()->create(['name' => 'Mine', 'opening_balance' => 0, 'is_active' => true]));

        $this->getJson("/api/v1/app/office/warehouse/suppliers/{$other->id}/{$theirs->id}", $this->headers)->assertNotFound();
        // Another company's supplier asked through this company.
        $this->getJson("/api/v1/app/office/warehouse/suppliers/{$this->company->id}/{$theirs->id}", $this->headers)->assertNotFound();
        $seller = $this->bearer($this->tokenFor($this->staff([$this->company], ['ims.office.access', 'orders.view'], 'seller_only')));
        $this->getJson("/api/v1/app/office/warehouse/suppliers/{$this->company->id}/{$mine->id}", $seller)->assertForbidden();
        $this->getJson("/api/v1/app/office/warehouse/suppliers/{$this->company->id}/{$mine->id}", $this->headers)->assertOk()
            ->assertJsonPath('receipts', [])->assertJsonPath('balance', '0.00');
    }

    // ---- helpers ---------------------------------------------------------

    private function in(Company $company, callable $work): mixed
    {
        return app(CompanyContext::class)->within($company, $work);
    }

    /**
     * @param  list<Company>  $companies
     * @param  list<string>  $permissions
     */
    private function staff(array $companies, array $permissions, string $slug): User
    {
        if (! UserRole::query()->where('slug', $slug)->exists()) {
            UserRole::query()->create(['name' => 'Role '.$slug, 'slug' => $slug, 'permissions' => $permissions, 'is_active' => true]);
        }

        $user = User::factory()->create(['role' => $slug, 'is_active' => true, 'password' => self::PASSWORD]);
        $sync = [];

        foreach ($companies as $i => $company) {
            $sync[$company->getKey()] = ['role' => $slug, 'is_default' => $i === 0];
        }

        $user->companies()->sync($sync);

        return $user->fresh();
    }

    private function company(string $name): Company
    {
        $company = Company::query()->create([
            'name' => $name,
            'slug' => 'co-'.uniqid(),
            'invoice_prefix' => 'AC'.(++self::$prefix),
            'currency' => 'BDT',
            'is_active' => true,
            'ims_enabled' => true,
            'ims_domain' => 'ims-'.self::$prefix.'.test',
            'investor_portal_enabled' => true,
            'investor_portal_domain' => 'investor-'.self::$prefix.'.test',
        ]);

        StorefrontSetting::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'site_type' => StorefrontSetting::SITE_BLADE,
            'notification_credentials' => [],
        ]);

        return $company;
    }

    private function tokenFor(User $owner): string
    {
        return MobileAppToken::issue($owner, 'test phone')[1];
    }

    /** @return array<string, string> */
    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }
}
