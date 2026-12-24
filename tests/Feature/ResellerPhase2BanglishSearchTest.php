<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ResellerProduct;
use App\Services\CompanyContext;
use App\Support\BanglishSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 2 Banglish smart search: "pakha" / "পাখা" finds "Mini Fan", and
 * the expansion never widens the caller's reseller-pick scope — another
 * reseller's fan stays out of this reseller's store search.
 */
class ResellerPhase2BanglishSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_banglish_and_bengali_terms_expand_to_english(): void
    {
        $this->assertContains('fan', BanglishSearch::terms('pakha'));
        $this->assertContains('fan', BanglishSearch::terms('পাখা'));
        $this->assertContains('watch', BanglishSearch::terms('ghori'));
        $this->assertContains('pakha', BanglishSearch::terms('fan'));
        $this->assertSame([], BanglishSearch::terms('  '));
    }

    public function test_search_matches_within_own_picks_only(): void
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
        app(CompanyContext::class)->set($company);

        $a = $this->makeReseller($company, 'a');
        $b = $this->makeReseller($company, 'b');
        $mine = $this->pickProduct($company, $a, 'Mini Fan');
        $theirs = $this->pickProduct($company, $b, 'Secret Fan');

        foreach (['pakha', 'পাখা', 'fan'] as $term) {
            $found = BanglishSearch::apply(
                Product::query()->whereIn('id', ResellerProduct::query()
                    ->where('customer_id', $a->getKey())
                    ->where('is_active', true)
                    ->select('product_id')),
                $term,
            )->pluck('id')->all();

            $this->assertContains($mine->getKey(), $found, "term: {$term}");
            $this->assertNotContains($theirs->getKey(), $found, "term: {$term}");
        }
    }

    protected function makeReseller(Company $company, string $tag): Customer
    {
        $customer = new Customer([
            'name' => 'Reseller '.$tag,
            'phone' => '019'.random_int(10000000, 99999999),
            'reseller_status' => 'approved',
            'reseller_slug' => 'reseller-'.$tag.'-'.Str::random(6),
            'business_name' => 'Shop '.$tag,
            'is_active' => true,
        ]);
        $customer->company_id = $company->getKey();
        $customer->save();

        return $customer;
    }

    protected function pickProduct(Company $company, Customer $reseller, string $name): Product
    {
        $product = Product::query()->create([
            'company_id' => $company->getKey(),
            'name' => $name,
            'sku' => 'P2-'.Str::random(6),
            'price' => 500,
            'sale_price' => 500,
            'cost_price' => 200,
            'stock' => 10,
            'unit' => 'pcs',
            'reorder_level' => 1,
            'vat_rate' => 0,
            'tier_prices' => [],
            'is_active' => true,
            'status' => Product::STATUS_AVAILABLE,
        ])->fresh();
        ResellerProduct::query()->create([
            'customer_id' => $reseller->getKey(),
            'product_id' => $product->getKey(),
            'is_active' => true,
        ]);

        return $product;
    }
}
