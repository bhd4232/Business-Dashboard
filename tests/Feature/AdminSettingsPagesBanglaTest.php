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
 * The settings, integrations, storefront-settings, shipment, container, product and AI-tool pages read in Bangla when
 * the admin is switched to Bangla (owner request 2026-11-16, found by rendering every admin page in Bangla). Data an
 * admin typed (role names, default AI prompts) and identifiers stay as they are.
 */
class AdminSettingsPagesBanglaTest extends TestCase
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

    public function test_settings_and_integration_pages_have_no_english_labels_left(): void
    {
        foreach ([
            '/admin/settings/cloud-storage-settings' => ['Cloud Storage (Cloudflare R2)', 'Global R2 connection', 'Public storefront media'],
            '/admin/settings/integrations' => ['Enable AI auto-reply for this company', 'Daily run limit', 'Payment Gateway', 'Enable Meta tracking'],
            '/admin/settings/push-notification-settings' => ['Enable push notifications', 'Web SDK Configuration'],
            '/admin/settings/prompt-enhancer-settings' => ['Enhancer model', 'Brand visual style'],
            '/admin/settings/product-setup' => ['Onboarding Wizard', 'License Activation', 'Setup Checklist'],
            '/admin/company-management/company-settings' => ['Business Profile', 'Invoice Settings', 'Shipping Zones'],
            '/admin/settings/backups' => ['Google Drive Backup', 'Create App Backup'],
        ] as $path => $english) {
            $words = $this->words($path);

            foreach ($english as $word) {
                $this->assertNotContains($word, $words, "{$path} still shows \"{$word}\" in English.");
            }
        }
    }

    public function test_storefront_logistics_and_ai_tool_pages_have_no_english_labels_left(): void
    {
        foreach ([
            '/admin/storefront/storefront-settings/create' => ['Storefront Typography', 'Heading font', 'Checkout Protection', 'Hero heading'],
            '/admin/shipments/create' => ['Tracking number', 'Transport mode'],
            '/admin/containers/create' => ['Container number', 'Shipping line', 'Estimated arrival'],
            '/admin/inventory/products' => ['Total SKU', 'Total Stock Value', 'Total Shortage'],
            '/admin/ai-tools/tool-menu' => ['Image Generation', 'Video Generation', 'Content Creation'],
            '/admin/ai-tools/image-library' => ['Product Photo', 'Image-to-image'],
            '/admin/crm/connect-whats-app-business-app' => ['Connect WhatsApp Business App', 'Meta App Credentials'],
            '/admin/ads/meta-ad-accounts/create' => ['Meta Ads Account', 'API Credentials', 'Min Daily Budget'],
        ] as $path => $english) {
            $words = $this->words($path);

            foreach ($english as $word) {
                $this->assertNotContains($word, $words, "{$path} still shows \"{$word}\" in English.");
            }
        }
    }
}
