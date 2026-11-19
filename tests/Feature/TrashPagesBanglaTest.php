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
 * The Trash pages read in Bangla when the admin is switched to Bangla (owner request 2026-11-16, found in the
 * browser check): the column and filter names, the status and type lists, and the Orders trash pop-up.
 */
class TrashPagesBanglaTest extends TestCase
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

    public function test_a_trash_page_title_names_the_records_in_bangla(): void
    {
        $this->words('/admin/inventory/products/trash'); // signs in and sets the company

        $html = $this->withSession([SetAdminLocale::SESSION_KEY => 'bn'])->get('/admin/inventory/products/trash')->assertOk()->getContent();
        preg_match('#<h1[^>]*fi-header-heading[^>]*>(.*?)</h1>#s', $html, $heading);
        $title = trim(strip_tags($heading[1] ?? ''));

        $this->assertStringContainsString('প্রোডাক্ট ট্র্যাশ', $title);
        $this->assertStringNotContainsString('Products', $title);
    }

    public function test_trash_pages_have_no_english_labels_left(): void
    {
        foreach ([
            '/admin/inventory/products/trash' => ['Product Name', 'Shared with', 'Active products', 'Product status', 'Shared stock pool', 'Coming Soon'],
            '/admin/crm/leads/trash' => ['Qualification score', 'Next Follow-up', 'Assigned To', 'Contacted', 'Quoted', 'Won', 'Lost', 'Hot', 'Cold'],
            '/admin/crm/quotations/trash' => ['Quotation #', 'Valid until', 'Accepted', 'Expired'],
            '/admin/finance/vouchers/trash' => ['Credit Voucher', 'Verified', 'Business Expense', 'Owner Withdrawal'],
            '/admin/settings/users/trash' => ['Super Admin', 'Sales Staff', 'Accountant'],
            '/admin/inventory/stock-pools/trash' => ['Source product', 'Pools into', 'Live shared stock'],
            '/admin/storefront/offers/trash' => ['Published', 'Archived'],
            '/admin/crm/conversation-channels/trash' => ['External ID', 'Last Webhook'],
        ] as $path => $english) {
            $words = $this->words($path);

            foreach ($english as $word) {
                $this->assertNotContains($word, $words, "{$path} still shows \"{$word}\" in English.");
            }
        }
    }
}
