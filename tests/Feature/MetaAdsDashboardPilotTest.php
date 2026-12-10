<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\MetaAdAccount;
use App\Models\MetaAdCampaign;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MetaAdsDashboardPilotTest extends TestCase
{
    use RefreshDatabase;

    public function test_meta_ads_dashboard_uses_the_compact_page_layer_and_kpi_grid(): void
    {
        $company = Company::query()->create([
            'name' => 'Ads Dashboard Pilot Co', 'slug' => 'ads-dashboard-pilot-co', 'invoice_prefix' => 'ADP',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);
        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($user)->withSession(['current_company_id' => $company->getKey()]);

        $account = MetaAdAccount::query()->create([
            'company_id' => $company->getKey(),
            'name' => 'Pilot Ads Account',
            'credentials' => ['app_id' => 'x', 'app_secret' => 'x', 'access_token' => 'x', 'ad_account_id' => '111'],
            'currency' => 'USD',
            'is_active' => true,
        ]);
        MetaAdCampaign::query()->create([
            'company_id' => $company->getKey(),
            'meta_ad_account_id' => $account->getKey(),
            'meta_id' => 'pilot-1',
            'name' => 'Pilot Campaign',
            'status' => 'ACTIVE',
            'effective_status' => 'ACTIVE',
            'spend' => 100,
            'impressions' => 1000,
            'clicks' => 20,
            'ctr' => 2,
            'cpc' => 5,
        ]);

        $this->get('/admin/ads/meta-ads-dashboard?accountId='.$account->getKey())
            ->assertOk()
            ->assertSee('zz-meta-ads-page', false)
            ->assertSee('Pilot Campaign')
            ->assertSee('Spend')
            ->assertSee('Daily Budget');
    }
}
