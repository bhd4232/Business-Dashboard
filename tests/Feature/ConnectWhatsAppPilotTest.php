<?php

namespace Tests\Feature;

use App\Filament\Pages\ConnectWhatsAppBusinessApp;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/** Connect WhatsApp Business App pilot: compact credentials/connect cards. */
class ConnectWhatsAppPilotTest extends TestCase
{
    use RefreshDatabase;

    private function company(): Company
    {
        $company = Company::query()->create([
            'name' => 'Connect Pilot Co',
            'slug' => 'connect-pilot-co',
            'invoice_prefix' => 'CNP',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);

        return $company;
    }

    public function test_connect_page_uses_compact_cards_and_connect_state(): void
    {
        $this->company();
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        Livewire::test(ConnectWhatsAppBusinessApp::class)
            ->set('settings.app_id', '123456789')
            ->set('settings.config_id', 'config-abc')
            ->set('settings.verify_token', 'verify-xyz')
            ->set('settings.has_app_secret', true)
            ->set('settings.ready', true)
            ->assertOk()
            ->assertSeeHtml('zz-connect-wa-page')
            ->assertSeeHtml('zz-connect-wa-card')
            ->assertSeeHtml('zz-connect-wa-fields')
            ->assertSeeHtml('zz-connect-wa-label')
            ->assertSeeHtml('zz-connect-wa-number')
            ->assertSee(__('Ready to connect'));
    }

    public function test_connect_page_labels_work_in_bangla(): void
    {
        $this->company();
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        $this->app->setLocale('bn');

        Livewire::test(ConnectWhatsAppBusinessApp::class)
            ->assertOk()
            ->assertSee(__('Connect WhatsApp Business App'))
            ->assertSee(__('Meta App Credentials'))
            ->assertSee(__('Meta App ID'))
            ->assertSee(__('Webhook Verify Token'))
            ->assertSee(__('Save settings'));

        $this->app->setLocale('en');
    }

    public function test_connect_page_layout_is_scoped_to_the_page(): void
    {
        $view = File::get(resource_path('views/filament/pages/connect-whats-app-business-app.blade.php'));
        $theme = File::get(resource_path('css/filament/admin/theme.css'));

        $this->assertStringContainsString('class="zz-connect-wa-page"', $view);
        $this->assertStringContainsString('zz-connect-wa-fields', $view);
        $this->assertStringContainsString('zz-connect-wa-number', $view);
        $this->assertStringContainsString('.zz-connect-wa-fields {', $theme);
        $this->assertStringContainsString('.zz-connect-wa-label {', $theme);
        $this->assertStringContainsString('.zz-connect-wa-actions .fi-btn,', $theme);
    }
}
