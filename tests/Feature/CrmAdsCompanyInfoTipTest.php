<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Services\CompanyContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AssertsInfoTips;
use Tests\TestCase;

/**
 * Phase 4f of docs/info-icon-instructions-plan.md: the instruction texts of the
 * admin's CRM, ads, AI and company screens live in an ⓘ icon, not in a grey line.
 */
class CrmAdsCompanyInfoTipTest extends TestCase
{
    use AssertsInfoTips;
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function screens(): array
    {
        return [
            'new meta ad account' => ['/admin/ads/meta-ad-accounts/create', [
                'Advisory only — shown to you as guidance, not enforced on Meta (there is no scheduling field yet).',
                'Required for the AI assistant to generate recommendations for this account.',
                'developers.facebook.com → My Apps → select your app → Settings > Basic. The "App ID" is shown at the top of that page.',
                'Only needed to create new ads (Meta Business Settings > Accounts > Pages). Not required for viewing/syncing/pausing existing campaigns.',
                'A long-lived System User or Page access token with ads permissions.',
            ]],
            'new broadcast' => ['/admin/crm/broadcasts/create', [
                'WhatsApp goes out as a Meta-approved template only, since this is a cold, business-initiated send. SMS uses the gateway configured under Storefront Settings → Customer Notifications.',
            ]],
            'new conversation channel' => ['/admin/crm/conversation-channels/create', [
                'Stored encrypted. Used to verify webhook signatures (X-Hub-Signature-256).',
            ]],
            'new quick reply' => ['/admin/crm/quick-replies/create', [
                'Short label shown in the Inbox insert list - not sent to the customer.',
                'Inserted into the reply box exactly as written, ready to edit before sending.',
            ]],
            'new company FAQ' => ['/admin/crm/company-faqs/create', [
                'Sent to the customer exactly as written when this FAQ matches.',
            ]],
            'new knowledge document' => ['/admin/crm/knowledge-documents/create', [
                'Only active documents are used by the AI.',
            ]],
            'new company' => ['/admin/company-management/companies/create', [
                'This company\'s admin panel color (sidebar, buttons, links). Separate from any storefront branding color.',
                'As written on the trade licence and the import papers.',
                'Currency code, for example BDT (Tk).',
            ]],
            'new documentation article' => ['/admin/settings/documentation-articles/create', [
                'Unpublished articles are hidden from the Documentation menu.',
            ]],
            'new user' => ['/admin/settings/users/create', [
                'Used when staff sign in or when no company is selected.',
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

        $html = $this->get($path)->assertOk()->getContent();

        foreach ($texts as $text) {
            $this->assertTextIsInInfoTip($html, $text);
        }
    }
}
