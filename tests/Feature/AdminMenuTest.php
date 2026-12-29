<?php

namespace Tests\Feature;

use App\Filament\Clusters\Settings;
use App\Filament\Pages\AiInboxReport;
use App\Filament\Pages\AllFigures;
use App\Filament\Pages\CourierMerchantDashboard;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\EmailInbox;
use App\Filament\Pages\ImageProviderSettings;
use App\Filament\Pages\Inbox;
use App\Filament\Pages\Integrations;
use App\Filament\Pages\InvestorPortalSettings;
use App\Filament\Pages\ReleaseNotes;
use App\Filament\Pages\StockDesk;
use App\Filament\Resources\AgreementTemplates\AgreementTemplateResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\UserRoles\UserRoleResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Search\AdminSearchProvider;
use App\Http\Middleware\SetAdminLocale;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyContext;
use App\Support\MailApp;
use App\Support\Menu\AdminMenu;
use App\Support\Menu\MenuSection;
use Filament\Clusters\Cluster;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The short admin menu (owner approved the redesign mockup 2026-12-26): one sidebar entry per section, its pages as
 * tabs on the page, settings screens as cards on one Settings page. Addresses and permissions did not change.
 */
class AdminMenuTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_admin_page_has_one_place_in_the_menu(): void
    {
        $panel = Filament::getPanel('admin');
        $registered = array_values(array_filter(
            [...$panel->getResources(), ...$panel->getPages()],
            fn (string $class): bool => ! is_subclass_of($class, Cluster::class),
        ));

        $placed = [];

        foreach (AdminMenu::sections() as $section) {
            foreach ($section->tabs as $tab) {
                array_push($placed, ...$tab->pages);
            }
        }

        $this->assertSame([], array_values(array_diff($registered, $placed, AdminMenu::OUTSIDE_THE_MENU)), 'Add these pages to App\Support\Menu\AdminMenu.');
        $this->assertSame([], array_values(array_diff($placed, $registered)), 'These menu entries are not admin pages.');
        $this->assertSame([], array_keys(array_filter(array_count_values($placed), fn (int $count): bool => $count > 1)), 'Listed twice.');
    }

    public function test_every_menu_word_has_a_bangla_translation(): void
    {
        $bn = json_decode(file_get_contents(lang_path('bn.json')), true);
        $words = [];

        foreach (AdminMenu::sections() as $section) {
            array_push($words, $section->label, ...array_filter([$section->group]));
            array_push($words, ...array_map(fn ($tab): string => $tab->label, $section->tabs));
        }

        $this->assertSame([], array_values(array_unique(array_filter($words, fn (string $word): bool => ! isset($bn[$word])))));
    }

    public function test_the_sidebar_has_one_entry_for_each_section(): void
    {
        // The reseller pages show only for a company that has the reseller module on.
        Company::defaultCompany()->forceFill(['reseller_module_enabled' => true])->save();
        $this->signIn('super_admin');

        $groups = Filament::getPanel('admin')->getNavigation();
        $menu = [];

        foreach ($groups as $group) {
            /** @var NavigationGroup $group */
            $menu[(string) $group->getLabel()] = array_map(fn (NavigationItem $item): string => $item->getLabel(), array_values([...$group->getItems()]));
        }

        $this->assertSame(['', 'Daily work', 'Money and accounts', 'Online', ''], array_map(fn ($group): string => (string) $group->getLabel(), array_values($groups)));
        $this->assertSame(['Home'], array_map(fn (NavigationItem $item): string => $item->getLabel(), array_values([...array_values($groups)[0]->getItems()])));
        $this->assertSame(['Inbox', 'Sales', 'Delivery', 'Products & stock', 'Purchasing'], $menu['Daily work']);
        $this->assertSame(['Accounts', 'Reports', 'Investors'], $menu['Money and accounts']);
        $this->assertSame(['Website', 'Marketing', 'Resellers'], $menu['Online']);
        $this->assertSame(['Settings'], array_map(fn (NavigationItem $item): string => $item->getLabel(), array_values([...array_values($groups)[4]->getItems()])));
    }

    public function test_a_user_sees_only_the_sections_and_tabs_they_may_open(): void
    {
        $this->signIn('sales_staff');

        $this->assertTrue(AdminMenu::isListed(OrderResource::class));
        $this->assertFalse(AdminMenu::isListed(UserResource::class));
        $this->assertSame([], AdminMenu::sectionItems(AdminMenu::section('investors')));
        $this->assertArrayHasKey(ReleaseNotes::class, AdminMenu::sectionItems(AdminMenu::section('settings')));
        $this->assertArrayNotHasKey(UserResource::class, AdminMenu::sectionItems(AdminMenu::section('settings')));

        $labels = [];

        foreach (Filament::getPanel('admin')->getNavigation() as $group) {
            foreach ($group->getItems() as $item) {
                $labels[] = $item->getLabel();
            }
        }

        $this->assertContains('Sales', $labels);
        $this->assertContains('Settings', $labels);
        $this->assertNotContains('Investors', $labels);
        $this->assertNotContains('Purchasing', $labels);
    }

    public function test_a_page_shows_the_tabs_of_its_section_with_its_own_tab_marked(): void
    {
        $html = $this->open(OrderResource::getUrl('index'));

        $this->assertSame(['Orders', 'Customers', 'Quotations', 'Payments'], $this->tabs($html, 'section'));
        $this->assertSame(['Orders'], $this->tabs($html, 'section', active: true));
        $this->assertSame([], $this->tabs($html, 'page'));
        // The breadcrumb names the menu section, not the module folder of the address.
        $this->assertMatchesRegularExpression('#fi-breadcrumbs-item-label[^>]*>\s*Sales\s*<#', $html);
    }

    public function test_a_tab_with_several_pages_shows_them_under_the_section_tabs(): void
    {
        $html = $this->open(StockDesk::getUrl());

        $this->assertSame(['Stock'], $this->tabs($html, 'section', active: true));
        $this->assertSame(['Stock desk', 'Stock by warehouse', 'Stock Movement', 'Transfer history'], $this->tabs($html, 'page'));
        $this->assertSame(['Stock desk'], $this->tabs($html, 'page', active: true));
    }

    public function test_a_page_opened_from_another_page_keeps_that_tab_marked(): void
    {
        $this->assertSame(['Integrations'], $this->tabs($this->open(ImageProviderSettings::getUrl()), 'page', active: true));
        $this->assertSame(['Users'], $this->tabs($this->open(UserRoleResource::getUrl('index')), 'page', active: true));
    }

    public function test_the_courier_pages_are_tabs_under_courier(): void
    {
        $html = $this->open(CourierMerchantDashboard::getUrl());

        $this->assertSame(['Courier'], $this->tabs($html, 'section', active: true));
        $this->assertSame(['Dashboard', 'Bookings', 'Returns', 'Payments', 'Status Logs', 'Webhook Logs'], $this->tabs($html, 'page'));
        $this->assertSame(['Dashboard'], $this->tabs($html, 'page', active: true));
    }

    public function test_the_home_page_has_a_tab_for_all_figures(): void
    {
        $html = $this->open(Dashboard::getUrl());

        $this->assertStringContainsString('data-zz-section-tabs', $html);
        $this->assertStringContainsString(AllFigures::getUrl(), $html);
    }

    public function test_the_settings_page_lists_the_settings_screens_in_cards(): void
    {
        $html = $this->open(Settings::getUrl());

        foreach (['Company', 'Users & security', 'Connections', 'Chat & AI', 'Email', 'Delivery, resellers, investors', 'App & system', 'Help'] as $card) {
            $this->assertStringContainsString(e($card), $html);
        }

        $this->assertStringContainsString('href="'.UserResource::getUrl('index').'"', $html);
        $this->assertStringContainsString('href="'.ReleaseNotes::getUrl().'"', $html);
    }

    public function test_the_settings_page_opens_for_staff_with_what_they_may_open(): void
    {
        $html = $this->open(Settings::getUrl(), 'sales_staff');

        $this->assertStringContainsString('href="'.ReleaseNotes::getUrl().'"', $html);
        $this->assertStringNotContainsString('href="'.UserResource::getUrl('index').'"', $html);
    }

    public function test_the_menu_reads_in_bangla(): void
    {
        $html = $this->open(OrderResource::getUrl('index'), locale: 'bn');

        $this->assertContains('কাস্টমার', $this->tabs($html, 'section'));
        $this->assertStringContainsString('প্রতিদিনের কাজ', $html);
    }

    public function test_a_company_on_ims_gets_one_investors_link_to_the_ims_office(): void
    {
        $company = Company::defaultCompany();
        $company->forceFill(['ims_enabled' => true, 'ims_domain' => 'menu-ims.test'])->save();
        $this->signIn('super_admin', $company->fresh());
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $investors = collect(Filament::getPanel('admin')->getNavigation())
            ->flatMap(fn (NavigationGroup $group): array => [...$group->getItems()])
            ->first(fn (NavigationItem $item): bool => $item->getLabel() === 'Investments (IMS office)');

        $this->assertNotNull($investors);
        $this->assertTrue($investors->shouldOpenUrlInNewTab());
        $this->assertStringContainsString('menu-ims.test/office', $investors->getUrl());

        $settings = AdminMenu::sectionItems(AdminMenu::section('settings'));
        $this->assertSame('IMS domain settings', $settings[InvestorPortalSettings::class]->getLabel());
        $this->assertArrayNotHasKey(AgreementTemplateResource::class, $settings);
    }

    public function test_search_finds_pages_by_english_name_bangla_name_and_section(): void
    {
        $this->signIn('super_admin');

        $this->assertContains('Email inbox', AdminMenu::searchPages('email inbox')->pluck('title'));
        $this->assertContains(AiInboxReport::getUrl(), AdminMenu::searchPages('Chat & AI')->pluck('url'));
        $this->assertSame('Sales', AdminMenu::searchPages('Customers')->first()['details']);

        app()->setLocale('bn');
        $this->assertContains(OrderResource::getUrl('index'), AdminMenu::searchPages('অর্ডার')->pluck('url'));
        $this->assertContains(OrderResource::getUrl('index'), AdminMenu::searchPages('Orders')->pluck('url'));
    }

    public function test_the_search_box_shows_matching_pages_first(): void
    {
        $this->signIn('super_admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $results = app(AdminSearchProvider::class)->getResults('Inbox');

        $this->assertSame('Pages', $results->getCategories()->keys()->first());
        $this->assertContains(Inbox::getUrl(), collect($results->getCategories()->first())->pluck('url'));
        $this->assertSame(AdminSearchProvider::class, Filament::getPanel('admin')->getGlobalSearchProvider()::class);
    }

    public function test_the_mail_app_finds_only_the_email_pages(): void
    {
        $this->signIn('super_admin');
        request()->headers->set('User-Agent', MailApp::USER_AGENT_TOKEN.'/1.0');

        $urls = AdminMenu::searchPages('email')->pluck('url');

        $this->assertContains(EmailInbox::getUrl(), $urls);
        $this->assertNotContains(OrderResource::getUrl('index'), AdminMenu::searchPages('order')->pluck('url'));
    }

    public function test_the_sections_are_the_ones_of_the_approved_design(): void
    {
        $this->assertSame(
            ['home', 'inbox', 'sales', 'delivery', 'products', 'purchasing', 'accounts', 'reports', 'investors', 'website', 'marketing', 'resellers', 'settings'],
            array_map(fn (MenuSection $section): string => $section->key, AdminMenu::sections()),
        );
    }

    private function signIn(string $role, ?Company $company = null): User
    {
        $company ??= Company::defaultCompany();
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->sync([$company->getKey() => ['role' => $role, 'is_default' => true]]);
        app(CompanyContext::class)->set($company);
        $this->actingAs($user);

        return $user;
    }

    /** One request per test: Filament keeps the built menu for the rest of the process. */
    private function open(string $url, string $role = 'super_admin', string $locale = 'en'): string
    {
        $this->signIn($role);

        return $this->withSession([
            'current_company_id' => Company::defaultCompany()->getKey(),
            SetAdminLocale::SESSION_KEY => $locale,
        ])->get($url)->assertOk()->getContent();
    }

    /**
     * The names in one row of tabs ("section" or "page"), only the marked one with $active.
     *
     * @return list<string>
     */
    private function tabs(string $html, string $level, bool $active = false): array
    {
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="utf-8">'.$html);
        $xpath = new \DOMXPath($document);
        $marked = $active ? '[contains(concat(" ", normalize-space(@class), " "), " fi-active ")]' : '';
        $names = [];

        foreach ($xpath->query("//nav[@data-zz-tab-level='{$level}']/a{$marked}/span[contains(@class, 'fi-tabs-item-label')]") as $label) {
            $names[] = trim($label->textContent);
        }

        return $names;
    }
}
