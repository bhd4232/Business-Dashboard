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
 * Phase 4d of docs/info-icon-instructions-plan.md: the instruction texts of the
 * admin's Catalog, inventory and purchasing screens live in an ⓘ icon, not in a grey line.
 */
class CatalogPurchasingInfoTipTest extends TestCase
{
    use AssertsInfoTips;
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function screens(): array
    {
        return [
            'new product' => ['/admin/inventory/products/create', [
                'Shown on the invoice weight column and used for courier weight.',
                'Saving this value creates an opening or adjustment stock movement.',
                'Optional storefront wholesale rules. Leave empty for normal retail behavior.',
                'Customers can order beyond current stock. Quantities above stock require an online advance payment and cash on delivery is not offered for them.',
                'Storefront customers cannot order fewer than this quantity. Leave empty for no minimum.',
                'Main image shown in product lists and as the default on the product page. Recommended: square, at least 800x800px. Automatically compressed to WebP on upload.',
                'Additional product photos shown as a gallery on the product page. Drag to reorder. Automatically compressed to WebP on upload.',
                'Enable for products that come in multiple options (size, color, model). Each variation has its own SKU, price, stock, and images — like WooCommerce variable products.',
            ]],
            'new purchase' => ['/admin/purchasing/purchases/create', [
                'Stock is increased only when the status is Received. Cancelled purchases remove related stock movements.',
                'Leave empty — filled automatically the first time you click "Generate PI".',
                'International freight only, in USD — separate from the "Freight to Ctg" BDT cost below, which may include additional inland charges.',
                'Informational only — does not change the BDT costs above.',
                'Packaging, ad and other costs paid per product after the goods reached the house. They feed the Supplier Report and do not change the purchase total.',
            ]],
            'new supplier' => ['/admin/purchasing/suppliers/create', [
                'Current balance is updated from received purchases.',
            ]],
            'new stock pool' => ['/admin/inventory/stock-pools/create', [
                'Link products across companies that physically share one warehouse\'s stock. Selling in any linked company updates the same live quantity everywhere — no company ever shows a stale or double-counted number.',
                'Other companies\' products that sell the exact same physical units. Simple (non-variant) products only.',
            ]],
            'bulk link stock pools' => ['/admin/inventory/stock-pools/bulk-link', [
                'Usually the wholesale/main company. Its products own the physical inventory.',
            ]],
            'new stock movement' => ['/admin/inventory/stock-movements/create', [
                'Optional context for this stock movement.',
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
