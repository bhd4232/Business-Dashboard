<?php

namespace Tests\Feature;

use App\Filament\Pages\CompanySettings;
use App\Filament\Pages\Documentation;
use App\Filament\Resources\Companies\Pages\ListCompanies;
use App\Filament\Resources\Companies\Pages\ViewCompany;
use App\Models\Company;
use App\Models\DocumentationArticle;
use App\Models\DocumentationCategory;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CompanyGeneralDocsPilotTest extends TestCase
{
    use RefreshDatabase;

    public function test_companies_list_uses_the_list_layer_with_status_tabs_and_record_cards(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $company = $admin->defaultCompany();
        $inactive = Company::query()->create([
            'name' => 'Inactive Company',
            'slug' => 'inactive-company',
            'invoice_prefix' => 'INA',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => false,
        ]);

        $this->actingAs($admin);
        app(CompanyContext::class)->all();

        $component = Livewire::test(ListCompanies::class)
            ->assertSeeHtml('zz-list-page')
            ->assertCanSeeTableRecords([$company, $inactive])
            ->assertSeeHtml('zz-co-card');

        $tabs = $component->instance()->getTabs();

        $this->assertSame(['all', 'active', 'inactive'], array_keys($tabs));
        $this->assertSame('2', (string) $tabs['all']->getBadge());
        $this->assertSame('1', (string) $tabs['active']->getBadge());
        $this->assertSame('1', (string) $tabs['inactive']->getBadge());
    }

    public function test_company_view_renders_the_company_dossier(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $company = $admin->defaultCompany();
        $company->forceFill(['dashboard_color' => '#2563EB'])->save();

        $this->actingAs($admin)
            ->get(ViewCompany::getUrl(['record' => $company]))
            ->assertOk()
            ->assertSee('zz-co-dossier', false)
            ->assertSee('Company Profile')
            ->assertSee($company->name)
            ->assertSee($company->invoice_prefix)
            ->assertSee('#2563EB')
            ->assertSee('Contact')
            ->assertSee('Registration')
            ->assertSee('Storefront');
    }

    public function test_company_settings_shows_the_identity_band_and_section_index(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $company = $admin->defaultCompany();
        app(CompanyContext::class)->set($company);

        $this->actingAs($admin)
            ->withSession(['current_company_id' => $company->getKey()])
            ->get(CompanySettings::getUrl())
            ->assertOk()
            ->assertSee('zz-co-settings-shell', false)
            ->assertSee('On this page')
            ->assertSee('Business Profile')
            ->assertSee('Branding')
            ->assertSee('Invoice Settings')
            ->assertSee('Shipping Zones')
            ->assertSee('#zz-co-profile', false)
            ->assertSee('#zz-co-shipping', false);
    }

    public function test_documentation_page_renders_the_guide_reader(): void
    {
        $user = User::factory()->create(['role' => 'manager', 'is_active' => true]);

        $category = DocumentationCategory::query()->create([
            'name' => 'Orders',
            'sort_order' => 1,
        ]);

        DocumentationArticle::query()->create([
            'documentation_category_id' => $category->getKey(),
            'title' => 'How to create an order',
            'content' => '<p>Step one...</p>',
            'is_published' => true,
        ]);

        $this->actingAs($user);

        Livewire::test(Documentation::class)
            ->assertSeeHtml('zz-doc-shell')
            ->assertSeeHtml('zz-doc-rail')
            ->assertSee('Browse guides')
            ->assertSee('Guide library')
            ->assertSee('How to create an order')
            ->assertSee('Orders');
    }

    public function test_admin_dashboard_groups_the_widgets_under_the_desk_band(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        app(CompanyContext::class)->set($admin->defaultCompany());

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertSee('zz-desk-hero', false)
            ->assertSee('Business desk')
            ->assertSee('Money today')
            ->assertSee('The last six months')
            ->assertSee('Top performers')
            ->assertSee('Customer health')
            ->assertSee('Needs attention')
            ->assertSee('Operations')
            ->assertSee('Quick links');
    }

    public function test_the_pilot_styles_are_in_the_admin_theme(): void
    {
        $theme = file_get_contents(resource_path('css/filament/admin/theme.css'));

        $this->assertIsString($theme);
        $this->assertStringContainsString('.zz-co-dossier', $theme);
        $this->assertStringContainsString('.zz-doc-shell', $theme);
        $this->assertStringContainsString('.zz-desk-hero', $theme);
        $this->assertStringContainsString('.fi-resource-companies.zz-list-page', $theme);
    }
}
