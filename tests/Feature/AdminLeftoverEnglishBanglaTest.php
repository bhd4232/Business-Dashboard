<?php

namespace Tests\Feature;

use App\Http\Middleware\SetAdminLocale;
use App\Models\Company;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\CompanyContext;
use App\Support\StorefrontThemeRegistry;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Status words, tab titles, type labels, stat cards and notification texts that the code builds itself read in Bangla
 * (owner request 2026-11-16, second sweep). Data an admin typed and identifiers stay as they are.
 */
class AdminLeftoverEnglishBanglaTest extends TestCase
{
    use RefreshDatabase;

    private function words(string $path): array
    {
        $company = Company::defaultCompany();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $user->companies()->sync([$company->getKey() => ['role' => 'super_admin', 'is_default' => true]]);
        app(CompanyContext::class)->set($company);

        $html = $this->actingAs($user)->withSession([SetAdminLocale::SESSION_KEY => 'bn'])->get($path)->assertOk()->getContent();
        $html = preg_replace('#<(script|style|aside|nav)\b.*?</\1>#s', '', $html) ?? $html;
        preg_match_all('#>([^<>]+)<#', $html, $text);
        preg_match_all('#(?:placeholder|aria-label|title)="([^"]+)"#', $html, $attributes);

        return collect([...$text[1], ...$attributes[1]])
            ->map(fn (string $word): string => trim(preg_replace('/\s+/', ' ', html_entity_decode($word)) ?? ''))
            ->filter(fn (string $word): bool => preg_match('/[A-Za-z]{3,}/', $word) === 1 && preg_match('/\p{Bengali}/u', $word) === 0)
            ->values()
            ->all();
    }

    public function test_pages_have_no_english_status_tab_or_stat_words_left(): void
    {
        foreach ([
            '/admin/finance/vouchers' => ['Credit Voucher - Requested', 'Fund Transfer - Approved'],
            '/admin/finance/vouchers/create' => ['Credit Voucher', 'Add attachment'],
            '/admin/settings/cloud-storage-settings' => ['Help for Access Key ID', 'Using local private storage'],
            '/admin/settings/product-setup' => ['Not activated', 'Done', 'Open'],
            '/admin/settings/backups' => ['No full app backups created yet.', 'Not configured'],
            '/admin/crm/sales-automation' => ['Handed off', 'Budget blocked'],
            '/admin/storefront/storefront-checkout-attempts' => ['Allowed', 'Blocked'],
            '/admin/storefront/storefront-cart-records' => ['Still incomplete', 'Recovered revenue'],
            '/admin/inventory/stock-movements/create' => ['Adjustment', 'Damage'],
            '/admin/inventory/categories/create' => ['Choose a category icon', 'No matching icons'],
            '/admin/profile' => ['Authenticator app', 'Disabled'],
        ] as $path => $english) {
            $words = $this->words($path);

            foreach ($english as $word) {
                $this->assertNotContains($word, $words, "{$path} still shows \"{$word}\" in English.");
            }
        }
    }

    public function test_code_built_option_lists_are_translated(): void
    {
        app()->setLocale('bn');

        $this->assertSame('বিক্রয় স্টাফ', \App\Services\ImageGeneration\ImageGovernanceService::governableRoles()['sales_staff']);
        $this->assertSame('সমন্বয়', StockMovement::userSelectableTypes()['adjustment']);
        $this->assertSame('অন্তর্নির্মিত থিম', StorefrontThemeRegistry::themeOptions()[StorefrontThemeRegistry::BUILT_IN]);

        app()->setLocale('en');

        $this->assertSame('Sales Staff', \App\Services\ImageGeneration\ImageGovernanceService::governableRoles()['sales_staff']);
        $this->assertSame('Adjustment', StockMovement::userSelectableTypes()['adjustment']);
    }

    public function test_placeholder_texts_keep_identifiers_latin(): void
    {
        app()->setLocale('bn');

        $this->assertSame('কোটেশন থেকে অর্ডার ORD-2026-0007 তৈরি হয়েছে।', __('Order :number created from quotation.', ['number' => 'ORD-2026-0007']));
        $this->assertStringContainsString('১২', __(':count products are at or below their reorder levels.', ['count' => \App\Support\BanglaDigits::localize('12')]));
    }
}
