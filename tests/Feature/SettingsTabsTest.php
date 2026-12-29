<?php

namespace Tests\Feature;

use App\Filament\Pages\CompanySettings;
use App\Filament\Pages\ResellerSettings;
use App\Models\User;
use App\Services\CompanyContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The two longest settings forms are in tabs (2026-12-27); nothing was taken out of them. */
class SettingsTabsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin);
        app(CompanyContext::class)->set($admin->defaultCompany());
    }

    public function test_reseller_settings_has_four_tabs_and_saves_from_one_form(): void
    {
        $page = Livewire::test(ResellerSettings::class)
            ->assertSee(['Module and money', 'Team', 'Website', 'Portal and SMS']);

        // One field from each tab, and the payment channels that moved next to the money rules.
        foreach (['reseller_return_charge', 'reseller_payment_method_ids', 'reseller_team_rate', 'reseller_program_enabled', 'reseller_guide_enabled', 'reseller_announcement'] as $field) {
            $page->assertFormFieldExists($field);
        }

        $page->fillForm(['reseller_return_charge' => 75, 'reseller_team_rate' => 12])
            ->call('save')
            ->assertHasNoFormErrors();
    }

    public function test_company_settings_has_three_tabs_and_reports_a_mistake_on_any_of_them(): void
    {
        $page = Livewire::test(CompanySettings::class)
            ->assertSee(['Profile and brand', 'Invoice and documents', 'Shipping Zones']);

        foreach (['name', 'dashboard_color', 'invoice_prefix', 'purchase_documents.pi_payment_terms', 'shipping.inside'] as $field) {
            $page->assertFormFieldExists($field);
        }

        $page->fillForm(['invoice_prefix' => 'X'])
            ->call('save')
            ->assertHasFormErrors(['invoice_prefix']);
    }
}
