<?php

namespace Tests\Feature;

use App\Filament\Clusters\Crm;
use App\Filament\Clusters\Settings;
use App\Filament\Pages\AmazonSes;
use App\Filament\Pages\EmailDelivery;
use App\Filament\Pages\EmailInbox;
use App\Filament\Pages\EmailInboxSettings;
use App\Filament\Pages\EmailTemplates;
use App\Filament\Pages\Integrations;
use App\Filament\Resources\EmailLogs\EmailLogResource;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyContext;
use App\Support\Menu\AdminMenu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\Feature\Concerns\BuildsEmailInbox;
use Tests\TestCase;

/**
 * The email pages in the menu (owner request 2026-11-04 kept them together; the menu redesign of 2026-12-26 puts the
 * inbox under Inbox → Email and the four set-up pages in the Email card of Settings). Their addresses stayed under
 * /admin/crm, and the old Settings addresses still lead to them.
 */
class EmailsMenuTest extends TestCase
{
    use BuildsEmailInbox;
    use RefreshDatabase;

    private Company $company;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        URL::forceScheme('https');
        $this->company = $this->makeCompany('Menu Co', 'menu-co');
        app(CompanyContext::class)->set($this->company);
        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
    }

    public function test_the_email_pages_keep_their_addresses_and_integrations_stays_in_settings(): void
    {
        $pages = [EmailInbox::class, EmailInboxSettings::class, EmailDelivery::class, EmailTemplates::class, AmazonSes::class];

        foreach ($pages as $index => $page) {
            $this->assertSame(Crm::class, $page::getCluster(), $page);
            $this->assertSame($index + 1, $page::getNavigationSort(), $page);
        }

        $this->assertSame(Settings::class, Integrations::getCluster());
        $this->assertSame(Settings::class, EmailLogResource::getCluster(), 'The Email Log stays a tab of Settings → Logs.');
    }

    public function test_the_mail_is_in_the_inbox_and_its_set_up_in_one_settings_card(): void
    {
        [$section, $tab] = AdminMenu::locate(EmailInbox::class);
        $this->assertSame(['inbox', 'Email'], [$section->key, $tab->label]);

        foreach ([EmailInboxSettings::class, EmailDelivery::class, EmailTemplates::class, AmazonSes::class] as $page) {
            [$section, $tab] = AdminMenu::locate($page);
            $this->assertSame(['settings', 'Email'], [$section->key, $tab->label], $page);
        }
    }

    public function test_the_inbox_shows_the_unread_mail_count_and_staff_see_only_the_pages_they_may_open(): void
    {
        $mailbox = $this->makeMailbox($this->company, 'info@shop.test');
        $staff = User::factory()->create(['role' => 'sales_staff', 'is_active' => true]);
        $staff->companies()->attach($this->company->getKey(), ['role' => 'sales_staff', 'is_default' => true]);
        $this->received('One', mailbox: $mailbox);
        $this->received('Two', mailbox: $mailbox);

        Auth::login($staff);

        $items = AdminMenu::sectionItems(AdminMenu::section('inbox'));
        $this->assertSame('2', $items[EmailInbox::class]->getBadge());

        $card = AdminMenu::sectionItems(AdminMenu::section('settings'));
        $this->assertArrayNotHasKey(EmailDelivery::class, $card, 'Settings pages need the settings permission.');
        $this->assertArrayNotHasKey(AmazonSes::class, $card);
    }

    public function test_the_old_settings_addresses_lead_to_the_pages_in_crm(): void
    {
        $this->actingAs($this->admin);

        foreach (['email-inbox', 'email-delivery', 'email-templates', 'amazon-ses'] as $page) {
            $this->get("/admin/settings/{$page}")->assertStatus(301)->assertRedirect("/admin/crm/{$page}");
        }

        $this->get('/admin/settings/email-inbox?mailbox=7')->assertRedirect('/admin/crm/email-inbox?mailbox=7');
        $this->assertSame(url('/admin/crm/email-inbox'), EmailInboxSettings::getUrl());
        $this->get('/admin/settings/email-logs')->assertOk();
    }
}
