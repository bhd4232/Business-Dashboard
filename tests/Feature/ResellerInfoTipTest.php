<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AssertsInfoTips;
use Tests\TestCase;

/**
 * Phase 2 of docs/info-icon-instructions-plan.md: the Reseller portal's
 * instruction texts live in an ⓘ icon, not in a grey line under the field.
 */
class ResellerInfoTipTest extends TestCase
{
    use AssertsInfoTips;
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function screens(): array
    {
        return [
            'my store' => ['/portal/my-store', [
                'Only letters, numbers, dashes and underscores. If you change this, links you already shared will stop working.',
                'Your store opens at this address. Leave it empty to keep using the long link. If you change it, links you already shared will stop working.',
                'Optional. A domain you own, for example myshop.com. Save it, then point it to us as shown below and press Check DNS.',
                'Shown at the top of your store. Leave it empty to use your business name.',
                'Shown at the top of your store instead of the store name. A wide logo on a transparent background works best (about 400 x 100 px).',
                'Optional. A light-coloured version of your logo for visitors using dark mode. If empty, the light-mode logo is used.',
            ]],
            'profile' => ['/portal/profile', [
                'You log in with this number, so it cannot be changed here.',
                'Leave these empty to keep your current password.',
            ]],
            'new order' => ['/portal/create-order', [
                'Only products in your store can be ordered. Payment is cash on delivery.',
            ]],
            'saved payout accounts' => ['/portal/payout-accounts', [
                'Save the numbers you get paid on once, then pick one when you request a withdrawal. A saved account can be changed or removed at any time — requests you already sent are not affected.',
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
            'name' => 'Portal Co',
            'slug' => 'portal-co',
            'domain' => 'info-tip.example.test',
            'domain_verified' => true,
            'invoice_prefix' => 'PC1',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
            'reseller_module_enabled' => true,
            'reseller_subdomains_enabled' => true,
            'reseller_custom_domains_enabled' => true,
        ])->fresh();

        $reseller = Customer::query()->create([
            'company_id' => $company->getKey(),
            'name' => 'Test Reseller',
            'phone' => '01900000123',
            'reseller_status' => 'approved',
            'business_name' => 'Test Shop',
            'password' => Hash::make('secret-password'),
            'is_active' => true,
        ]);

        $html = $this->actingAs($reseller, 'customer')
            ->withUnencryptedCookie('reseller_portal_locale', 'en')
            ->followingRedirects()
            ->get('http://reseller.info-tip.example.test'.$path)
            ->assertOk()
            ->getContent();

        foreach ($texts as $text) {
            $this->assertTextIsInInfoTip($html, $text);
        }
    }
}
