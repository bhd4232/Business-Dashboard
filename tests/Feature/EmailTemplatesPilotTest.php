<?php

namespace Tests\Feature;

use App\Filament\Pages\EmailTemplates;
use App\Models\Company;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/** Email Templates pilot: compact tabs and collapsed message sections. */
class EmailTemplatesPilotTest extends TestCase
{
    use RefreshDatabase;

    private function company(): Company
    {
        $company = Company::query()->create([
            'name' => 'Templates Pilot Co',
            'slug' => 'templates-pilot-co',
            'invoice_prefix' => 'TPL',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);
        StorefrontSetting::withoutGlobalScopes()->create([
            'company_id' => $company->getKey(),
            'site_type' => StorefrontSetting::SITE_BLADE,
            'notification_credentials' => [
                'mail_host' => 'smtp.mx.cloudflare.net',
                'mail_port' => 465,
                'mail_username' => 'u',
                'mail_password' => 'p',
                'mail_encryption' => 'ssl',
                'mail_from_address' => 'info@shop.test',
            ],
        ]);

        return $company;
    }

    public function test_email_templates_use_compact_tabs_and_sections(): void
    {
        $this->company();
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        Livewire::test(EmailTemplates::class)
            ->assertOk()
            ->assertSee(__('Order emails'))
            ->assertSee(__('Order placed'))
            ->assertSeeHtml('zz-templates-page')
            ->assertSeeHtml('zz-templates-form')
            ->assertSeeHtml('zz-templates-save')
            ->assertSeeHtml('fi-tabs');
    }

    public function test_email_templates_labels_work_in_bangla(): void
    {
        $this->company();
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        $this->app->setLocale('bn');

        Livewire::test(EmailTemplates::class)
            ->assertOk()
            ->assertSee(__('Email Templates'))
            ->assertSee(__('Order emails'))
            ->assertSee(__('Subject'))
            ->assertSee(__('Save changes'));

        $this->app->setLocale('en');
    }

    public function test_email_templates_layout_is_scoped_to_the_page(): void
    {
        $view = File::get(resource_path('views/filament/pages/email-templates.blade.php'));
        $theme = File::get(resource_path('css/filament/admin/theme.css'));

        $this->assertStringContainsString('class="zz-templates-page"', $view);
        $this->assertStringContainsString('class="zz-templates-form"', $view);
        $this->assertStringContainsString('class="zz-templates-save"', $view);
        $this->assertStringContainsString('.zz-templates-page .fi-tabs {', $theme);
        $this->assertStringContainsString('.zz-templates-page .fi-tabs-item {', $theme);
        $this->assertStringContainsString('.zz-templates-save .fi-btn {', $theme);
    }
}
