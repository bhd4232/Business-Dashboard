<?php

namespace Tests\Feature;

use App\Filament\Resources\StorefrontSettings\StorefrontSettingResource;
use App\Models\Company;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontSettingsPilotTest extends TestCase
{
    use RefreshDatabase;

    public function test_storefront_settings_list_and_form_use_the_compact_layout(): void
    {
        $this->withoutVite();

        $company = Company::query()->create([
            'name' => 'Storefront Settings Co',
            'slug' => 'storefront-settings-co',
            'domain' => 'settings.example.test',
            'domain_verified' => true,
            'invoice_prefix' => 'SSC',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);

        $setting = StorefrontSetting::query()->create([
            'company_id' => $company->getKey(),
            'site_type' => StorefrontSetting::SITE_BLADE,
            'storefront_theme' => 'builtin',
            'homepage_template' => 'default',
            'is_published' => true,
            'customer_accounts_enabled' => true,
            'meta_title' => 'Settings Store',
            'meta_description' => 'Storefront settings test.',
            'whatsapp_number' => '+8801700000000',
        ]);

        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($admin)->withSession(['current_company_id' => $company->getKey()]);

        $this->get(StorefrontSettingResource::getUrl('index'))
            ->assertOk()
            ->assertSee(__('Storefront Settings'))
            ->assertSee('Storefront Settings Co')
            ->assertSee('zz-list-page', false)
            ->assertSee('zz-setting-card', false)
            ->assertSee(__('New site'));

        $this->get(StorefrontSettingResource::getUrl('create'))
            ->assertOk()
            ->assertSee(__('New site'))
            ->assertSee('zz-storefront-settings-page', false)
            ->assertSee(__('Create'));

        $this->get(StorefrontSettingResource::getUrl('edit', ['record' => $setting]))
            ->assertOk()
            ->assertSee(__('Save changes'))
            ->assertSee('zz-storefront-settings-page', false);
    }
}
