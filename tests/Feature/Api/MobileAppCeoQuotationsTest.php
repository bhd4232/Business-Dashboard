<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\MobileAppToken;
use App\Models\Order;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** CEO Quotations in the Executive Command Center (docs/mobile-app/CEO-QUOTATIONS-PLAN.md). */
class MobileAppCeoQuotationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    public function test_ceo_sees_one_company_with_totals_list_and_who_made_them(): void
    {
        $noor = $this->company('Noor Solar', portal: true);
        $other = $this->company('Other Co');
        $owner = $this->staffOf($noor, 'super_admin');
        $maker = $this->staffOf($noor, 'sales_staff');

        $won = $this->quotation($noor, $maker, 'Karim', '01711000001', 'accepted', [[2, 5000]]);
        $this->convert($noor, $won, 10000);
        $rahim = $this->quotation($noor, $maker, 'Rahim', '01711000002', 'sent', [[1, 3000]]);
        // A Noor Solar portal quotation: wholesale, with a reference and the name typed on the paper.
        Quotation::withoutGlobalScopes()->whereKey($rahim->id)->update(['price_type' => 'wholesale', 'referred_by' => 'Engineer Kamal', 'customer_name' => 'Rahim Traders']);
        $this->quotation($noor, $maker, 'Salma', '01711000003', 'rejected', [[1, 2000]]);
        $this->quotation($noor, null, 'Lead person', '01811000004', 'draft', [[1, 1500]], asLead: true);
        $this->quotation($other, null, 'Elsewhere', '01911000005', 'sent', [[1, 99999]]);

        $response = $this->getJson("/api/v1/app/office/ceo-quotations?company_id={$noor->id}", $this->bearer($owner))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('company_id', $noor->id)
            ->assertJsonPath('period', 'month')
            ->assertJsonPath('currency', 'BDT')
            ->assertJsonPath('can.create', true)
            ->assertJsonPath('can.orders', true)
            ->assertJsonPath('totals.count', 4)
            ->assertJsonPath('totals.amount', '16500.00')
            ->assertJsonPath('totals.waiting_count', 2)
            ->assertJsonPath('totals.waiting_amount', '4500.00')
            ->assertJsonPath('totals.won_count', 1)
            ->assertJsonPath('totals.won_amount', '10000.00')
            ->assertJsonPath('totals.lost_count', 1)
            ->assertJsonPath('totals.sold_amount', '10000.00')
            ->assertJsonPath('totals.win_percent', 50)
            ->assertJsonCount(4, 'items');

        $items = collect($response->json('items'));
        $karim = $items->firstWhere('customer_name', 'Karim');
        $this->assertSame('won', $karim['status']);
        $this->assertSame('01711000001', $karim['phone']);
        $this->assertNotNull($karim['order']);
        $this->assertSame('01811000004', $items->firstWhere('customer_name', 'Lead person')['phone']);
        $rahimRow = $items->firstWhere('customer_name', 'Rahim Traders');
        $this->assertSame('wholesale', $rahimRow['price_type']);
        $this->assertSame('Engineer Kamal', $rahimRow['reference']);
        $this->assertSame('retail', $karim['price_type']);
        $types = collect($response->json('by_price_type'))->keyBy('key');
        $this->assertSame(3, $types['retail']['count']);
        $this->assertSame('10000.00', $types['retail']['sold_amount']);
        $this->assertSame(1, $types['wholesale']['count']);
        $this->assertSame('3000.00', $types['wholesale']['amount']);
        $this->assertTrue(collect($response->json('companies'))->firstWhere('id', $noor->id)['can_create']);
        // No "Quotation portal" switch any more (owner 2026-12-27): any of the person's companies can take a new quotation.
        $this->assertTrue(collect($response->json('companies'))->firstWhere('id', $other->id)['can_create']);
        $this->assertSame($maker->name, collect($response->json('by_staff'))->firstWhere('id', $maker->id)['name']);
        $this->assertSame(2, collect($response->json('companies'))->firstWhere('id', $noor->id)['open_count']);
        $this->assertSame(1, collect($response->json('companies'))->firstWhere('id', $other->id)['open_count']);

        // Status filter and search.
        $this->getJson("/api/v1/app/office/ceo-quotations?company_id={$noor->id}&status=won", $this->bearer($owner))
            ->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.customer_name', 'Karim');
        $this->getJson("/api/v1/app/office/ceo-quotations?company_id={$noor->id}&status=lost", $this->bearer($owner))
            ->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.status', 'rejected');
        $this->getJson("/api/v1/app/office/ceo-quotations?company_id={$noor->id}&q=01711000002", $this->bearer($owner))
            ->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.customer_name', 'Rahim Traders');
        $this->getJson("/api/v1/app/office/ceo-quotations?company_id={$noor->id}&q=Kamal", $this->bearer($owner))
            ->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $rahim->id);
        // Another company: no switch any more (owner 2026-12-27), so a quotation can be made there too.
        $this->getJson("/api/v1/app/office/ceo-quotations?company_id={$other->id}", $this->bearer($owner))
            ->assertOk()->assertJsonPath('can.create', true);

        // Detail with lines and the order it became.
        $this->getJson("/api/v1/app/office/ceo-quotations/{$noor->id}/{$won->id}", $this->bearer($owner))
            ->assertOk()
            ->assertJsonPath('number', $won->quotation_number)
            ->assertJsonPath('status', 'won')
            ->assertJsonPath('customer_name', 'Karim')
            ->assertJsonPath('created_by', $maker->name)
            ->assertJsonPath('lines.0.quantity', 2)
            ->assertJsonPath('lines.0.unit_price', '5000.00')
            ->assertJsonPath('total', '10000.00')
            ->assertJsonPath('order.total', '10000.00');

        // The other company's quotation through this company's URL is not found.
        $elsewhere = app(CompanyContext::class)->within($other, fn () => Quotation::query()->first());
        $this->getJson("/api/v1/app/office/ceo-quotations/{$noor->id}/{$elsewhere->id}", $this->bearer($owner))
            ->assertNotFound();
    }

    public function test_company_switching_period_and_home_card(): void
    {
        $noor = $this->company('Noor Solar', ims: true);
        $owner = $this->staffOf($noor, 'super_admin');
        $old = $this->quotation($noor, null, 'Old', '01711000009', 'sent', [[1, 700]]);
        Quotation::withoutGlobalScopes()->whereKey($old->id)->update(['created_at' => now()->subMonths(2)]);
        $this->quotation($noor, null, 'New', '01711000010', 'sent', [[1, 800]]);

        $this->getJson("/api/v1/app/office/ceo-quotations?company_id={$noor->id}&period=today", $this->bearer($owner))
            ->assertOk()->assertJsonPath('period', 'today')->assertJsonPath('totals.count', 1);

        $from = now()->subMonths(3)->toDateString();
        $to = now()->toDateString();
        $this->getJson("/api/v1/app/office/ceo-quotations?company_id={$noor->id}&period=range&from={$from}&to={$to}", $this->bearer($owner))
            ->assertOk()->assertJsonPath('period', 'range')->assertJsonPath('totals.count', 2)->assertJsonPath('totals.win_percent', null);

        // A bad range falls back to this month.
        $this->getJson("/api/v1/app/office/ceo-quotations?company_id={$noor->id}&period=range&from=x&to=y", $this->bearer($owner))
            ->assertOk()->assertJsonPath('period', 'month');

        // Home card: open quotations now (both), this month's count (one).
        $this->getJson('/api/v1/app/office/home', $this->bearer($owner))
            ->assertOk()
            ->assertJsonPath('quotations.open_count', 2)
            ->assertJsonPath('quotations.month_count', 1)
            ->assertJsonPath('quotations.month_won_amount', '0.00');
    }

    public function test_permissions_and_company_isolation(): void
    {
        $noor = $this->company('Noor Solar');
        $other = $this->company('Other Co');
        $stock = $this->staffOf($noor, 'inventory_staff'); // no crm.view
        $managerOther = $this->staffOf($other, 'manager'); // crm.view, but not this company
        $q = $this->quotation($noor, null, 'Karim', '01711000001', 'sent', [[1, 500]]);

        $this->getJson('/api/v1/app/office/ceo-quotations', $this->bearer($stock))
            ->assertForbidden()->assertJsonPath('error', 'no_permission');
        $this->getJson("/api/v1/app/office/ceo-quotations/{$noor->id}/{$q->id}", $this->bearer($stock))
            ->assertForbidden();

        $this->getJson("/api/v1/app/office/ceo-quotations?company_id={$noor->id}", $this->bearer($managerOther))
            ->assertNotFound()->assertJsonPath('error', 'not_found');
        $this->getJson("/api/v1/app/office/ceo-quotations/{$noor->id}/{$q->id}", $this->bearer($managerOther))
            ->assertNotFound();

        // Their own company opens, where nothing is quoted.
        $this->getJson("/api/v1/app/office/ceo-quotations?company_id={$other->id}", $this->bearer($managerOther))
            ->assertOk()
            ->assertJsonPath('company_id', $other->id)
            ->assertJsonPath('totals.count', 0)
            ->assertJsonPath('can.create', true);
    }

    public function test_quotation_staff_see_only_their_own_companies(): void
    {
        $noor = $this->company('Noor Solar', portal: true);
        $plain = $this->company('Plain Co');
        $elsewhere = $this->company('Elsewhere Co');
        UserRole::query()->firstOrCreate(['slug' => 'quotes_ceo'], ['name' => 'Quotes', 'permissions' => ['quotations.access', 'quotations.manage'], 'is_active' => true]);
        $user = User::factory()->create(['role' => 'quotes_ceo', 'is_active' => true]);
        $user->companies()->sync([$noor->id => ['role' => 'quotes_ceo', 'is_default' => true], $plain->id => ['role' => 'quotes_ceo', 'is_default' => false]]);
        $q = $this->quotation($elsewhere, null, 'Hidden', '01711000011', 'sent', [[1, 900]]);

        // Owner 2026-12-27, rule-based access: the person's own companies, Noor Solar first, no switch.
        $response = $this->getJson('/api/v1/app/office/ceo-quotations', $this->bearer($user->fresh()))
            ->assertOk()
            ->assertJsonPath('company_id', $noor->id)
            ->assertJsonPath('can.create', true);
        $this->assertSame([$noor->id, $plain->id], collect($response->json('companies'))->pluck('id')->all());

        $this->getJson("/api/v1/app/office/ceo-quotations?company_id={$elsewhere->id}", $this->bearer($user->fresh()))->assertNotFound();
        $this->getJson("/api/v1/app/office/ceo-quotations/{$elsewhere->id}/{$q->id}", $this->bearer($user->fresh()))->assertNotFound();
    }

    private function company(string $name, bool $ims = false, bool $portal = false): Company
    {
        static $seq = 1;
        $n = $seq++;

        return Company::query()->create([
            'name' => $name,
            'slug' => strtolower(str_replace(' ', '-', $name)).'-'.uniqid(),
            'invoice_prefix' => 'Q'.$n,
            'currency' => 'BDT',
            'is_active' => true,
            ...($ims ? ['ims_enabled' => true, 'ims_domain' => "ims-q{$n}.test"] : []),
            'quotation_portal_enabled' => $portal,
        ]);
    }

    private function staffOf(Company $company, string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->attach($company->id, ['role' => $role, 'is_default' => true]);

        return $user;
    }

    /** @param  list<array{0: int, 1: float}>  $lines */
    private function quotation(Company $company, ?User $by, string $name, string $phone, string $status, array $lines, bool $asLead = false): Quotation
    {
        return app(CompanyContext::class)->within($company, function () use ($company, $by, $name, $phone, $status, $lines, $asLead): Quotation {
            $person = $asLead
                ? Lead::query()->create(['company_id' => $company->id, 'name' => $name, 'phone' => $phone, 'source' => 'walk_in', 'status' => 'new'])
                : Customer::query()->create(['company_id' => $company->id, 'name' => $name, 'phone' => $phone, 'address' => 'Dhaka', 'is_active' => true]);

            $quotation = Quotation::query()->create([
                'company_id' => $company->id,
                $asLead ? 'lead_id' : 'customer_id' => $person->id,
                'status' => $status,
                'created_by' => $by?->id,
                'valid_until' => now()->addDays(10)->toDateString(),
            ]);

            foreach ($lines as [$qty, $price]) {
                QuotationItem::query()->create([
                    'quotation_id' => $quotation->id,
                    'product_id' => $this->product($company)->id,
                    'quantity' => $qty,
                    'unit_price' => $price,
                ]);
            }

            return $quotation->fresh();
        });
    }

    private function product(Company $company): Product
    {
        return Product::query()->create([
            'company_id' => $company->id,
            'name' => 'Solar Panel 200W',
            'sku' => 'SP-'.uniqid(),
            'cost_price' => 100,
            'price' => 200,
            'sale_price' => 200,
            'stock' => 0,
            'unit' => 'pcs',
            'reorder_level' => 1,
            'vat_rate' => 0,
            'status' => Product::STATUS_AVAILABLE,
            'is_active' => true,
        ]);
    }

    /** Marks a quotation as turned into an order of [total], as the ERP's "Convert to order" leaves it. */
    private function convert(Company $company, Quotation $quotation, float $total): void
    {
        app(CompanyContext::class)->within($company, function () use ($company, $quotation, $total): void {
            $order = Order::query()->create([
                'company_id' => $company->id,
                'customer_id' => $quotation->customer_id,
                'customer_name' => $quotation->customer?->name,
                'status' => Order::STATUS_CONFIRMED,
                'delivery_method' => Order::DELIVERY_COURIER,
                'order_date' => now()->toDateString(),
            ]);
            $order->forceFill(['total_amount' => $total])->saveQuietly();
            $quotation->forceFill(['converted_order_id' => $order->id])->saveQuietly();
        });
    }

    /** @return array<string, string> */
    private function bearer(User $user): array
    {
        [, $plain] = MobileAppToken::issue($user, 'Test', '127.0.0.1');

        return ['Authorization' => 'Bearer '.$plain];
    }
}
