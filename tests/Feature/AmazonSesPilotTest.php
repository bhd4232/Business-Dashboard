<?php

namespace Tests\Feature;

use App\Filament\Pages\AmazonSes;
use App\Models\Company;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/** Amazon SES pilot: compact cards, checklist and identity/suppression lists. */
class AmazonSesPilotTest extends TestCase
{
    use RefreshDatabase;

    private function companyWithSite(): Company
    {
        $company = Company::query()->create([
            'name' => 'SES Pilot Co',
            'slug' => 'ses-pilot-co',
            'invoice_prefix' => 'SESP',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);
        StorefrontSetting::withoutGlobalScopes()->create([
            'company_id' => $company->getKey(),
            'site_type' => StorefrontSetting::SITE_BLADE,
            'notification_credentials' => [
                'mail_host' => 'email-smtp.ap-southeast-1.amazonaws.com',
                'mail_username' => 'AKIASMTP',
                'mail_password' => 'x',
                'mail_encryption' => '',
                'mail_from_address' => 'hello@shop.test',
            ],
        ]);

        return $company;
    }

    private function overview(): array
    {
        return [
            'account' => ['max_24h' => 50000, 'sent_24h' => 12480, 'sending_enabled' => true, 'sandbox' => false, 'max_rate' => 14, 'enforcement' => 'HEALTHY'],
            'identities' => [
                ['name' => 'shop.test', 'verification' => 'SUCCESS', 'type' => 'DOMAIN', 'dns_records' => [], 'own' => true],
                ['name' => 'otherco.example', 'verification' => 'PENDING', 'type' => 'DOMAIN', 'dns_records' => [], 'own' => false],
            ],
            'suppressed' => [['email' => 'old@example.test', 'reason' => 'BOUNCE', 'since' => '2 days ago']],
            'tracking' => ['enabled' => true, 'config_set' => 'crm-email-events', 'url' => 'https://example.test/hook', 'confirmed' => true],
            'from_address' => 'hello@shop.test',
            'from_domain' => 'shop.test',
            'smtp_is_ses' => true,
            'errors' => [],
        ];
    }

    public function test_amazon_ses_uses_compact_cards_and_lists(): void
    {
        $this->companyWithSite();
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        Livewire::test(AmazonSes::class)
            ->set('overview', $this->overview())
            ->set('loaded', true)
            ->assertOk()
            ->assertSeeHtml('zz-ses-page')
            ->assertSeeHtml('zz-ses-card')
            ->assertSeeHtml('zz-ses-check-main')
            ->assertSeeHtml('zz-ses-account')
            ->assertSeeHtml('zz-ses-list')
            ->assertSeeHtml('zz-ses-list-item')
            ->assertSee('otherco.example')
            ->assertSee('old@example.test');
    }

    public function test_amazon_ses_labels_work_in_bangla(): void
    {
        $this->companyWithSite();
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        $this->app->setLocale('bn');

        Livewire::test(AmazonSes::class)
            ->set('overview', $this->overview())
            ->set('loaded', true)
            ->assertOk()
            ->assertSee(__('Amazon SES'))
            ->assertSee(__('Is email set up properly?'))
            ->assertSee(__('2. Your Amazon SES account'))
            ->assertSee(__('3. Domains and addresses that may send'));

        $this->app->setLocale('en');
    }

    public function test_amazon_ses_layout_is_scoped_to_the_page(): void
    {
        $view = File::get(resource_path('views/filament/pages/amazon-ses.blade.php'));
        $theme = File::get(resource_path('css/filament/admin/theme.css'));

        $this->assertStringContainsString('class="zz-ses-page"', $view);
        $this->assertStringContainsString('zz-ses-card', $view);
        $this->assertStringContainsString('<x-info-tip :text="$item[\'hint\']" />', $view);
        $this->assertStringContainsString('.zz-ses-list-item {', $theme);
        $this->assertStringContainsString('.zz-ses-check-main {', $theme);
        $this->assertStringContainsString('.zz-ses-account .zz-use-bignum {', $theme);
    }
}
