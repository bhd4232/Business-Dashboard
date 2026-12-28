<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\MetaAdAccount;
use App\Models\MetaAdCampaign;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarketingPhoneTest extends TestCase
{
    use RefreshDatabase;

    private function company(): Company
    {
        $company = Company::query()->create([
            'name' => 'Marketing Co', 'slug' => 'marketing-co', 'invoice_prefix' => 'MKT',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);
        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($user)->withSession(['current_company_id' => $company->getKey()]);

        return $company;
    }

    public function test_the_ads_pages_point_to_the_menu_and_offer_no_new_campaign_without_an_account(): void
    {
        $this->company();
        app()->setLocale('bn');

        foreach (['meta-ads-dashboard', 'meta-events-manager', 'meta-ads-ai-assistant'] as $page) {
            $this->get('/admin/ads/'.$page)
                ->assertOk()
                ->assertSee(__('Marketing → More → Ad Accounts'));
        }

        $this->get('/admin/ads/meta-ads-dashboard')->assertDontSee(__('New Campaign'));
    }

    public function test_campaign_rows_read_in_bangla_numbers(): void
    {
        $company = $this->company();
        $account = MetaAdAccount::query()->create([
            'company_id' => $company->getKey(),
            'name' => 'Main shop',
            'credentials' => ['app_id' => 'x', 'app_secret' => 'x', 'access_token' => 'x', 'ad_account_id' => '111'],
            'currency' => 'USD',
            'is_active' => true,
        ]);
        MetaAdCampaign::query()->create([
            'company_id' => $company->getKey(), 'meta_ad_account_id' => $account->getKey(), 'meta_id' => '1',
            'name' => 'Winter', 'status' => 'ACTIVE', 'spend' => 84.5, 'impressions' => 15230, 'clicks' => 412, 'ctr' => 2.7,
        ]);
        app()->setLocale('bn');

        $this->get('/admin/ads/meta-ads-dashboard?accountId='.$account->getKey())
            ->assertOk()
            ->assertSee('১৫,২৩০')
            ->assertSee('৪১২')
            ->assertDontSee('15,230')
            ->assertSee(__('New Campaign'));
    }

    public function test_the_media_pages_keep_their_explanation_in_the_info_icon(): void
    {
        $this->company();

        foreach (['image-generation', 'image-library', 'image-governance', 'video-generation', 'video-library', 'video-governance'] as $page) {
            $response = $this->get('/admin/ai-tools/'.$page)->assertOk();

            $this->assertStringNotContainsString('fi-header-subheading', $response->getContent(), $page);
            $this->assertStringContainsString('fi-info-tip', $response->getContent(), $page);
        }
    }
}
