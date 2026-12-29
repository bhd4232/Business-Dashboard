<?php

namespace Tests\Feature;

use App\Filament\Pages\StockDesk;
use App\Filament\Pages\WarehouseStockReport;
use App\Http\Middleware\SetAdminLocale;
use App\Models\Company;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CompanyContext;
use App\Support\LocalTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The four stock pages on a phone: the ledger's cards, the screen language in numbers and dates, the pinned sale. */
class StockPagesPhoneTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();

        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->company = $admin->defaultCompany();
        app(CompanyContext::class)->set($this->company);
        $this->actingAs($admin)->withSession(['current_company_id' => $this->company->getKey(), SetAdminLocale::SESSION_KEY => 'bn']);

        $this->product = Product::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Desk Lamp', 'sku' => 'LAMP-1',
            'sale_price' => 500, 'price' => 500, 'stock' => 0, 'reorder_level' => 25, 'is_active' => true,
            'status' => Product::STATUS_AVAILABLE,
        ]);

        StockMovement::query()->create([
            'company_id' => $this->company->getKey(), 'warehouse_id' => Warehouse::defaultIdForCompany($this->company->getKey()),
            'product_id' => $this->product->getKey(), 'type' => 'adjustment', 'quantity' => 12, 'reason' => 'Counted',
            'created_at' => now(),
        ]);
    }

    public function test_the_stock_desk_ledger_is_cards_and_the_sale_stays_a_button(): void
    {
        $this->get(StockDesk::getUrl())
            ->assertOk()
            ->assertSee('zz-card-list-page', false)
            ->assertSee('zz-rcard', false)
            ->assertSee('পরিমাণ: +১২')
            ->assertSee('১ টি এন্ট্রি · ১২ পিস')
            ->assertSee('data-header-pinned', false);
    }

    public function test_the_warehouse_cards_say_only_what_is_unusual(): void
    {
        $this->get(WarehouseStockReport::getUrl())
            ->assertOk()
            ->assertSee('রিঅর্ডার লেভেল: ২৫')
            ->assertDontSee('zz-stock-report-card-status', false);
    }

    public function test_a_movement_card_writes_its_date_and_change_in_the_screen_language(): void
    {
        $movement = StockMovement::query()->sole();

        $this->get('/admin/inventory/stock-movements')
            ->assertOk()
            ->assertSee('+১২')
            ->assertSee(LocalTime::dateTime($movement->created_at))
            ->assertDontSee($movement->created_at->format('d M Y H:i'));

        $this->get('/admin/inventory/stock-movements/'.$movement->getKey())->assertOk()->assertSee('+১২');
    }
}
