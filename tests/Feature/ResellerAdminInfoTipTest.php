<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AssertsInfoTips;
use Tests\TestCase;

/**
 * Phase 2 of docs/info-icon-instructions-plan.md: the instruction texts of the
 * admin's Resellers cluster live in an ⓘ icon, not in a grey line.
 */
class ResellerAdminInfoTipTest extends TestCase
{
    use AssertsInfoTips;
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function screens(): array
    {
        return [
            'reseller settings' => ['/admin/resellers/reseller-settings', [
                'Turns the reseller program on for this company and sets where resellers sign in and how their stores are reached. Super Admin only.',
                'Lets this company approve resellers, who then get their own portal and store.',
                'Added to a product\'s lowest wholesale tier price to get a reseller\'s cost.',
                'The smallest amount a reseller can request to withdraw from their delivered-order profit.',
                'What resellers pay and can withdraw. Nothing here is shown on the public storefront.',
                'The text under the guide\'s heading. Leave blank for the standard introduction.',
                'Your own rules, shown in this order under "Rules and regulations".',
                'A notice every approved reseller sees at the top of their dashboard',
                'Write the text of each SMS a reseller gets, or leave a box empty to send the built-in text shown in grey.',
                'Only active manual (send-money / bank) methods from the store\'s Payment Methods list.',
                'Shown to resellers only. Changing the store\'s payment methods never changes these.',
            ]],
            'reseller sales report' => ['/admin/resellers/reseller-sales-report', [
                'Only confirmed, processing and completed orders count as sales.',
            ]],
            'edit reseller' => ['/admin/resellers/resellers/{reseller}/edit', [
                'Set by hand. The reseller sees the level name, and its return charge and minimum withdrawal apply when the level sets them.',
                'The public store is reachable at {your-domain}/store/{slug}. Unique per company. Leave blank to auto-generate on approval.',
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
            'name' => 'Admin Co', 'slug' => 'admin-co', 'domain' => 'admin-tip.example.test',
            'domain_verified' => true, 'invoice_prefix' => 'ADM', 'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka', 'is_active' => true, 'reseller_module_enabled' => true,
        ])->fresh();
        StorefrontSetting::query()->create([
            'company_id' => $company->getKey(), 'theme_color' => '#0F766E', 'is_published' => true,
            'new_customer_delivery_advance_enabled' => false,
        ]);
        $reseller = Customer::query()->create([
            'company_id' => $company->getKey(), 'name' => 'Test Reseller', 'phone' => '01900000124',
            'reseller_status' => 'approved', 'business_name' => 'Test Shop', 'is_active' => true,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]))
            ->withSession(['current_company_id' => $company->getKey()]);
        app(CompanyContext::class)->set($company);

        $html = $this->get(str_replace('{reseller}', (string) $reseller->getKey(), $path))
            ->assertOk()
            ->getContent();

        foreach ($texts as $text) {
            $this->assertTextIsInInfoTip($html, $text);
        }
    }
}
