<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListPageDesignTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_orders_list_uses_the_shared_list_page_layer(): void
    {
        $company = Company::query()->create([
            'name' => 'List Co', 'slug' => 'list-co', 'invoice_prefix' => 'LST',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);

        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]))
            ->withSession(['current_company_id' => $company->getKey()]);

        $html = $this->get('/admin/sales/orders')->assertOk()->getContent();

        $this->assertStringContainsString('zz-list-page', $html);

        $theme = (string) file_get_contents(resource_path('css/filament/admin/theme.css'));
        $this->assertStringContainsString('.zz-list-page .fi-tabs', $theme);
        $this->assertStringNotContainsString('.fi-resource-orders.fi-resource-list-records-page .fi-tabs', $theme);
    }
}
