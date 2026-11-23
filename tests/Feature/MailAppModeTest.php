<?php

namespace Tests\Feature;

use App\Filament\Pages\AmazonSes;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\EmailDelivery;
use App\Filament\Pages\EmailInbox;
use App\Filament\Pages\EmailInboxSettings;
use App\Filament\Pages\EmailTemplates;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Livewire\AdminBottomNavigation;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyContext;
use App\Support\MailApp;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\Feature\Concerns\BuildsEmailInbox;
use Tests\TestCase;

/**
 * Mail app mode (docs/mail-android-app-plan.md, step 2): a request from ZamZam Mail — the staff email Android app,
 * known by `ZamZamMail` in its User-Agent — gets the email pages only. Other admin pages send the user back to the
 * inbox, and the sidebar lists the email pages alone. Every other browser, and the ERP app, are untouched.
 */
class MailAppModeTest extends TestCase
{
    use BuildsEmailInbox;
    use RefreshDatabase;

    private const MAIL_APP = 'Mozilla/5.0 (Linux; Android 14; Pixel 8 Build/UQ1A; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/126.0 Mobile Safari/537.36 ZamZamMail/1.0';

    private const ERP_APP = 'Mozilla/5.0 (Linux; Android 14; Pixel 8 Build/UQ1A; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/126.0 Mobile Safari/537.36';

    private Company $company;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        URL::forceScheme('https');
        $this->company = $this->makeCompany('Mail App Co', 'mail-app-co');
        app(CompanyContext::class)->set($this->company);
        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
    }

    private function asMailApp(): static
    {
        return $this->withHeader('User-Agent', self::MAIL_APP);
    }

    public function test_the_mail_app_is_known_by_its_user_agent_only(): void
    {
        $mail = request()->duplicate();
        $mail->headers->set('User-Agent', self::MAIL_APP);
        $erp = request()->duplicate();
        $erp->headers->set('User-Agent', self::ERP_APP);

        $this->assertTrue(MailApp::isRequest($mail));
        $this->assertFalse(MailApp::isRequest($erp));
    }

    public function test_the_mail_app_opens_every_email_page(): void
    {
        $this->actingAs($this->admin);

        foreach ([EmailInbox::class, EmailInboxSettings::class, EmailDelivery::class, EmailTemplates::class, AmazonSes::class] as $page) {
            $this->asMailApp()->get($page::getUrl())->assertOk();
        }
    }

    public function test_the_mail_app_is_sent_back_to_the_inbox_from_other_admin_pages(): void
    {
        $this->actingAs($this->admin);

        $this->asMailApp()->get(Dashboard::getUrl())->assertRedirect(EmailInbox::getUrl());
        $this->asMailApp()->get(OrderResource::getUrl('index'))->assertRedirect(EmailInbox::getUrl());
        $this->asMailApp()->get(CustomerResource::getUrl('index'))->assertRedirect(EmailInbox::getUrl());
    }

    public function test_the_erp_app_and_browsers_still_open_every_page(): void
    {
        $this->actingAs($this->admin);

        $this->withHeader('User-Agent', self::ERP_APP)->get(Dashboard::getUrl())->assertOk();
        $this->withHeader('User-Agent', self::ERP_APP)->get(OrderResource::getUrl('index'))->assertOk();
        $this->withHeader('User-Agent', self::ERP_APP)->get(EmailInbox::getUrl())->assertOk();
    }

    public function test_a_guest_in_the_mail_app_still_reaches_the_sign_in_page(): void
    {
        $this->asMailApp()->get(Dashboard::getUrl())->assertRedirect(Filament::getPanel('admin')->getLoginUrl());
        $this->asMailApp()->get(Filament::getPanel('admin')->getLoginUrl())->assertOk();
    }

    public function test_the_mail_app_keeps_the_profile_and_the_helper_addresses_open(): void
    {
        $this->assertTrue(MailApp::allowsPath('admin/profile'));
        $this->assertTrue(MailApp::allowsPath('admin/company/switch'));
        $this->assertTrue(MailApp::allowsPath('admin/notifications/open'));
        $this->assertTrue(MailApp::allowsPath('admin/push-devices'));
        $this->assertTrue(MailApp::allowsPath('admin/app-updates/sync'));
        $this->assertTrue(MailApp::allowsPath('admin/email-attachments/5/download'));
        $this->assertTrue(MailApp::allowsPath('admin/crm/email'));
        $this->assertTrue(MailApp::allowsPath('admin/crm/email-templates'));

        $this->assertFalse(MailApp::allowsPath('admin'));
        $this->assertFalse(MailApp::allowsPath('admin/orders'));
        $this->assertFalse(MailApp::allowsPath('admin/crm/customers'));
        // A longer name that only starts like an email page is not an email page.
        $this->assertFalse(MailApp::allowsPath('admin/crm/emailish'));

        $this->actingAs($this->admin);
        $this->asMailApp()->get('/admin/profile')->assertOk();
    }

    public function test_the_mail_app_sidebar_lists_the_email_pages_only(): void
    {
        $this->actingAs($this->admin);
        request()->headers->set('User-Agent', self::MAIL_APP);

        $this->assertSame(
            ['Email inbox', 'Email inbox settings', 'Email delivery', 'Email Templates', 'Amazon SES'],
            $this->sidebarLabels(),
        );
    }

    public function test_the_mail_app_sidebar_hides_the_settings_pages_from_staff_without_that_permission(): void
    {
        $staff = User::factory()->create(['role' => 'viewer', 'is_active' => true]);
        $staff->companies()->sync([$this->company->getKey() => ['role' => 'viewer', 'is_default' => true]]);
        $this->actingAs($staff);
        request()->headers->set('User-Agent', self::MAIL_APP);

        $labels = $this->sidebarLabels();

        $this->assertNotContains('Email inbox settings', $labels);
        $this->assertNotContains('Email delivery', $labels);
        $this->assertNotContains('Amazon SES', $labels);

        if (! EmailInboxSettings::canAccess()) {
            $this->asMailApp()->get(EmailInboxSettings::getUrl())->assertForbidden();
        }
    }

    public function test_the_mail_app_bottom_bar_has_inbox_search_compose_and_settings(): void
    {
        $this->actingAs($this->admin);
        // First, because Livewire's test headers stay set once given.
        // The ERP app keeps its own bar.
        $erp = Livewire::test(AdminBottomNavigation::class)->html();
        $this->assertStringContainsString('data-bottom-nav="orders"', $erp);
        $this->assertStringNotContainsString('data-mail-bottom-nav', $erp);

        $header = ['User-Agent' => self::MAIL_APP];

        $html = Livewire::withHeaders($header)->test(AdminBottomNavigation::class)->html();

        foreach (['inbox', 'search', 'compose', 'settings'] as $tab) {
            $this->assertStringContainsString('data-bottom-nav="'.$tab.'"', $html);
        }
        $this->assertStringContainsString('data-mail-bottom-nav', $html);
        $this->assertStringNotContainsString('data-bottom-nav="orders"', $html);
        $this->assertStringNotContainsString('data-quick-create-menu', $html);
    }

    public function test_the_mail_app_bar_has_a_company_switch_for_staff_with_several_companies(): void
    {
        // The top bar's company dropdown is hidden on a phone, so the bar must carry the switch.
        $this->actingAs($this->admin);
        $this->makeCompany('Second Mail Co', 'second-mail-co');

        $html = Livewire::withHeaders(['User-Agent' => self::MAIL_APP])->test(AdminBottomNavigation::class)->html();

        $this->assertStringContainsString('data-mail-bottom-nav', $html);
        $this->assertStringContainsString('data-bottom-nav="company"', $html);
        $this->assertStringContainsString('zz-company-sheet', $html);
        $this->assertStringContainsString('Second Mail Co', $html);
        $this->assertStringContainsString('name="company_id" value="all"', $html);
        $this->assertStringContainsString(route('admin.company.switch'), $html);
    }

    public function test_the_mail_app_bar_of_staff_without_settings_access_has_four_equal_tabs_and_no_settings(): void
    {
        // Sales staff may reply (crm.manage) but not manage settings. With two companies the bar is Inbox, Search, Compose
        // and Company: four tabs of the same width, no Settings tab, and the Settings page is closed to them.
        $second = $this->makeCompany('Second Mail Co', 'second-mail-co');
        $staff = User::factory()->create(['role' => 'sales_staff', 'is_active' => true]);
        $staff->companies()->sync([
            $this->company->getKey() => ['role' => 'sales_staff', 'is_default' => true],
            $second->getKey() => ['role' => 'sales_staff', 'is_default' => false],
        ]);
        $this->actingAs($staff);
        app(CompanyContext::class)->set($this->company);

        $html = Livewire::withHeaders(['User-Agent' => self::MAIL_APP])->test(AdminBottomNavigation::class)->html();

        foreach (['inbox', 'search', 'compose', 'company'] as $tab) {
            $this->assertStringContainsString('data-bottom-nav="'.$tab.'"', $html);
        }
        $this->assertStringNotContainsString('data-bottom-nav="settings"', $html);
        // Every tab sits in a cell that takes an equal share of the bar, so nothing is left as a gap.
        $this->assertSame(4, substr_count($html, '<li class="flex flex-1 justify-center">'));
        $this->asMailApp()->get(EmailInboxSettings::getUrl())->assertForbidden();
    }

    public function test_the_mail_app_bar_has_no_company_switch_for_staff_with_one_company(): void
    {
        $staff = User::factory()->create(['role' => 'viewer', 'is_active' => true]);
        $staff->companies()->sync([$this->company->getKey() => ['role' => 'viewer', 'is_default' => true]]);
        $this->actingAs($staff);
        app(CompanyContext::class)->set($this->company);

        $html = Livewire::withHeaders(['User-Agent' => self::MAIL_APP])->test(AdminBottomNavigation::class)->html();

        $this->assertStringContainsString('data-mail-bottom-nav', $html);
        $this->assertStringNotContainsString('data-bottom-nav="company"', $html);
        $this->assertStringNotContainsString('zz-company-sheet', $html);
    }

    public function test_the_mail_app_bar_takes_taps_itself(): void
    {
        // .zz-bottom-nav is pointer-events: none (the ERP dock turns taps back on). The mail bar has no dock, so without its
        // own rule every tap on it, the Company button included, fell through to the page (seen on a phone 2026-11-16).
        $css = (string) file_get_contents(resource_path('css/filament/admin/theme.css'));

        $this->assertMatchesRegularExpression('/\.zz-bottom-nav\[data-mail-bottom-nav\]\s*\{[^}]*pointer-events:\s*auto/', $css);
    }

    public function test_the_mail_app_inbox_keeps_its_header_and_bottom_bar(): void
    {
        // The ERP's phone full-screen Email mode hides the top bar and the bottom bar. ZamZam Mail is email only, so it keeps both.
        $css = (string) file_get_contents(resource_path('css/filament/admin/theme.css'));

        $this->assertStringContainsString('body:has(.zz-mail-page):not(:has([data-mail-bottom-nav])) .fi-topbar', $css);
        $this->assertStringContainsString('body:has(.zz-mail-page):not(:has([data-mail-bottom-nav])) .zz-bottom-nav-root', $css);
        $this->assertDoesNotMatchRegularExpression('/^\s*body:has\(\.zz-mail-page\) \.(fi-topbar|zz-bottom-nav-root)/m', $css);
        $this->assertMatchesRegularExpression('/body:has\(\[data-mail-bottom-nav\]\) \.zz-mail-exit\s*\{\s*display:\s*none/', $css);
        // Fits any screen: pinned to the real edges, not a 100dvh sum (that left a gap on a real phone).
        $this->assertMatchesRegularExpression('/body:has\(\[data-mail-bottom-nav\]\) \.zz-mail-page \.zz-mail\s*\{[^}]*position:\s*fixed[^}]*bottom:\s*0/', $css);
    }

    public function test_the_mail_app_compose_window_stays_between_the_header_and_the_bottom_bar(): void
    {
        // The compose window is fixed inside the (fixed) mailbox, so it paints under the header and the bar: left at
        // inset: 0 its title row and its Send / attach / discard row were hidden (2026-11-18 phone screenshot).
        $css = (string) file_get_contents(resource_path('css/filament/admin/theme.css'));

        $this->assertMatchesRegularExpression('/body:has\(\[data-mail-bottom-nav\]\) \.zz-mail-composer,\s*body:has\(\[data-mail-bottom-nav\]\) \.zz-mail-cust\.is-open\s*\{[^}]*top:\s*calc\(4rem \+ 1px\)[^}]*bottom:\s*0[^}]*padding-bottom:\s*calc\(3\.4rem \+ env\(safe-area-inset-bottom/', $css);
        $this->assertMatchesRegularExpression('/body:has\(\[data-mail-bottom-nav\]\) \.zz-mail-qr-pop\s*\{[^}]*bottom:\s*calc\(3\.4rem/', $css);
    }

    public function test_the_compose_and_search_tabs_open_the_inbox_ready_to_type(): void
    {
        $this->actingAs($this->admin);
        $this->makeMailbox($this->company, 'info@mail-app.test');

        Livewire::withQueryParams(['do' => 'search'])->test(EmailInbox::class)->assertSet('focusSearch', true)->assertSeeHtml('autofocus');

        $compose = Livewire::withQueryParams(['do' => 'compose'])->test(EmailInbox::class);
        $this->assertNotNull($compose->get('composeId'));
        $compose->assertSeeHtml('zz-mail-composer');
    }

    public function test_the_sidebar_is_unchanged_outside_the_mail_app(): void
    {
        $this->actingAs($this->admin);
        request()->headers->set('User-Agent', self::ERP_APP);

        $this->assertGreaterThan(5, count($this->sidebarLabels()));
    }

    /**
     * Every label the sidebar draws: group items and their children.
     *
     * @return list<string>
     */
    private function sidebarLabels(): array
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $labels = [];

        /** @var NavigationGroup $group */
        foreach (Filament::getPanel('admin')->getNavigation() as $group) {
            /** @var NavigationItem $item */
            foreach ($group->getItems() as $item) {
                $labels[] = $item->getLabel();

                foreach ($item->getChildItems() as $child) {
                    $labels[] = $child->getLabel();
                }
            }
        }

        return $labels;
    }
}
