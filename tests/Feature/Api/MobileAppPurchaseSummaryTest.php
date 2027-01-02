<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Company;
use App\Models\MobileAppToken;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use App\Models\User;
use App\Models\UserRole;
use App\Models\Warehouse;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * "ক্রয় সামারি" (owner 2027-01-02): one month's buying grouped by category, in the owner's report style.
 * Goods = item subtotal, import cost = the stored allocated cost, parts shared out the same way.
 */
class MobileAppPurchaseSummaryTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Carbon::setTestNow(Carbon::parse('2027-01-02 10:00:00', config('app.timezone')));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_a_month_is_grouped_by_category_with_goods_import_cost_and_its_parts(): void
    {
        $company = $this->company('Noor');
        $owner = $this->staffOf($company, 'super_admin');

        $this->in($company, function () use ($company): void {
            // Batteries: one shipment with its own C&F and truck (as the owner's report).
            $this->purchase($company, 'PO-1', '2026-12-05', ['c_and_f' => 683740, 'truck' => 2500], [
                ['Battery', 'Lithium Battery EVE 314 AH', 200, 7920],
                ['Battery', 'Lithium Battery EVE 202 AH', 240, 5060],
            ]);
            $this->purchase($company, 'PO-2', '2026-12-10', ['duty' => 193260], [['Testing machine', 'Battery tester', 19, 38000]]);
            // One shipment shared by two categories: C&F 45,000 shared by their goods price.
            $this->purchase($company, 'PO-3', '2026-12-12', ['c_and_f' => 45000], [
                ['Welding', 'Laser welder', 1, 616000],
                ['Parts', 'BMS board', 50, 3290],
            ]);
            // Past five groups, the smallest two are put together.
            $this->purchase($company, 'PO-4', '2026-12-20', [], [
                ['Tools', 'Screwdriver set', 100, 500],
                ['Cables', 'Battery cable', 300, 100],
            ]);
            // Not counted: cancelled, draft, another month.
            $this->purchase($company, 'PO-X', '2026-12-21', [], [['Battery', 'Lithium Battery EVE 314 AH', 5, 7920]], Purchase::STATUS_CANCELLED);
            $this->purchase($company, 'PO-D', '2026-12-22', [], [['Battery', 'Lithium Battery EVE 314 AH', 7, 7920]], Purchase::STATUS_DRAFT);
            $this->purchase($company, 'PO-N', '2026-11-15', [], [['Battery', 'Lithium Battery EVE 314 AH', 9, 7920]]);
        });

        $r = $this->getJson("/api/v1/app/office/accounts/purchase-summary?company_id={$company->id}&month=2026-12", $this->bearer($owner))
            ->assertOk()
            ->assertJsonPath('month', '2026-12')
            ->assertJsonPath('months', ['2027-01', '2026-12', '2026-11'])
            ->assertJsonPath('purchase_count', 4)
            ->assertJsonPath('purchases', ['PO-1', 'PO-2', 'PO-3', 'PO-4'])
            ->assertJsonPath('on_the_way', 4)
            ->assertJsonCount(5, 'groups');

        $groups = collect($r->json('groups'))->keyBy('name');
        $this->assertSame(['Battery', 'Testing machine', 'Welding', 'Parts', 'Other things'], $groups->keys()->all());

        $battery = $groups['Battery'];
        $this->assertSame(['2798400.00', '686240.00', '3484640.00', 2, 440], [$battery['goods'], $battery['extra'], $battery['total'], $battery['kinds'], $battery['pieces']]);
        $this->assertSame('Lithium Battery EVE 314 AH', $battery['items'][0]['name']);
        $this->assertSame(['200', '1584000.00'], [(string) $battery['items'][0]['quantity'], $battery['items'][0]['amount']]);
        $this->assertSame([['label' => 'C&F', 'amount' => '683740.00'], ['label' => 'Truck', 'amount' => '2500.00']], $battery['costs']);

        // 616,000 of 780,500: the ERP gives the welder 35,515.70 of the 45,000 C&F (35,515.695 rounded), the boards the rest.
        $this->assertSame('35515.70', $groups['Welding']['extra']);
        $this->assertSame('9484.30', $groups['Parts']['extra']);
        $this->assertSame([['label' => 'C&F', 'amount' => '9484.30']], $groups['Parts']['costs']);

        $rest = $groups['Other things'];
        $this->assertSame(['80000.00', '0.00', 2, []], [$rest['total'], $rest['extra'], $rest['kinds'], $rest['costs']]);

        // The page adds up: goods + import cost = total, and the groups make the total.
        $this->assertSame(number_format(2798400 + 722000 + 616000 + 164500 + 80000, 2, '.', ''), $r->json('goods'));
        $this->assertSame(number_format(686240 + 193260 + 45000, 2, '.', ''), $r->json('extra'));
        $this->assertEqualsWithDelta((float) $r->json('total'), collect($r->json('groups'))->sum(fn (array $g): float => (float) $g['total']), 0.001);
    }

    public function test_the_current_month_by_default_and_the_cost_price_rule(): void
    {
        $company = $this->company('Noor');
        $other = $this->company('Other');
        $owner = $this->staffOf($company, 'super_admin');

        // A month ahead is read as this month; an empty month has no groups.
        $this->getJson("/api/v1/app/office/accounts/purchase-summary?company_id={$company->id}&month=2027-05", $this->bearer($owner))
            ->assertOk()->assertJsonPath('month', '2027-01')->assertJsonPath('total', '0.00')->assertJsonPath('groups', []);
        $this->getJson("/api/v1/app/office/accounts/purchase-summary?company_id={$company->id}&month=nonsense", $this->bearer($owner))
            ->assertOk()->assertJsonPath('month', '2027-01');

        // Buying prices: only with "See product cost price" (an accountant has Import money but not that).
        $this->getJson("/api/v1/app/office/accounts/purchase-summary?company_id={$company->id}", $this->bearer($this->staffOf($company, 'accountant')))->assertForbidden();
        $this->getJson("/api/v1/app/office/accounts/purchase-summary?company_id={$company->id}", $this->bearer($this->staffOf($company, 'sales_staff')))->assertForbidden();

        // With it, an accountant opens the page, but only for their own companies.
        UserRole::query()->create([
            'name' => 'Accountant with cost prices', 'slug' => 'accountant_cost', 'is_active' => true,
            'permissions' => [...User::ROLE_PERMISSIONS['accountant'], 'inventory.view_cost_price'],
        ]);
        $allowed = $this->bearer($this->staffOf($company, 'accountant_cost'));
        $this->getJson("/api/v1/app/office/accounts/purchase-summary?company_id={$company->id}", $allowed)->assertOk()->assertJsonPath('company_id', $company->id);
        $this->getJson("/api/v1/app/office/accounts/purchase-summary?company_id={$other->id}", $allowed)->assertNotFound();

        // It lives in Warehouse → Purchasing: a buyer who sees purchases and cost prices needs no Accounts permission.
        UserRole::query()->create([
            'name' => 'Buyer', 'slug' => 'buyer_cost', 'is_active' => true,
            'permissions' => ['ims.office.access', 'purchasing.view', 'inventory.view_cost_price'],
        ]);
        $this->getJson("/api/v1/app/office/accounts/purchase-summary?company_id={$company->id}", $this->bearer($this->staffOf($company, 'buyer_cost')))->assertOk();
    }

    public function test_the_ceo_home_card_adds_up_this_month_over_the_companies(): void
    {
        $noor = $this->company('Noor');
        $gadget = $this->company('Gadget');
        $owner = $this->staffOf($noor, 'super_admin');

        $this->in($noor, function () use ($noor): void {
            $this->purchase($noor, 'PO-1', '2027-01-01', ['c_and_f' => 10000], [['Battery', 'Cell', 10, 5000]]);
            $this->purchase($noor, 'PO-2', '2027-01-02', [], [['Battery', 'Cell', 2, 5000]], Purchase::STATUS_RECEIVED);
            // Not this month, not counted.
            $this->purchase($noor, 'PO-0', '2026-12-31', [], [['Battery', 'Cell', 99, 5000]]);
            $this->purchase($noor, 'PO-X', '2027-01-02', [], [['Battery', 'Cell', 99, 5000]], Purchase::STATUS_CANCELLED);
        });
        $this->in($gadget, fn () => $this->purchase($gadget, 'PO-G', '2027-01-02', [], [['Phones', 'Phone', 3, 1000]]));

        // 50,000 + 10,000 C&F + 10,000 + 3,000: three purchases, two not received yet; every company a super
        // admin opens is counted (the test database's own one too).
        $this->getJson('/api/v1/app/office/home', $this->bearer($owner))->assertOk()
            ->assertJsonPath('purchases', ['month' => '2027-01', 'total' => '73000.00', 'purchase_count' => 3, 'on_the_way' => 2, 'companies' => Company::query()->count()]);
        // The page's figure for one company is the same money.
        $this->getJson("/api/v1/app/office/accounts/purchase-summary?company_id={$noor->id}", $this->bearer($owner))
            ->assertOk()->assertJsonPath('total', '70000.00');

        // No card for someone who may not see buying prices.
        $this->getJson('/api/v1/app/office/home', $this->bearer($this->staffOf($noor, 'accountant')))->assertOk()
            ->assertJsonPath('purchases', null);
    }

    /** @param  list<array{0: string, 1: string, 2: int, 3: float}>  $lines */
    private function purchase(Company $company, string $number, string $date, array $costs, array $lines, string $status = Purchase::STATUS_CHITTAGONG_ARRIVED): void
    {
        $warehouse = Warehouse::query()->firstOrCreate(['company_id' => $company->id, 'code' => 'MAIN'], ['name' => 'Main', 'is_active' => true, 'is_default' => true]);
        $supplier = Supplier::query()->firstOrCreate(['company_id' => $company->id, 'name' => 'Shenzhen Cells'], ['is_active' => true]);
        $purchase = Purchase::query()->create([
            'company_id' => $company->id, 'warehouse_id' => $warehouse->id, 'supplier_id' => $supplier->id,
            'purchase_number' => $number, 'purchase_date' => $date, 'status' => $status, 'paid_amount' => 0, ...$costs,
        ]);

        foreach ($lines as [$categoryName, $productName, $quantity, $unitCost]) {
            $category = Category::query()->firstOrCreate(['company_id' => $company->id, 'name' => $categoryName], ['slug' => 'c-'.(++$this->seq)]);
            $product = Product::query()->firstOrCreate(['company_id' => $company->id, 'name' => $productName], [
                'category_id' => $category->id, 'sku' => 'SKU-'.(++$this->seq), 'cost_price' => $unitCost, 'price' => $unitCost * 2,
                'sale_price' => $unitCost * 2, 'stock' => 0, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0,
                'status' => Product::STATUS_AVAILABLE, 'is_active' => true,
            ]);
            PurchaseItem::query()->create([
                'company_id' => $company->id, 'purchase_id' => $purchase->id, 'product_id' => $product->id,
                'quantity' => $quantity, 'unit_cost' => $unitCost, 'subtotal' => $quantity * $unitCost,
            ]);
        }

        $purchase->syncTotalsAndStock();
    }

    private function in(Company $company, callable $work): mixed
    {
        return app(CompanyContext::class)->within($company, $work);
    }

    private function company(string $name): Company
    {
        static $n = 100;
        $n++;

        return Company::query()->create([
            'name' => $name, 'slug' => strtolower($name).'-'.uniqid(), 'invoice_prefix' => 'S'.$n,
            'currency' => 'BDT', 'is_active' => true, 'trade_portal_enabled' => true,
            'ims_enabled' => true, 'ims_domain' => 'ims-summary-'.$n.'.test',
            'investor_portal_enabled' => true, 'investor_portal_domain' => 'investor-summary-'.$n.'.test',
        ]);
    }

    private function staffOf(Company $company, string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->attach($company->id, ['role' => $role, 'is_default' => true]);

        return $user;
    }

    /** @return array<string, string> */
    private function bearer(User $user): array
    {
        [, $plain] = MobileAppToken::issue($user, 'Test', '127.0.0.1');

        return ['Authorization' => 'Bearer '.$plain];
    }
}
