<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportsPilotTest extends TestCase
{
    use RefreshDatabase;

    public function test_reports_page_uses_the_compact_page_layer_and_two_up_phone_kpis(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/admin/reports/reports?report_type=low-stock')
            ->assertOk()
            ->assertSee('zz-reports-page', false)
            ->assertSee('reports-kpis', false)
            ->assertSee('Report Filters')
            ->assertSee('Low Stock Report')
            ->assertSee('SKU');
    }
}
