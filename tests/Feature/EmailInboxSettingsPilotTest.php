<?php

namespace Tests\Feature;

use App\Filament\Pages\EmailInboxSettings;
use App\Models\EmailLabel;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Concerns\BuildsEmailInbox;
use Tests\TestCase;

/** Email inbox settings pilot: compact sections and phone-friendly actions. */
class EmailInboxSettingsPilotTest extends TestCase
{
    use BuildsEmailInbox;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $company = $this->makeCompany('Settings Pilot Co', 'settings-pilot-co');
        app(CompanyContext::class)->set($company);
        $this->makeSite($company);
        $this->makeMailbox($company, 'support@shop.test', 'Sadia', 'Support');
        EmailLabel::query()->create(['company_id' => $company->getKey(), 'name' => 'Support', 'color' => 'blue']);
        Auth::login(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
    }

    public function test_email_inbox_settings_use_compact_sections_and_phone_actions(): void
    {
        Livewire::test(EmailInboxSettings::class)
            ->assertOk()
            ->assertSee(__('Connection'))
            ->assertSee(__('Sending'))
            ->assertSee(__('Mailbox'))
            ->assertSeeHtml('zz-mail-settings-page')
            ->assertSeeHtml('zz-mail-settings')
            ->assertSeeHtml('zz-mail-settings-save')
            ->assertSeeHtml('zz-mail-settings-row-actions');
    }

    public function test_email_inbox_settings_labels_work_in_bangla(): void
    {
        $this->app->setLocale('bn');

        Livewire::test(EmailInboxSettings::class)
            ->assertOk()
            ->assertSee(__('Email inbox settings'))
            ->assertSee(__('Connection'))
            ->assertSee(__('Mailbox'))
            ->assertSee(__('Save changes'));

        $this->app->setLocale('en');
    }

    public function test_email_inbox_settings_layout_is_scoped_to_the_page(): void
    {
        $view = File::get(resource_path('views/filament/pages/email-inbox-settings.blade.php'));
        $theme = File::get(resource_path('css/filament/admin/theme.css'));

        $this->assertStringContainsString('class="zz-mail-settings-page"', $view);
        $this->assertStringContainsString('class="zz-mail-settings"', $view);
        $this->assertStringContainsString('zz-mail-settings-row-actions', $view);
        $this->assertStringContainsString('.zz-mail-settings {', $theme);
        $this->assertStringContainsString('.zz-mail-settings-page .fi-section:not(.fi-section-not-contained) > .fi-section-header {', $theme);
        $this->assertStringContainsString('.zz-mail-settings-save .fi-btn {', $theme);
    }
}
