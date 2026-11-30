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
use Filament\Navigation\NavigationItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\Feature\Concerns\BuildsEmailInbox;
use Tests\TestCase;

/**
 * CRM → Emails (owner request 2026-11-04): every email page sits in one collapsible row of the CRM menu, one after the
 * other, instead of being spread over CRM and Settings. Integrations stays in Settings; the Email Log stays a tab of
 * Settings → Logs. The old Settings addresses still lead to the pages.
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

    /** @return list<NavigationItem> */
    private function crmChildren(): array
    {
        return array_values(Crm::getNavigationItems()[0]->getChildItems());
    }

    /** @return list<string> */
    private function labels(array $items): array
    {
        return array_map(fn (NavigationItem $item): string => $item->getLabel(), $items);
    }

    public function test_the_email_pages_belong_to_crm_in_their_order_and_integrations_stays_in_settings(): void
    {
        $pages = [EmailInbox::class, EmailInboxSettings::class, EmailDelivery::class, EmailTemplates::class, AmazonSes::class];

        foreach ($pages as $index => $page) {
            $this->assertSame(Crm::class, $page::getCluster(), $page);
            $this->assertSame('Emails', $page::clusterSubmenu(), $page);
            $this->assertSame($index + 1, $page::getNavigationSort(), $page);
        }

        $this->assertSame(Settings::class, Integrations::getCluster());
        $this->assertSame(Settings::class, EmailLogResource::getCluster(), 'The Email Log stays a tab of Settings → Logs.');
    }

    public function test_the_crm_menu_has_one_emails_row_followed_by_the_pages_one_after_another(): void
    {
        Auth::login($this->admin);

        $labels = $this->labels($this->crmChildren());
        $row = array_search('Emails', $labels, true);

        $this->assertIsInt($row);
        $this->assertSame(1, count(array_keys($labels, 'Emails', true)));
        $this->assertSame(
            ['Email inbox', 'Email inbox settings', 'Email delivery', 'Email Templates', 'Amazon SES'],
            array_slice($labels, $row + 1, 5),
        );

        foreach (['Email inbox', 'Email inbox settings', 'Email delivery', 'Email Templates', 'Amazon SES'] as $page) {
            $this->assertSame(1, count(array_keys($labels, $page, true)), "{$page} is listed once.");
        }

        $this->assertNotContains('Email', $labels, 'The inbox is "Email inbox" now.');
    }

    public function test_the_row_opens_and_closes_the_pages_and_carries_the_attributes_the_sidebar_script_uses(): void
    {
        Auth::login($this->admin);

        $items = $this->crmChildren();
        $row = $items[array_search('Emails', $this->labels($items), true)];
        $key = $row->getExtraAttributes()['data-zz-submenu'];

        $this->assertNull($row->getUrl());
        $this->assertNotNull($row->getIcon());
        $this->assertStringContainsString('zz-sidebar-submenu-toggle', $row->getExtraAttributes()['class']);
        $this->assertArrayHasKey('data-zz-sidebar-icon', $row->getExtraAttributes());
        $this->assertStringNotContainsString('zz-sidebar-submenu-open', $row->getExtraAttributes()['class'], 'Closed away from the email pages.');

        $pages = array_filter($items, fn (NavigationItem $item): bool => str_contains($item->getExtraAttributes()['class'] ?? '', 'zz-sidebar-grandchild-item'));

        $this->assertCount(5, $pages);

        foreach ($pages as $page) {
            $this->assertSame($key, $page->getExtraAttributes()['data-zz-submenu']);
            $this->assertNull($page->getGroup());
            $this->assertNotNull($page->getIcon());
            $this->assertStringContainsString('zz-sidebar-child-item', $page->getExtraAttributes()['class']);
            $this->assertStringNotContainsString('zz-sidebar-grandchild-open', $page->getExtraAttributes()['class']);
        }
    }

    public function test_the_row_starts_open_on_an_email_page(): void
    {
        $state = $this->sidebarState($this->openPage(EmailDelivery::getUrl()));

        $this->assertTrue($state['rowOpen']);
        $this->assertSame(5, $state['pages']);
        $this->assertSame(5, $state['pagesOpen']);
        $this->assertSame(['Email delivery'], $state['active']);
    }

    public function test_the_row_starts_closed_on_any_other_page(): void
    {
        $state = $this->sidebarState($this->openPage(Integrations::getUrl()));

        $this->assertFalse($state['rowOpen']);
        $this->assertSame(5, $state['pages']);
        $this->assertSame(0, $state['pagesOpen']);
        $this->assertSame([], $state['active']);
    }

    public function test_the_row_shows_the_unread_mail_count_and_staff_see_only_the_pages_they_may_open(): void
    {
        $mailbox = $this->makeMailbox($this->company, 'info@shop.test');
        $staff = User::factory()->create(['role' => 'sales_staff', 'is_active' => true]);
        $staff->companies()->attach($this->company->getKey(), ['role' => 'sales_staff', 'is_default' => true]);
        $this->received('One', mailbox: $mailbox);
        $this->received('Two', mailbox: $mailbox);

        Auth::login($staff);
        $items = $this->crmChildren();
        $labels = $this->labels($items);
        $row = $items[array_search('Emails', $labels, true)];

        $this->assertSame('2', $row->getBadge());
        $this->assertSame(['Emails', 'Email inbox'], array_slice($labels, array_search('Emails', $labels, true), 2));
        $this->assertNotContains('Email delivery', $labels, 'Settings pages need the settings permission.');
        $this->assertNotContains('Amazon SES', $labels);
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

    /** One request per test: Filament keeps the built menu for the rest of the process. */
    private function openPage(string $url): string
    {
        return $this->actingAs($this->admin)
            ->withSession(['current_company_id' => $this->company->getKey(), 'current_company_selection_explicit' => true])
            ->get($url)
            ->assertOk()
            ->getContent();
    }

    /**
     * What the rendered sidebar says about the Emails row: is it open, how many pages are shown, which page is current.
     *
     * @return array{rowOpen: bool, pages: int, pagesOpen: int, active: list<string>}
     */
    private function sidebarState(string $html): array
    {
        $document = new \DOMDocument;
        @$document->loadHTML($html);
        $xpath = new \DOMXPath($document);
        $has = fn (string $class): string => 'contains(concat(" ", normalize-space(@class), " "), " '.$class.' ")';

        // The sidebar has more than one submenu (Site → Website Content too), so only the Emails group is looked at.
        $emails = '@data-zz-submenu="'.substr(md5(__('Emails')), 0, 8).'"';
        $active = [];

        foreach ($xpath->query("//li[{$has('zz-sidebar-grandchild-item')} and {$emails} and {$has('fi-active')}]//span[{$has('fi-sidebar-item-label')}]") as $label) {
            $active[] = trim($label->textContent);
        }

        return [
            'rowOpen' => $xpath->query("//li[{$has('zz-sidebar-submenu-toggle')} and {$emails} and {$has('zz-sidebar-submenu-open')}]")->length === 1,
            'pages' => $xpath->query("//li[{$has('zz-sidebar-grandchild-item')} and {$emails}]")->length,
            'pagesOpen' => $xpath->query("//li[{$has('zz-sidebar-grandchild-item')} and {$emails} and {$has('zz-sidebar-grandchild-open')}]")->length,
            'active' => $active,
        ];
    }
}
