<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdsLandingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_ads_cluster_root_renders_the_module_launcher(): void
    {
        $company = Company::query()->create([
            'name' => 'Ads Landing Co',
            'slug' => 'ads-landing-co',
            'domain' => 'ads-landing.example.com',
            'invoice_prefix' => 'ALC',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);

        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);

        $this->actingAs($user)
            ->withSession(['current_company_id' => $company->getKey()])
            ->get('/admin/ads')
            ->assertOk()
            ->assertSee('zz-ads-landing')
            ->assertSee('Meta Ads Dashboard')
            ->assertSee('Ad Accounts')
            ->assertSee('AI Assistant')
            ->assertSee('Events Manager')
            ->assertSee('New Campaign')
            ->assertSee('/admin/ads/meta-ads-dashboard', false);
    }
}
