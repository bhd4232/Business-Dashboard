<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\StorefrontSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 2 per-reseller GA/Pixel: a store shows only its own owner's
 * tracking IDs; another reseller's IDs never appear, and the main
 * store (no reseller attribute) shows none.
 */
class ResellerPhase2TrackingTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_shows_only_own_tracking_ids(): void
    {
        $company = Company::query()->create([
            'name' => 'Phase2 Co',
            'slug' => 'phase2-'.Str::random(6),
            'domain' => 'phase2-'.Str::random(6).'.example.test',
            'domain_verified' => true,
            'invoice_prefix' => 'P2',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
            'reseller_module_enabled' => true,
        ])->fresh();

        $a = $this->makeReseller($company, 'a', 'G-AAAA1111', '111111111111111');
        $b = $this->makeReseller($company, 'b', 'G-BBBB2222', '222222222222222');
        $setting = new StorefrontSetting(['meta_consent_required' => false]);

        request()->attributes->set('storefront_reseller', $a);
        $htmlA = view('storefront.partials.reseller-analytics', ['setting' => $setting])->render();
        $this->assertStringContainsString('G-AAAA1111', $htmlA);
        $this->assertStringContainsString('111111111111111', $htmlA);
        $this->assertStringNotContainsString('G-BBBB2222', $htmlA);
        $this->assertStringNotContainsString('222222222222222', $htmlA);

        request()->attributes->set('storefront_reseller', $b);
        $htmlB = view('storefront.partials.reseller-analytics', ['setting' => $setting])->render();
        $this->assertStringContainsString('G-BBBB2222', $htmlB);
        $this->assertStringNotContainsString('G-AAAA1111', $htmlB);

        request()->attributes->remove('storefront_reseller');
        $htmlMain = view('storefront.partials.reseller-analytics', ['setting' => $setting])->render();
        $this->assertStringNotContainsString('G-AAAA1111', $htmlMain);
        $this->assertStringNotContainsString('111111111111111', $htmlMain);
    }

    protected function makeReseller(Company $company, string $tag, string $gaId, string $pixelId): Customer
    {
        $customer = new Customer([
            'name' => 'Reseller '.$tag,
            'phone' => '019'.random_int(10000000, 99999999),
            'reseller_status' => 'approved',
            'reseller_slug' => 'reseller-'.$tag.'-'.Str::random(6),
            'business_name' => 'Shop '.$tag,
            'is_active' => true,
            'reseller_ga_measurement_id' => $gaId,
            'reseller_meta_pixel_id' => $pixelId,
        ]);
        $customer->company_id = $company->getKey();
        $customer->forceFill(['password' => Hash::make('secret-password')])->save();

        return $customer;
    }
}
