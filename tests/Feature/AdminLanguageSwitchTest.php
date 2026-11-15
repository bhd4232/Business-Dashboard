<?php

namespace Tests\Feature;

use App\Http\Middleware\SetAdminLocale;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 4.0 of docs/info-icon-instructions-plan.md: the ERP admin has an
 * English / বাংলা switch in the user menu; English is the default.
 */
class AdminLanguageSwitchTest extends TestCase
{
    use RefreshDatabase;

    private function signIn(): void
    {
        $company = Company::query()->create([
            'name' => 'Lang Co', 'slug' => 'lang-co', 'domain' => 'lang-switch.example.test',
            'domain_verified' => true, 'invoice_prefix' => 'LNG', 'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ])->fresh();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]))
            ->withSession(['current_company_id' => $company->getKey()]);
        app(CompanyContext::class)->set($company);
    }

    public function test_english_is_the_default(): void
    {
        $this->signIn();

        $html = $this->get('/admin/investments/investor-groups/create')->assertOk()->getContent();

        $this->assertStringContainsString('zz-language-switch', $html);
        $this->assertStringContainsString('English', $html);
        $this->assertStringContainsString('Bangla', $html);
        $this->assertStringContainsString('admin/language/en', $html);
        $this->assertStringContainsString('admin/language/bn', $html);
        $this->assertSame('en', app()->getLocale());
    }

    public function test_the_switch_keeps_the_choice_in_the_session_and_returns_to_the_page(): void
    {
        $this->signIn();

        $this->from('/admin/investments/investor-groups/create')
            ->get('/admin/language/bn')
            ->assertRedirect('/admin/investments/investor-groups/create')
            ->assertSessionHas(SetAdminLocale::SESSION_KEY, 'bn');
    }

    public function test_the_admin_reads_in_bangla_after_the_switch_and_back_in_english(): void
    {
        $this->signIn();

        $html = $this->withSession([SetAdminLocale::SESSION_KEY => 'bn'])
            ->get('/admin/investments/investor-groups/create')->assertOk()->getContent();

        $this->assertStringContainsString('zz-language-switch', $html);
        $this->assertStringContainsString('ইংরেজি', $html);
        $this->assertStringContainsString('বাংলা', $html);
        // Both languages stay in the switch, so there is always a way back to English.
        $this->assertStringContainsString('admin/language/en', $html);
        $this->assertStringContainsString('admin/language/bn', $html);
        $this->assertSame('bn', app()->getLocale());

        $this->get('/admin/language/en')->assertSessionHas(SetAdminLocale::SESSION_KEY, 'en');
    }

    public function test_an_unknown_language_is_not_found(): void
    {
        $this->signIn();

        $this->get('/admin/language/fr')->assertNotFound();
    }
}
