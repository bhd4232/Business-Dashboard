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
 * Phase 4e of docs/info-icon-instructions-plan.md: the instruction texts of the
 * admin's accounts and finance screens live in an ⓘ icon, not in a grey line.
 */
class FinanceInfoTipTest extends TestCase
{
    use AssertsInfoTips;
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function screens(): array
    {
        return [
            'new expense scan' => ['/admin/finance/expense-scans/create', [
                'Optional. Used for every line unless the note names a payment method (e.g. bKash, Cash). You can change it per line during review.',
            ]],
            'new customer payment' => ['/admin/sales/customer-payments/create', [
                'The account the payment was received into. Its balance updates automatically.',
            ]],
            'vouchers list' => ['/admin/finance/vouchers', [
                'Move money between company accounts without leaving the Vouchers page.',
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
