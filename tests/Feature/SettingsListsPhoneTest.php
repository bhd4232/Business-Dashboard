<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\CompanyContext;
use App\Support\AuditLabels;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsListsPhoneTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Settings Phone Co', 'slug' => 'settings-phone-co', 'invoice_prefix' => 'SPC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);
        $user = User::factory()->create(['name' => 'Owner Person', 'role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($user)->withSession(['current_company_id' => $this->company->getKey()]);
        app()->setLocale('bn');
    }

    public function test_the_settings_lists_give_each_row_a_phone_card(): void
    {
        foreach ([
            '/admin/company-management/companies' => 'Settings Phone Co',
            '/admin/settings/users' => 'Owner Person',
            '/admin/settings/user-roles' => null,
            '/admin/settings/audit-logs' => null,
        ] as $url => $title) {
            $response = $this->get($url)->assertOk()->assertSee('zz-card-list-page', false);

            if ($title !== null) {
                $response->assertSee('zz-rcard', false)->assertSee($title);
            }
        }
    }

    public function test_the_audit_log_names_the_action_and_the_record_in_bangla(): void
    {
        app(AuditLogService::class)->record('two_factor_reset', $this->company);

        $this->get('/admin/settings/audit-logs')
            ->assertOk()
            ->assertSee(__('Two-step verification reset'))
            ->assertSee(__('Company'))
            ->assertDontSee('two_factor_reset');
    }

    public function test_an_action_without_its_own_words_still_reads_as_words(): void
    {
        app()->setLocale('en');

        $this->assertSame('Brand New Action', AuditLabels::action('brand_new.action'));
    }
}
