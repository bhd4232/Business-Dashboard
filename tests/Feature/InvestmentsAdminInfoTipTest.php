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
 * Phase 3 of docs/info-icon-instructions-plan.md: the instruction texts of the
 * admin's Investments cluster live in an ⓘ icon, not in a grey line, and the
 * old "Help for …" modal buttons are gone.
 */
class InvestmentsAdminInfoTipTest extends TestCase
{
    use AssertsInfoTips;
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function screens(): array
    {
        return [
            'new investment project' => ['/admin/investments/investment-projects/create', [
                'A unique reference number for every investment project. It is created automatically when you save, by company and year; you do not need to type or change it.',
                'Choose the expected trade cycle of the deal. With 2, 6 or 12 months the number of days is set automatically; for any other term choose Custom days.',
                'Open = taking investment; Running = the deal is on; Closed = the figures are ready and the project can be settled. The Settled status cannot be set by hand — it is set automatically when the Calculate & Settle action succeeds.',
                'The three shares must total exactly 100%. Defaults are 40% investor, 10% channel partner, and 50% company.',
                'The percentage of the Net Profit left after direct project costs that goes to the investor pool. Each investor gets profit from this pool in proportion to their investment. The current default is 40%.',
            ]],
            'new investor group' => ['/admin/investments/investor-groups/create', [
                'Leave empty to name it Group-1, Group-2 … after its code.',
                'Copied into every project the group starts. The three shares must total exactly 100%.',
            ]],
            'new investor' => ['/admin/investments/investors/create', [
                'If the investor should be shown under a pseudonym in shared reports, as clause 3 of the agreement allows. If left empty, the real name is used.',
                'An investor can name up to five nominees. With more than one, their shares must add up to 100%.',
                'Serial number of the Tk 100 stamp — separate them with commas if there are several.',
            ]],
            'investor portal settings' => ['/admin/investments/investor-portal-settings', [
                'Leave blank to turn it off.',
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
            'name' => 'Invest Co', 'slug' => 'invest-co', 'domain' => 'invest-tip.example.test',
            'domain_verified' => true, 'invoice_prefix' => 'INV', 'currency' => 'BDT',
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

        $this->assertStringNotContainsString('Help for ', $html, 'The old help-modal buttons are gone.');
    }
}
