<?php

namespace Tests\Feature;

use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Widgets\HomeTodo;
use App\Models\Product;
use App\Models\User;
use App\Services\LowStockAlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\InDefaultCompany;
use Tests\TestCase;

class LowStockNotificationTest extends TestCase
{
    use RefreshDatabase;
    use InDefaultCompany;

    public function test_low_stock_alert_service_finds_products_at_reorder_level(): void
    {
        Product::query()->create([
            'name' => 'Low Stock Product',
            'sku' => 'LOW-001',
            'price' => 100,
            'sale_price' => 100,
            'stock' => 2,
            'reorder_level' => 5,
        ]);
        Product::query()->create([
            'name' => 'Healthy Stock Product',
            'sku' => 'OK-001',
            'price' => 100,
            'sale_price' => 100,
            'stock' => 12,
            'reorder_level' => 5,
        ]);

        $alerts = app(LowStockAlertService::class);

        $this->assertTrue($alerts->hasAlerts());
        $this->assertSame(1, $alerts->count());
        $this->assertSame('Low Stock Product', $alerts->products()->first()?->name);
        $this->assertSame('1 product is at or below its reorder level.', $alerts->message());
    }

    public function test_the_home_page_lists_low_stock_as_waiting_work(): void
    {
        $admin = User::factory()->create([
            'role' => 'super_admin',
            'is_active' => true,
        ]);
        $low = Product::query()->create([
            'name' => 'Dashboard Low Stock',
            'sku' => 'LOW-DASH-001',
            'price' => 100,
            'sale_price' => 100,
            'stock' => 1,
            'reorder_level' => 3,
        ]);

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertSee('Products low on stock');

        $row = HomeTodo::rows()['low_stock'];
        $this->assertSame('1', $row['count']);
        parse_str((string) parse_url($row['url'], PHP_URL_QUERY), $query);
        $this->assertSame(['low_stock'], array_keys($query['filters']));

        Livewire::actingAs($admin)->test(ListProducts::class)
            ->filterTable('low_stock')
            ->assertCanSeeTableRecords([$low]);
    }
}
