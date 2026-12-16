<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Owner request 2026-11-04: below 1024px a page whose header has two or more
 * buttons shows none of them there — they all sit in one three-line menu at the
 * right end of the title row. The override lives in
 * resources/views/vendor/filament-panels/components/header/index.blade.php.
 */
class PageHeaderMobileMenuTest extends TestCase
{
    use RefreshDatabase;

    private function signIn(): void
    {
        $company = Company::query()->create([
            'name' => 'Menu Co', 'slug' => 'menu-co', 'invoice_prefix' => 'MNU',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);
        $this->withSession(['current_company_id' => $company->getKey()]);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
    }

    public function test_a_page_with_several_header_buttons_gets_the_menu_holding_all_of_them(): void
    {
        $this->signIn();

        $html = $this->get(ProductResource::getUrl('index', panel: 'admin'))->assertOk()->getContent();

        $this->assertStringContainsString('zz-header-has-menu', $html);

        $menuStart = strpos($html, 'data-zz-header-menu');
        $this->assertNotFalse($menuStart);

        $menu = substr($html, $menuStart);
        $positions = array_map(
            fn (string $label): int|false => strpos($menu, $label),
            ['Import CSV', 'Sample CSV', 'Bulk Update Stock', 'Export CSV'],
        );

        $this->assertNotContains(false, $positions);
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions);
    }

    public function test_the_orders_import_button_is_called_import_orders(): void
    {
        $this->signIn();

        $html = $this->get(OrderResource::getUrl('index', panel: 'admin'))->assertOk()->getContent();

        $this->assertStringContainsString('Import Orders', $html);
        $this->assertDoesNotMatchRegularExpression('/>\s*Import Nuport orders\s*</', $html);
        $this->assertMatchesRegularExpression('/data-zz-header-menu.*Import Orders/s', $html);
    }

    public function test_a_form_submit_action_stays_a_real_button_outside_the_phone_menu(): void
    {
        $this->signIn();

        $html = $this->get('/admin/company-management/company-settings')->assertOk()->getContent();

        // The real Save changes button keeps its form id and is pinned into the
        // header on a phone; a cloned dropdown item would lose that form id.
        preg_match('/<button[^>]*form="company-settings-form"[^>]*>/s', $html, $saveButton);

        $this->assertNotEmpty($saveButton);
        $this->assertStringContainsString('data-header-pinned', $saveButton[0]);

        $menu = str($html)->after('data-zz-header-menu')->before('</header>')->toString();

        $this->assertStringNotContainsString('Save changes', $menu);
        $this->assertStringContainsString('View companies', $menu);
    }

    public function test_the_phone_floating_save_bar_is_rendered_and_styled(): void
    {
        $this->signIn();

        $html = $this->get('/admin/company-management/company-settings')->assertOk()->getContent();

        $this->assertStringContainsString('data-floating-save', $html);
        $this->assertStringContainsString('data-floating-save-button', $html);

        $theme = (string) file_get_contents(resource_path('css/filament/admin/theme.css'));

        $this->assertStringContainsString('.zz-floating-save', $theme);
        $this->assertStringContainsString('[data-floating-save-source]', $theme);
    }

    public function test_the_upgrade_notice_stacks_between_the_save_bar_and_sheets_and_rings_its_buttons(): void
    {
        $theme = (string) file_get_contents(resource_path('css/filament/admin/theme.css'));

        // Dialogs/sheets (z 35 scrim, z 40 sheet/modal) stay above the notice
        // (z 33) and the floating save bar (z 34); the floating bar stays above
        // the notice.
        $this->assertMatchesRegularExpression('/\.zz-app-upgrade-notice\s*\{[^}]*z-index:\s*33;/s', $theme);
        $this->assertMatchesRegularExpression('/\.zz-floating-save\s*\{[^}]*z-index:\s*34;/s', $theme);

        // With two save-bar buttons (create page) the notice moves up by one
        // button + gap (9.75rem + 3.5rem = 13.25rem) so it never covers the bar.
        $this->assertStringContainsString(
            'body:has(.zz-floating-save.is-visible .zz-floating-save-secondary:not([hidden])) .zz-app-upgrade-notice',
            $theme,
        );
        $this->assertStringContainsString('bottom: calc(13.25rem + env(safe-area-inset-bottom, 0px));', $theme);

        $this->assertStringContainsString('.zz-app-upgrade-notice-primary:focus-visible', $theme);
        $this->assertStringContainsString('.zz-app-upgrade-notice-close:focus-visible', $theme);
    }

    public function test_phone_320_layout_keeps_empty_lists_settings_heroes_and_badges_inside_the_viewport(): void
    {
        $theme = (string) file_get_contents(resource_path('css/filament/admin/theme.css'));

        // Empty list: the empty state is a full-width card after the tabs
        // (order 6), not a flex sibling squeezing the search field.
        $this->assertMatchesRegularExpression(
            '/\.zz-list-page \.fi-ta-empty-state\s*\{[^}]*order:\s*6;[^}]*flex:\s*0 0 100%;/s',
            $theme,
        );

        // Settings shell/heroes stay within the 320px column and long status
        // badges (infolist and section-header) wrap instead of clipping.
        $this->assertMatchesRegularExpression(
            '/\.zz-set-shell\s*\{[^}]*grid-template-columns:\s*minmax\(0, 1fr\);/s',
            $theme,
        );
        $this->assertStringContainsString('.zz-set-shell > *', $theme);
        $this->assertStringContainsString('.zz-set-page .fi-in-text-item .fi-badge', $theme);
        $this->assertStringContainsString('.zz-set-page .fi-section-header .fi-badge', $theme);
        $this->assertStringContainsString('.zz-set-page .fi-section-header-after-ctn', $theme);
    }

    public function test_the_floating_save_bar_also_watches_the_livewire_state_of_selects_and_toggles(): void
    {
        // Owner report 2026-11-28: choosing an e-mail mailbox (a Select) or flipping a Toggle on the user edit page
        // never brought the bar up, because those fields fire no input / change event. The bar must read the
        // page's Livewire `data` and look again after a click or a markup change in the form.
        $this->signIn();

        $html = $this->get('/admin/company-management/company-settings')->assertOk()->getContent();

        $this->assertStringContainsString("\$get('data')", $html);
        $this->assertStringContainsString('livewireState', $html);
        $this->assertStringContainsString('new MutationObserver(scheduleUpdate)', $html);
    }

    public function test_a_create_page_offers_save_and_create_another_on_the_floating_bar(): void
    {
        $this->signIn();

        $html = $this->get('/admin/sales/customers/create')->assertOk()->getContent();

        $this->assertStringContainsString('data-create-another="true"', $html);
        $this->assertStringContainsString('data-floating-save-another', $html);
        $this->assertStringContainsString('Save and create another', $html);
    }

    public function test_the_storefront_settings_header_keeps_its_own_menu(): void
    {
        $this->signIn();

        $html = $this->get('/admin/storefront/storefront-settings/create')->assertOk()->getContent();

        $this->assertStringNotContainsString('data-zz-header-menu', $html);
        $this->assertStringContainsString('zz-storefront-settings-mobile-nav', $html);
    }

    public function test_the_menu_is_phone_only_in_the_theme_css(): void
    {
        $theme = (string) file_get_contents(resource_path('css/filament/header-menu.css'));

        // One shared stylesheet, imported by both the admin and the reseller portal theme.
        foreach (['admin', 'reseller'] as $panel) {
            $this->assertStringContainsString("@import '../header-menu.css';", (string) file_get_contents(resource_path("css/filament/{$panel}/theme.css")));
        }

        $this->assertMatchesRegularExpression('/\.zz-header-menu\s*\{\s*display:\s*none;/', $theme);
        $this->assertMatchesRegularExpression('/@media \(max-width: 1023px\)\s*\{\s*\.fi-header\.zz-header-has-menu\s*\{[^}]*flex-direction:\s*row/s', $theme);
        $this->assertMatchesRegularExpression('/\.fi-header\.zz-header-has-menu:not\(\.zz-header-has-pinned\) > \.fi-header-actions-ctn\s*\{\s*display:\s*none;/', $theme);
        $this->assertMatchesRegularExpression('/\.fi-header\.zz-header-has-pinned > \.fi-header-actions-ctn \.fi-btn:not\(\[data-header-pinned\]\)\s*\{\s*display:\s*none;/', $theme);
    }

    public function test_the_phone_header_does_not_override_light_and_dark_logo_display(): void
    {
        $theme = (string) file_get_contents(resource_path('css/filament/admin/theme.css'));

        preg_match('/\.fi-topbar \.fi-logo\s*\{(?<body>[^}]*)\}/', $theme, $match);

        $this->assertNotEmpty($match['body'] ?? null);
        // Filament shows one of its fi-logo-light / fi-logo-dark images by
        // setting display; a phone-header rule must not force both visible.
        $this->assertStringNotContainsString('display:', $match['body']);
    }
}
