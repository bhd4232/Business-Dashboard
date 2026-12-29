<?php

namespace Tests\Feature;

use App\Http\Middleware\SetAdminLocale;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The admin sidebar (menu names and group names) reads in Bangla when the admin is switched to Bangla (owner
 * request 2026-11-16). The sidebar views print `__()` of each label; this test also fails when a menu name has
 * no Bangla key, so a new menu item cannot ship in English only.
 */
class AdminSidebarBanglaTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_admin_menu_name_and_group_has_a_bangla_translation(): void
    {
        $bn = json_decode(file_get_contents(lang_path('bn.json')), true);
        $panel = Filament::getPanel('admin');
        $missing = [];

        foreach (array_merge($panel->getResources(), $panel->getPages()) as $class) {
            $group = $class::getNavigationGroup();
            $group = $group instanceof \UnitEnum ? (method_exists($group, 'getLabel') ? $group->getLabel() : $group->name) : $group;

            foreach ([$class::getNavigationLabel(), $group] as $label) {
                if (is_string($label) && $label !== '' && ! isset($bn[$label])) {
                    $missing[$label] = $class;
                }
            }
        }

        $this->assertSame([], $missing, 'Menu names without a Bangla key in lang/bn.json.');
    }

    public function test_the_sidebar_shows_bangla_names_in_bangla_mode(): void
    {
        $sidebar = $this->sidebarFor('bn');

        $this->assertStringContainsString('বিক্রি', $sidebar);
        $this->assertStringContainsString('ইনবক্স', $sidebar);
        $this->assertStringContainsString('প্রতিদিনের কাজ', $sidebar);
        $this->assertDoesNotMatchRegularExpression('#>\s*(Sales|Inbox|Accounts|Settings)\s*<#', $sidebar);
        $this->assertStringContainsString('কাস্টমার', $this->lastHtml);
        $this->assertDoesNotMatchRegularExpression('#>\s*(Orders|Customers)\s*<#', $this->lastHtml);
        $this->assertMatchesRegularExpression('#fi-breadcrumbs-item-label[^>]*>\s*বিক্রি\s*<#', $this->lastHtml);
    }

    public function test_the_sidebar_stays_english_in_english_mode(): void
    {
        $sidebar = $this->sidebarFor('en');

        $this->assertMatchesRegularExpression('#>\s*Sales\s*<#', $sidebar);
        $this->assertMatchesRegularExpression('#>\s*Inbox\s*<#', $sidebar);
        $this->assertStringNotContainsString('বিক্রি', $sidebar);
    }

    private string $lastHtml = '';

    private function sidebarFor(string $locale): string
    {
        $company = Company::defaultCompany();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $user->companies()->sync([$company->getKey() => ['role' => 'super_admin', 'is_default' => true]]);
        app(CompanyContext::class)->set($company);

        $html = $this->actingAs($user)->withSession([SetAdminLocale::SESSION_KEY => $locale])->get('/admin/sales/orders')->assertOk()->getContent();
        $this->lastHtml = $html;
        preg_match('#<nav\b[^>]*fi-sidebar-nav.*?</nav>#s', $html, $match);

        return $match[0] ?? '';
    }
}
