<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\MetaAdAccount;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MetaAdAccountsPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Meta Ad Account Pilot Co', 'slug' => 'meta-ad-account-pilot-co', 'invoice_prefix' => 'MAP',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);
    }

    private function account(): MetaAdAccount
    {
        return MetaAdAccount::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Pilot Ad Account',
            'credentials' => [
                'app_id' => 'pilot-app',
                'app_secret' => 'pilot-secret',
                'access_token' => 'pilot-token',
                'ad_account_id' => '123456789',
                'page_id' => '100000000001',
            ],
            'currency' => 'USD',
            'is_active' => true,
            'is_default' => true,
        ]);
    }

    public function test_meta_ad_accounts_list_uses_compact_rows_and_phone_cards(): void
    {
        $account = $this->account();

        $this->get('/admin/ads/meta-ad-accounts')
            ->assertOk()
            ->assertSee($account->name)
            ->assertSee('zz-list-page')
            ->assertSee('zz-ad-account-card', false);
    }

    public function test_meta_ad_account_create_and_edit_use_the_open_cards(): void
    {
        $account = $this->account();

        $this->get('/admin/ads/meta-ad-accounts/create')
            ->assertOk()
            ->assertSee('Meta Ads Account')
            ->assertSee('API Credentials')
            ->assertSee('zz-pv zz-pf-card', false);

        $this->get('/admin/ads/meta-ad-accounts/'.$account->getKey().'/edit')
            ->assertOk()
            ->assertSee('Save changes')
            ->assertSee('zz-pv zz-pf-card', false);
    }

    public function test_meta_ad_account_trash_uses_the_shared_card_language(): void
    {
        $account = $this->account();
        $account->delete();

        $this->get('/admin/ads/meta-ad-accounts/trash')
            ->assertOk()
            ->assertSee('zz-list-page')
            ->assertSee('zz-ad-account-card', false)
            ->assertSee('Restore');
    }
}
