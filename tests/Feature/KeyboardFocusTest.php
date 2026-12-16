<?php

namespace Tests\Feature;

use App\Filament\Resources\Accounts\Widgets\AccountSummaryWidget;
use App\Filament\Resources\Expenses\Widgets\ExpenseCategorySummaryWidget;
use App\Filament\Resources\Vouchers\Widgets\VoucherSummaryWidget;
use App\Filament\Widgets\BusinessOverview;
use App\Models\Account;
use App\Models\Company;
use App\Models\ExpenseCategory;
use App\Models\User;
use App\Services\CompanyContext;
use App\Support\DrilldownStat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Keyboard-only QA pass (2026-12-16): clickable stats must be reachable and
 * activatable from the keyboard, sheets must trap/restore focus, and the
 * theme's unlayered table/list rules must not erase the focus ring.
 */
class KeyboardFocusTest extends TestCase
{
    use RefreshDatabase;

    public function test_drilldown_stat_attribute_helper_builds_a_keyboard_button(): void
    {
        $attributes = DrilldownStat::attributes("mountAction('viewTodaySales')", ['class' => 'zz-business-overview-stat']);

        $this->assertSame("mountAction('viewTodaySales')", $attributes['wire:click']);
        $this->assertSame('button', $attributes['role']);
        $this->assertSame('0', $attributes['tabindex']);
        $this->assertStringContainsString("event.key === 'Enter'", $attributes['x-on:keydown']);
        $this->assertStringContainsString("\$el.click()", $attributes['x-on:keydown']);
        $this->assertSame('zz-business-overview-stat', $attributes['class']);
    }

    public function test_dashboard_and_summary_stat_cards_render_as_keyboard_buttons(): void
    {
        $company = $this->company();
        $admin = $this->admin();
        Account::query()->create(['name' => 'Cash', 'type' => 'cash', 'opening_balance' => 1000]);
        ExpenseCategory::query()->create(['name' => 'Rent', 'slug' => 'rent']);

        $this->actingAs($admin);

        foreach ([BusinessOverview::class, VoucherSummaryWidget::class, AccountSummaryWidget::class, ExpenseCategorySummaryWidget::class] as $widget) {
            Livewire::test($widget)
                ->assertSeeHtml('role="button"')
                ->assertSeeHtml('tabindex="0"')
                ->assertSee('x-on:keydown', false)
                ->assertSee('wire:click', false);
        }
    }

    public function test_admin_theme_restores_focus_rings_removed_by_list_and_table_styles(): void
    {
        $theme = file_get_contents(resource_path('css/filament/admin/theme.css'));

        $this->assertIsString($theme);

        foreach ([
            '.fi-btn:focus-visible',
            '.fi-pagination-item-btn:focus-visible',
            '.zz-list-page .fi-icon-btn:focus-visible',
            '.fi-tabs-item:focus-visible',
            '.fi-sidebar .fi-sidebar-item-btn:focus-visible',
            '.fi-ta-search-field .fi-input-wrp:focus-within',
            '.fi-select-input-btn:focus-visible',
            '.fi-badge-delete-btn:focus-visible',
            '.zz-business-overview-stat:focus-visible',
            '.zz-voucher-summary-stat[wire\\:click]:focus-visible',
            '.zz-quick-row:focus-visible',
            '.zz-more-row:focus-visible',
            '.zz-sheet-search:focus-within',
            '.zz-phone-search-field:focus-within',
            '.zz-image-library-search:focus-within',
            '.fi-dropdown-list-item:focus-visible',
            '.zz-language-option:focus-visible',
            '.filepond--root:has(.filepond--browser:focus-visible)',
            '.fi-sidebar:not(.fi-sidebar-open)',
        ] as $selector) {
            $this->assertStringContainsString($selector, $theme, $selector);
        }

        $ims = file_get_contents(resource_path('css/filament/ims-shared-pages.css'));

        $this->assertIsString($ims);
        $this->assertStringContainsString('.fi-btn:focus-visible', $ims);
        $this->assertStringContainsString('.fi-tabs-item:focus-visible', $ims);
        $this->assertStringContainsString('.fi-ta-search-field .fi-input-wrp:focus-within', $ims);
    }

    public function test_phone_sheets_trap_focus_and_phone_search_restores_it(): void
    {
        $bottomNav = file_get_contents(resource_path('views/filament/partials/admin-bottom-navigation.blade.php'));
        $companySheet = file_get_contents(resource_path('views/filament/partials/admin-bottom-company-sheet.blade.php'));
        $phoneSearch = file_get_contents(resource_path('views/filament/partials/phone-search-trigger.blade.php'));

        $this->assertIsString($bottomNav);
        $this->assertStringContainsString('x-trap="quickOpen"', $bottomNav);
        $this->assertStringContainsString('x-trap="moreOpen"', $bottomNav);

        $this->assertIsString($companySheet);
        $this->assertStringContainsString('x-trap="companyOpen"', $companySheet);

        $this->assertStringContainsString('focusVisible(', $bottomNav);
        $this->assertStringContainsString('.zz-more-sheet .zz-sheet-back', $bottomNav);

        $this->assertIsString($phoneSearch);
        $this->assertStringContainsString('opener = document.activeElement', $phoneSearch);
        $this->assertStringContainsString('opener.focus({preventScroll: true})', $phoneSearch);
        $this->assertStringContainsString("event.key === 'Tab'", $phoneSearch);

        $dropdownFocus = file_get_contents(resource_path('views/filament/partials/dropdown-focus.blade.php'));
        $this->assertIsString($dropdownFocus);
        $this->assertStringContainsString('aria-controls', $dropdownFocus);
        $this->assertStringContainsString('trigger.focus({ preventScroll: true })', $dropdownFocus);
    }

    protected function company(): Company
    {
        $company = Company::query()->create([
            'name' => 'Keyboard Focus Co',
            'slug' => 'keyboard-focus-co-'.uniqid(),
            'invoice_prefix' => 'KFC'.random_int(100, 999),
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);

        return $company;
    }

    protected function admin(): User
    {
        return User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
    }
}
