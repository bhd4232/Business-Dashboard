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
 * Phase 4c of docs/info-icon-instructions-plan.md: the instruction texts of the
 * admin's Sales, orders and courier screens live in an ⓘ icon, not in a grey line.
 */
class SalesCouriersInfoTipTest extends TestCase
{
    use AssertsInfoTips;
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function screens(): array
    {
        return [
            'new courier provider' => ['/admin/courier/courier-providers/create', [
                'New orders (including from the storefront) are pre-assigned to this courier. Only one provider per company can be default — turning this on turns it off for any other provider.',
            ]],
            'new customer blacklist entry' => ['/admin/courier/customer-blacklists/create', [
                'Provide at least one customer identifier.',
            ]],
            'new lead' => ['/admin/crm/leads/create', [
                'Prevents later AI qualification from changing this rating.',
            ]],
            'new quotation' => ['/admin/crm/quotations/create', [
                'Leave blank for a new lead — the lead is converted to a customer on order.',
            ]],
            'new customer' => ['/admin/sales/customers/create', [
                'Current balance is updated from confirmed, processing, and completed invoices.',
            ]],
            'new order' => ['/admin/sales/orders/create', [
                'Pre-selects which courier "Book courier" defaults to. Pre-filled from the default courier on new orders; change it anytime before booking.',
                'Products − discount + VAT + shipping. This is what the customer owes in all.',
                'Grand total minus the payment received. The courier collects this.',
                'Controls invoice, stock, accounts, and sales reporting.',
                'Money received so far. Leave 0 if nothing is paid yet; you can add more payments later from the order.',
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
