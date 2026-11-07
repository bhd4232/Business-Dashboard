<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AssertsInfoTips;
use Tests\TestCase;

/**
 * Phase 4b of docs/info-icon-instructions-plan.md: the instruction texts of the
 * admin's Storefront cluster live in an ⓘ icon, not in a grey line.
 */
class StorefrontClusterInfoTipTest extends TestCase
{
    use AssertsInfoTips;
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function screens(): array
    {
        return [
            'new category' => ['/admin/inventory/categories/create', [
                'Recommended: square, at least 400×400px. The image is automatically compressed to WebP and takes priority over the selected icon.',
                'Used when no category image is uploaded. Leave empty to show the first letter of the category name.',
            ]],
            'new offer' => ['/admin/storefront/offers/create', [
                'Only published offers are visible on the storefront.',
                'Used as the landing page hero banner and social share image. Automatically compressed to WebP.',
            ]],
            'new product carousel' => ['/admin/storefront/product-carousels/create', [
                'Curated, titled product sections shown on the storefront homepage. Products are hand-picked; only active, available products are shown publicly.',
                'Inactive carousels are hidden from the storefront.',
                'Shown as the section heading, e.g. "Best Sellers".',
                'Lower numbers appear first on the homepage.',
            ]],
            'new storefront page' => ['/admin/storefront/storefront-pages/create', [
                'Create public storefront pages such as About, Return Policy, Privacy Policy, and Terms.',
                'Unpublished pages return a 404 publicly.',
                'Used in the public URL: /pages/your-slug',
            ]],
            'new payment method' => ['/admin/storefront/storefront-payment-methods/create', [
                'Only active methods below appear on the storefront checkout page, in this order.',
                'Shown to the customer as the option label at checkout.',
            ]],
            'new hero slide' => ['/admin/storefront/storefront-slides/create', [
                'Optional. Slide is hidden before this time.',
                'Optional. Slide is hidden after this time.',
                'Clicking the clean banner image opens this URL. Full URL or a relative path such as /products.',
            ]],
            'storefront site: publishing' => ['/admin/storefront/storefront-settings/{site}/edit?section=publishing', [
                'Unpublished storefronts return a 404 on public domain routes.',
                'Optional. Used for quick customer contact buttons.',
                'Shown on the Contact page under the Call Us card.',
            ]],
            'storefront site: theme and layout' => ['/admin/storefront/storefront-settings/{site}/edit?section=theme', [
                'Templates change homepage composition while keeping catalog, product, cart, checkout, and account functionality intact.',
            ]],
            'storefront site: design system' => ['/admin/storefront/storefront-settings/{site}/edit?section=design', [
                'Shared in both modes: actions, active navigation, focus, promotional highlights, and offer surfaces.',
                'Auto calculates black or white for accessible contrast.',
                'Behind every section and card.',
                'The darkest storefront background layer.',
                'Includes system, modern, commerce, Bangla-optimized, and editorial pairings.',
            ]],
            'storefront site: homepage' => ['/admin/storefront/storefront-settings/{site}/edit?section=homepage', [
                'Override the default homepage hero copy. Leave blank to use the automatic default.',
                'The banner disappears automatically once this time passes.',
            ]],
            'storefront site: launch and branding' => ['/admin/storefront/storefront-settings/{site}/edit?section=launch_branding', [
                'These fields power the Storefront Settings list readiness columns.',
            ]],
            'storefront site: checkout' => ['/admin/storefront/storefront-settings/{site}/edit?section=checkout', [
                'The total product weight is rounded up to the next whole kilogram.',
                'Off by default. VAT is calculated on the product subtotal only (delivery is not taxed).',
                'Checks configured Pathao, Steadfast, and RedX accounts at submit time. If every provider is unavailable, checkout continues without a risk advance.',
            ]],
            'storefront site: integrations' => ['/admin/storefront/storefront-settings/{site}/edit?section=integrations', [
                'Company-specific WhatsApp CTA and Telegram destination for customer complaints.',
                'Stored encrypted. Add the bot to the selected company chat.',
            ]],
            'storefront site: notifications' => ['/admin/storefront/storefront-settings/{site}/edit?section=notifications', [
                'Backward-compatible fallback only. Clear after selecting and verifying a Chat Channel.',
                'Meta-approved template with two body variables: customer name and store name.',
            ]],
        ];
    }

    /**
     * @param  list<string>  $texts
     */
    #[DataProvider('screens')]
    public function test_the_instruction_texts_sit_in_an_information_icon(string $path, array $texts): void
    {
        $company = Company::query()->create([
            'name' => 'Shop Co', 'slug' => 'shop-co', 'domain' => 'shop-tip.example.test',
            'domain_verified' => true, 'invoice_prefix' => 'SHP', 'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ])->fresh();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]))
            ->withSession(['current_company_id' => $company->getKey()]);
        app(CompanyContext::class)->set($company);

        $site = StorefrontSetting::query()->create([
            'company_id' => $company->getKey(), 'site_type' => StorefrontSetting::SITE_BLADE, 'is_enabled' => true,
        ]);

        $html = $this->get(str_replace('{site}', (string) $site->getKey(), $path))->assertOk()->getContent();

        foreach ($texts as $text) {
            $this->assertTextIsInInfoTip($html, $text);
        }
    }
}
