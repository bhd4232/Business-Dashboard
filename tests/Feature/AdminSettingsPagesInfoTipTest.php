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
 * Phase 4a of docs/info-icon-instructions-plan.md: the instruction texts of the
 * admin's settings and tool pages live in an ⓘ icon, not in a grey line.
 */
class AdminSettingsPagesInfoTipTest extends TestCase
{
    use AssertsInfoTips;
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function pages(): array
    {
        return [
            'company settings' => ['/admin/company-management/company-settings', [
                'Identity and regional defaults for the currently selected company.',
                'Currency code, for example BDT (Tk).',
                'Uppercase letters, numbers, and hyphens only. It must be unique across companies.',
            ]],
            'backups' => ['/admin/settings/backups', [
                'Configure Drive credentials once, then upload full app backups manually or automatically.',
            ]],
            'cloud storage' => ['/admin/settings/cloud-storage-settings', [
                'Existing local files remain readable during migration. Enabling this does not delete or move them.',
                'Chat media and voucher attachments stay private and are served only after an authenticated company-access check.',
            ]],
            'product setup' => ['/admin/settings/product-setup', [
                'Finish the client-ready setup after installation.',
                'A quick product-readiness snapshot.',
            ]],
            'prompt enhancer' => ['/admin/settings/prompt-enhancer-settings', [
                'Folded into every enhancement so images stay on-brand without restating it each time. Optional.',
            ]],
            'image governance' => ['/admin/ai-tools/image-governance', [
                'The most images a user in each role may generate per calendar month for this company. 0 means unlimited. Super admins are always unlimited. Failed generations do not count.',
            ]],
            'video governance' => ['/admin/ai-tools/video-governance', [
                'The most videos a user in each role may generate per calendar month for this company. 0 means unlimited. Super admins are always unlimited. Failed generations do not count.',
            ]],
            'expense scan settings' => ['/admin/settings/expense-scan-settings', [
                'Reads photos of handwritten or printed expense notes (Bangla and English) into draft expense lines. The model must support image input. Drafts are never published until someone reviews them.',
            ]],
            'integrations' => ['/admin/settings/integrations', [
                'Template must accept one body parameter: customer name.',
                'Replies below this confidence are held for a human instead of being sent.',
            ]],
            'push notification settings' => ['/admin/settings/push-notification-settings', [
                'Firebase Console → Project settings → General → Your apps → Web app.',
            ]],
            'coolify deployment settings' => ['/admin/settings/coolify-deployment-settings', [
                'This app is self-hosted on Coolify. These credentials let the dashboard ask Coolify for recent deployments and queue a rollback — they never touch anything else on your VPS.',
            ]],
            'login security settings' => ['/admin/settings/login-security-settings', []],
            'customer risk settings' => ['/admin/courier/customer-risk-settings', [
                'Adjust the explainable rule engine without changing code. Higher deductions lower the customer risk score faster.',
            ]],
            'reports' => ['/admin/reports/reports', [
                'Choose a report and date range, then apply the filters.',
            ]],
            'agent desk' => ['/admin/crm/agent-desk', [
                'Write how the AI should talk and when to hand a chat to the team. Try the text in the test chat below, then publish it.',
            ]],
            'amazon ses' => ['/admin/settings/amazon-ses', []],
            'release notes' => ['/admin/settings/release-notes', [
                'User-facing improvements, fixes, and operational changes by version.',
            ]],
            'order whatsapp card' => ['/admin/settings/order-whats-app-card', [
                'Only your active Cloud API or Coexistence channels are listed. Add one under Chat Channels.',
            ]],
        ];
    }

    /**
     * @param  list<string>  $texts
     */
    #[DataProvider('pages')]
    public function test_the_instruction_texts_sit_in_an_information_icon(string $path, array $texts): void
    {
        $company = Company::query()->create([
            'name' => 'Pages Co', 'slug' => 'pages-co', 'domain' => 'pages-tip.example.test',
            'domain_verified' => true, 'invoice_prefix' => 'PGS', 'currency' => 'BDT',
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
