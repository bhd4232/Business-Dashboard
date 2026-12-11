<?php

namespace Tests\Feature;

use App\Filament\Pages\StockDesk;
use App\Models\Company;
use App\Models\Lead;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use App\Services\Inventory\StockDeskService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The stock desk (Noor Solar move, step 1b part 2; the website's `src/lib/inventory.ts`): goods in / sale / return /
 * count correction as rows of the ERP stock ledger, a sale never below 0, the low-stock alert when the level is crossed
 * downward, the ledger by Dhaka dates and the summary (profit and stock value only for people who may edit products).
 */
class StockDeskTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();

        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->company = $this->admin->defaultCompany();
        app(CompanyContext::class)->set($this->company);
        $this->session(['current_company_id' => $this->company->getKey()]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        \Illuminate\Support\Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_four_entries_are_rows_of_the_stock_ledger(): void
    {
        $product = $this->product(stock: 10);
        $lead = Lead::query()->create(['name' => 'Rahim', 'phone' => '01712345678', 'source' => 'website', 'status' => 'new']);
        $desk = app(StockDeskService::class);

        $in = $desk->record($product, 'in', ['quantity' => 5, 'unit_price' => 700], $this->admin);
        $sale = $desk->record($product, 'sale', [
            'quantity' => 3, 'unit_price' => 1000, 'customer_name' => ' Karim ', 'customer_phone' => '01811111111', 'lead_id' => $lead->getKey(), 'note' => 'Counter sale',
        ], $this->admin);
        $return = $desk->record($product, 'return', ['quantity' => 1, 'unit_price' => 1000], $this->admin);

        $this->assertSame(['purchase', 'sale', 'return'], [$in->type, $sale->type, $return->type]);
        $this->assertSame(13, (int) $product->fresh()->stock);
        $this->assertSame(['Karim', '01811111111', $lead->getKey(), $this->admin->getKey(), '1000.00'], [
            $sale->customer_name, $sale->customer_phone, $sale->lead_id, $sale->created_by, (string) $sale->unit_price,
        ]);

        $adjust = $desk->record($product, 'adjust', ['counted' => 9, 'note' => 'Shelf counted'], $this->admin);

        $this->assertSame(['adjustment', -4, 'Shelf counted'], [$adjust->type, $adjust->quantity, $adjust->reason]);
        $this->assertSame(9, (int) $product->fresh()->stock);
    }

    public function test_a_sale_never_takes_the_stock_below_zero(): void
    {
        $product = $this->product(stock: 2);

        try {
            app(StockDeskService::class)->record($product, 'sale', ['quantity' => 3], $this->admin);
            $this->fail('A sale of more than the stock was saved.');
        } catch (ValidationException) {
            // expected
        }

        $this->assertSame(2, (int) $product->fresh()->stock);
        $this->assertSame(0, StockMovement::query()->where('type', 'sale')->count());
    }

    public function test_a_count_correction_needs_a_note_and_a_real_difference(): void
    {
        $product = $this->product(stock: 4);
        $desk = app(StockDeskService::class);

        foreach ([['counted' => 2], ['counted' => 4, 'note' => 'Counted'], ['counted' => -1, 'note' => 'x']] as $input) {
            try {
                $desk->record($product, 'adjust', $input, $this->admin);
                $this->fail('A wrong count correction was saved.');
            } catch (ValidationException) {
                // expected
            }
        }

        $this->assertSame(0, StockMovement::query()->where('type', 'adjustment')->count());
    }

    public function test_the_website_sales_role_sells_but_does_not_receive_or_correct(): void
    {
        $sales = $this->staff('website_sales');
        $product = $this->product(stock: 5);
        $desk = app(StockDeskService::class);

        $this->assertTrue($desk->canRecord($sales, 'sale'));
        $this->assertTrue($desk->canRecord($sales, 'return'));
        $this->assertFalse($desk->canRecord($sales, 'in'));
        $this->assertFalse($desk->canRecord($sales, 'adjust'));

        $this->expectException(ValidationException::class);
        $desk->record($product, 'in', ['quantity' => 5], $sales);
    }

    public function test_staff_are_told_once_when_the_stock_falls_to_the_low_stock_level(): void
    {
        $product = $this->product(stock: 6, reorderLevel: 3);
        $desk = app(StockDeskService::class);
        $alerts = fn (): int => $this->admin->fresh()->notifications()->get()->filter(fn ($n) => ($n->data['alert_kind'] ?? null) === 'inventory.low_stock')->count();

        $desk->record($product, 'sale', ['quantity' => 2], $this->admin); // 4: still above
        $this->assertSame(0, $alerts());

        $desk->record($product, 'sale', ['quantity' => 1], $this->admin); // 3: crossed
        $this->assertSame(1, $alerts());

        $desk->record($product, 'sale', ['quantity' => 1], $this->admin); // 2: already low
        $this->assertSame(1, $alerts());

        $desk->record($product, 'in', ['quantity' => 10], $this->admin); // back up
        $desk->record($product, 'sale', ['quantity' => 10], $this->admin); // 2 again: crossed again
        $this->assertSame(2, $alerts());
    }

    public function test_a_product_without_a_low_stock_level_sends_no_alert(): void
    {
        $product = $this->product(stock: 1, reorderLevel: 0);

        app(StockDeskService::class)->record($product, 'sale', ['quantity' => 1], $this->admin);

        $this->assertSame(0, $this->admin->fresh()->notifications()->count());
    }

    public function test_the_ledger_uses_dhaka_days_and_hides_goods_in_from_sales_staff(): void
    {
        $product = $this->product(stock: 50);
        $desk = app(StockDeskService::class);

        // 2026-12-10 23:30 in Dhaka is 17:30 UTC: it belongs to the 10th, not the 11th.
        $this->travelTo(CarbonImmutable::parse('2026-12-10 23:30', StockDeskService::TIMEZONE));
        $desk->record($product, 'sale', ['quantity' => 2, 'unit_price' => 100], $this->admin);
        $this->travelTo(CarbonImmutable::parse('2026-12-11 00:30', StockDeskService::TIMEZONE));
        $desk->record($product, 'sale', ['quantity' => 3, 'unit_price' => 100], $this->admin);
        $desk->record($product, 'in', ['quantity' => 7, 'unit_price' => 60], $this->admin);

        $tenth = $desk->ledgerQuery('2026-12-10', '2026-12-10', 'sale', $this->admin);
        $this->assertSame(['entries' => 1, 'units' => 2, 'amount' => 200.0], $desk->ledgerTotals($tenth));

        $eleventh = $desk->ledgerQuery('2026-12-11', '2026-12-11', 'all', $this->admin);
        $this->assertSame(2, $eleventh->count());

        $sales = $this->staff('website_sales');
        $this->assertSame(['sale'], $desk->ledgerQuery('2026-12-11', '2026-12-11', 'all', $sales)->pluck('type')->all());
        $this->assertSame(['sale'], $desk->ledgerQuery('2026-12-11', '2026-12-11', 'purchase', $sales)->pluck('type')->unique()->values()->all());
    }

    public function test_the_summary_counts_returns_and_shows_profit_only_when_every_cost_is_known(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-11 12:00', StockDeskService::TIMEZONE));
        $known = $this->product(stock: 20, cost: 60, name: 'Panel');
        $desk = app(StockDeskService::class);

        $desk->record($known, 'sale', ['quantity' => 4, 'unit_price' => 100], $this->admin);
        $desk->record($known, 'return', ['quantity' => 1, 'unit_price' => 100], $this->admin);

        $summary = $desk->summary($this->admin);
        $this->assertSame(400.0, $summary['today']['amount']);
        $this->assertSame(300.0, $summary['month']['amount']);
        $this->assertSame(3, $summary['month']['units']);
        $this->assertSame(120.0, $summary['month']['profit']); // 300 - (240 - 60)
        $this->assertSame(17 * 60.0, $summary['stock_value']);
        $this->assertSame('Panel', $summary['top_selling'][0]['name']);
        $this->assertCount(7, $summary['last_7_days']);
        $this->assertSame('2026-12-11', $summary['last_7_days'][6]['date']);

        // A product sold with no buying price: no profit.
        $unknown = $this->product(stock: 5, cost: 0, name: 'Cable');
        $desk->record($unknown, 'sale', ['quantity' => 1, 'unit_price' => 50], $this->admin);
        $this->assertNull($desk->summary($this->admin)['month']['profit']);

        // People who may not edit products see neither profit nor stock value.
        $sales = $this->staff('website_sales');
        $forSales = $desk->summary($sales);
        $this->assertNull($forSales['month']['profit']);
        $this->assertNull($forSales['stock_value']);
    }

    public function test_the_page_opens_for_stock_viewers_and_records_a_sale(): void
    {
        $product = $this->product(stock: 5);
        $sales = $this->staff('website_sales');
        $this->actingAs($sales);

        $this->get(StockDesk::getUrl())->assertOk()->assertSee('Stock desk');

        Livewire::test(StockDesk::class)
            ->assertActionVisible('desk_sale')
            ->assertActionHidden('desk_in')
            ->assertActionHidden('desk_adjust')
            ->callAction('desk_sale', data: ['product_id' => $product->getKey(), 'quantity' => 2, 'unit_price' => 500, 'customer_name' => 'Karim'])
            ->assertHasNoActionErrors();

        $this->assertSame(3, (int) $product->fresh()->stock);
        $this->assertSame($sales->getKey(), StockMovement::query()->where('type', 'sale')->sole()->created_by);

        $blogWriter = $this->staff('blog_writer');
        $this->actingAs($blogWriter)->get(StockDesk::getUrl())->assertForbidden();
    }

    protected function product(int $stock, int $reorderLevel = 0, float $cost = 0, string $name = 'Solar inverter'): Product
    {
        $product = Product::query()->create([
            'name' => $name,
            'sku' => 'SKU-'.uniqid(),
            'price' => 1000,
            'sale_price' => 1000,
            'cost_price' => $cost,
            'stock' => 0,
            'unit' => 'pcs',
            'reorder_level' => $reorderLevel,
            'vat_rate' => 0,
            'is_active' => true,
            'status' => Product::STATUS_AVAILABLE,
        ]);

        if ($stock > 0) {
            StockMovement::query()->create(['product_id' => $product->getKey(), 'type' => 'opening', 'quantity' => $stock, 'note' => 'Test stock']);
        }

        return $product->fresh();
    }

    protected function staff(string $role): User
    {
        $this->assertTrue(UserRole::query()->where('slug', $role)->exists() || array_key_exists($role, User::ROLES));
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->syncWithoutDetaching([$this->company->getKey() => ['role' => $role, 'is_default' => true]]);

        return $user;
    }
}
