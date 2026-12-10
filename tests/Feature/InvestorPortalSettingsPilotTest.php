<?php

namespace Tests\Feature;

use App\Filament\Pages\InvestorPortalSettings;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InvestorPortalSettingsPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Portal Settings Co',
            'slug' => 'portal-settings-'.uniqid(),
            'domain' => 'portal-settings.example.test',
            'invoice_prefix' => 'PS'.random_int(100, 999),
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
            'investor_portal_enabled' => false,
        ]);
        app(CompanyContext::class)->set($this->company);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
    }

    public function test_the_settings_page_uses_cards_and_the_header_save_action(): void
    {
        Livewire::test(InvestorPortalSettings::class)
            ->assertOk()
            ->assertSeeHtml('zz-pf-card')
            ->assertSee('Investor portal')
            ->assertSee('Save changes')
            ->assertActionVisible('saveChanges')
            ->set('data.investor_portal_enabled', true)
            ->callAction('saveChanges')
            ->assertHasNoActionErrors();

        $this->assertTrue($this->company->fresh()->investor_portal_enabled);
    }
}
