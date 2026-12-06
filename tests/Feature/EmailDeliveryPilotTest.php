<?php

namespace Tests\Feature;

use App\Filament\Pages\EmailDelivery;
use App\Models\Company;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/** Email delivery pilot: compact site/provider cards around the existing usage report. */
class EmailDeliveryPilotTest extends TestCase
{
    use RefreshDatabase;

    private function companyWithSite(): Company
    {
        $company = Company::query()->create([
            'name' => 'Delivery Pilot Co',
            'slug' => 'delivery-pilot-co',
            'invoice_prefix' => 'DPT',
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
                'email_free_limit' => 3000,
                'email_price_per_1000' => '0.1',
            ],
        ]);

        return $company;
    }

    public function test_email_delivery_uses_compact_site_and_provider_cards(): void
    {
        $this->companyWithSite();
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        Livewire::test(EmailDelivery::class)
            ->assertOk()
            ->assertSee('Cloudflare Email Sending')
            ->assertSeeHtml('zz-delivery-page')
            ->assertSeeHtml('zz-delivery-site-card')
            ->assertSeeHtml('zz-delivery-provider-card')
            ->assertSeeHtml('zz-delivery-about-card')
            ->assertSeeHtml('zz-use');
    }

    public function test_email_delivery_labels_work_in_bangla(): void
    {
        $this->companyWithSite();
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        $this->app->setLocale('bn');

        Livewire::test(EmailDelivery::class)
            ->assertOk()
            ->assertSee(__('Email delivery'))
            ->assertSee(__('Email usage'))
            ->assertSee(__('Free monthly limit'))
            ->assertSee(__('About this service'));

        $this->app->setLocale('en');
    }

    public function test_email_delivery_layout_is_scoped_to_the_page(): void
    {
        $view = File::get(resource_path('views/filament/pages/email-delivery.blade.php'));
        $theme = File::get(resource_path('css/filament/admin/theme.css'));

        $this->assertStringContainsString('class="zz-delivery-page"', $view);
        $this->assertStringContainsString('zz-delivery-site-card', $view);
        $this->assertStringContainsString('zz-delivery-provider-card', $view);
        $this->assertStringContainsString('.zz-delivery {', $theme);
        $this->assertStringContainsString('.zz-delivery-page .zz-delivery-provider-card', $theme);
    }
}
