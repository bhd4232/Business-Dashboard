<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Company;
use App\Models\FundSource;
use App\Models\Investment;
use App\Models\InvestmentProject;
use App\Models\Investor;
use App\Models\InvestorGroup;
use App\Models\ProjectProfitReport;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\Investment\InvestorGroupService;
use App\Services\Investment\ProfitShareReportService;
use App\Services\Investment\ProjectProfitShareService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/** The hand-typed profit share report of a project (owner, 2026-11-25), with the owner's Group 5 sheet as the example. */
class ProfitShareReportTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-12 10:00:00');
        $this->company = Company::query()->create(['name' => 'Report Co', 'slug' => 'report-co', 'invoice_prefix' => 'RPT', 'currency' => 'BDT', 'timezone' => 'UTC', 'is_active' => true]);
        app(CompanyContext::class)->set($this->company);
        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        Auth::login($this->admin);
        $account = Account::query()->create(['name' => 'Bank', 'type' => 'bank', 'opening_balance' => 100000000]);
        FundSource::query()->create(['name' => 'Investor money', 'type' => 'owner_investment', 'account_id' => $account->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{InvestmentProject, array<string, Investor>} a closed project with the sheet's five investors (5+5+5+5+25 lakh) */
    private function projectWithInvestors(): array
    {
        $project = InvestmentProject::query()->create([
            'company_id' => $this->company->id, 'name' => 'Knitting machines', 'duration_type' => '2_month', 'trade_cycle_days' => 60,
            'start_date' => '2026-09-10', 'end_date' => '2026-11-10', 'investor_share_percent' => 35, 'channel_partner_share_percent' => 10, 'company_share_percent' => 55, 'status' => 'closed',
        ]);
        $investors = [];

        foreach (['Zakir' => 5, 'Abu' => 5, 'Ismayel' => 5, 'Pronob' => 5, 'Mamunur' => 25] as $name => $lakhs) {
            $investor = Investor::query()->create(['company_id' => $this->company->id, 'name' => $name, 'phone' => '017'.random_int(10000000, 99999999)]);
            $investor->bankAccounts()->create(['company_id' => $this->company->id, 'type' => 'bank', 'bank_name' => $name.' Bank', 'account_number' => 'AC-'.$name.'-001']);
            Investment::query()->create(['company_id' => $this->company->id, 'project_id' => $project->id, 'investor_id' => $investor->id, 'amount' => $lakhs * 100000, 'payment_method' => 'bank', 'invested_at' => '2026-09-10', 'status' => 'active']);
            $investors[$name] = $investor;
        }

        ProjectProfitReport::query()->create([
            'company_id' => $this->company->id, 'project_id' => $project->id, 'machine_name' => 'Circular Knitting Machine',
            'purchase_items' => [
                ['label' => '8 units Machine Purchase', 'amount' => 4423680], ['label' => '8 Machine Serviceing', 'amount' => 176640],
                ['label' => 'ITS Inspection Charge', 'amount' => 72960], ['label' => 'China Local Loading + Transport', 'amount' => 90240],
                ['label' => 'Customs China Port + fumigation', 'amount' => 89280], ['label' => 'Freight (MCC)', 'amount' => 583125],
                ['label' => 'Customs Duty Others expense + C&F CTG', 'amount' => 890000],
            ],
            'selling_amount' => 7050000,
            'local_items' => [['label' => '3 Truck for delivery', 'amount' => 78000], ['label' => 'Installation & commissioning', 'amount' => 0], ['label' => 'TT/LC + insurance', 'amount' => 38000], ['label' => 'Unload to warehouse', 'amount' => 20000]],
        ]);

        return [$project->fresh(), $investors];
    }

    public function test_the_figures_match_the_owners_sheet_and_the_rate_per_lakh_is_a_whole_number(): void
    {
        [$project] = $this->projectWithInvestors();
        $f = app(ProfitShareReportService::class)->figures($project, $project->profitReport);

        $this->assertSame(6325925.0, $f['purchase_total']);
        $this->assertSame(724075.0, $f['gross']);
        $this->assertSame(136000.0, $f['local_total']);
        $this->assertSame(588075.0, $f['net']);
        $this->assertSame(205826.25, $f['pool']);
        $this->assertSame(3254, $f['rate_per_lac']);
        $this->assertSame(19.52, $f['yearly_percent']);
    }

    public function test_each_investor_line_is_lakhs_times_the_rate(): void
    {
        [$project, $investors] = $this->projectWithInvestors();
        $lines = app(ProfitShareReportService::class)->lines($project, 3254)->keyBy('name');

        $this->assertSame(16270.0, $lines['Zakir']['profit']);
        $this->assertSame(81350.0, $lines['Mamunur']['profit']);
        $this->assertSame('Zakir Bank, AC- AC-Zakir-001', $lines['Zakir']['bank']);
        $this->assertCount(1, app(ProfitShareReportService::class)->lines($project, 3254, $investors['Abu']->id));
    }

    public function test_a_loss_is_shown_and_pays_no_profit(): void
    {
        [$project] = $this->projectWithInvestors();
        $project->profitReport->update(['selling_amount' => 6000000]);
        $f = app(ProfitShareReportService::class)->figures($project->fresh(), $project->profitReport->fresh());

        $this->assertSame(461925.0, $f['loss']);
        $this->assertSame(0, $f['rate_per_lac']);
        $this->assertSame(0.0, $f['pool']);
    }

    public function test_settling_a_project_with_a_report_pays_lakhs_times_the_rounded_rate(): void
    {
        [$project, $investors] = $this->projectWithInvestors();

        $settlement = app(ProjectProfitShareService::class)->share($project, 1.0, $this->admin->id);

        $this->assertSame('confirmed', $settlement->status);
        $this->assertSame(588075.0, (float) $settlement->net_profit, 'the typed figure is ignored: the report decides');
        $this->assertSame(3254.0, (float) $settlement->rate_per_lac);
        $this->assertSame(16270.0, (float) $settlement->payouts()->where('investor_id', $investors['Zakir']->id)->value('profit_share_amount'));
        $this->assertSame(81350.0, (float) $settlement->payouts()->where('investor_id', $investors['Mamunur']->id)->value('profit_share_amount'));
    }

    public function test_the_office_report_lists_everyone_and_the_investor_report_only_that_investor(): void
    {
        [$project, $investors] = $this->projectWithInvestors();

        $this->actingAs($this->admin)->withSession(['current_company_id' => $this->company->id]);
        $all = $this->get(route('investments.reports.profit-share', $project));
        $all->assertOk()->assertSee('Zakir')->assertSee('Mamunur')->assertSee('Circular Knitting Machine')->assertSee('3,254');

        $one = $this->get(route('investments.reports.profit-share-investor', ['project' => $project, 'investor' => $investors['Abu']->id]));
        $one->assertOk()->assertSee('Abu')->assertSee('AC-Abu-001')->assertSee('3,254');
        $one->assertDontSee('Zakir')->assertDontSee('Mamunur')->assertDontSee('AC-Zakir-001');
    }

    public function test_the_headline_follows_the_owners_format(): void
    {
        $group = InvestorGroup::query()->create(['company_id' => $this->company->id]);

        foreach (['A', 'B', 'C', 'D'] as $i => $name) {
            app(InvestorGroupService::class)->addMember($group, Investor::query()->create(['company_id' => $this->company->id, 'name' => $name, 'phone' => '0171000000'.$i]), ['amount' => 500000, 'payment_method' => 'bank', 'invested_at' => '2026-09-10'], $this->admin);
        }

        app(InvestorGroupService::class)->startGroup($group, Carbon::parse('2026-09-10'), $this->admin);
        $project = $group->fresh()->projects()->firstOrFail();

        $this->assertSame('Project-01, NOV-2026, INV-GROUP-Sep-10/26-20-4', app(ProfitShareReportService::class)->headline($project));
    }

    public function test_staff_type_the_report_from_the_project_page(): void
    {
        $project = InvestmentProject::query()->create([
            'company_id' => $this->company->id, 'name' => 'Typed', 'duration_type' => '2_month', 'trade_cycle_days' => 60,
            'start_date' => '2026-09-10', 'end_date' => '2026-11-10', 'investor_share_percent' => 35, 'channel_partner_share_percent' => 10, 'company_share_percent' => 55, 'status' => 'closed',
        ]);

        \Livewire\Livewire::test(\App\Filament\Resources\InvestmentProjects\Pages\ViewInvestmentProject::class, ['record' => $project->getKey()])
            ->callAction('profitReport', data: [
                'machine_name' => 'Looms',
                'purchase_items' => [['label' => 'Machines', 'amount' => 1000000], ['label' => '', 'amount' => null]],
                'selling_amount' => 1200000,
                'local_items' => [['label' => 'Transport', 'amount' => 20000]],
            ])
            ->assertHasNoActionErrors();

        $report = $project->fresh()->profitReport;
        $this->assertSame('Looms', $report->machine_name);
        $this->assertCount(1, $report->purchase_items, 'a blank line is dropped');
        $this->assertSame(180000.0, app(ProfitShareReportService::class)->figures($project->fresh(), $report)['net']);
    }

    /** @return array<string, mixed> the project's report as the form sends it, with a new selling amount and freight */
    private function editedForm(InvestmentProject $project, float $selling, float $freight): array
    {
        $report = $project->profitReport;

        return [
            'machine_name' => $report->machine_name,
            'purchase_items' => collect($report->purchase_items)->map(fn (array $line): array => $line['label'] === 'Freight (MCC)' ? ['label' => $line['label'], 'amount' => $freight] : $line)->all(),
            'selling_amount' => $selling,
            'local_items' => $report->local_items,
        ];
    }

    public function test_sharing_profit_opens_the_report_and_settles_from_the_corrected_figures(): void
    {
        [$project] = $this->projectWithInvestors();

        $page = \Livewire\Livewire::test(\App\Filament\Resources\InvestmentProjects\Pages\ViewInvestmentProject::class, ['record' => $project->getKey()])
            ->mountAction('shareProfit')
            ->assertActionDataSet(['selling_amount' => '7050000.00']);

        // The form works the profit and each investor's share out as figures are typed.
        $edited = $this->editedForm($project, 7150000, 600000);
        $expected = app(ProfitShareReportService::class)->figures($project, new ProjectProfitReport($edited));
        $texts = collect(\App\Filament\Resources\InvestmentProjects\ProfitReportForm::summaryLines($project, $edited))->pluck('text');
        $this->assertContains(__('Net profit: :amount (:percent)', ['amount' => \App\Support\ImsNumbers::money($expected['net']), 'percent' => \App\Support\ImsNumbers::percent($expected['net_percent'])]), $texts);
        $this->assertContains(__(':name — invested :amount, profit :profit', ['name' => 'Mamunur', 'amount' => \App\Support\ImsNumbers::money(2500000), 'profit' => \App\Support\ImsNumbers::money(25 * $expected['rate_per_lac'])]), $texts);

        $page->setActionData([...$edited, 'settled_on' => '2026-11-12'])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $project = $project->fresh();
        $figures = app(ProfitShareReportService::class)->figures($project, $project->profitReport);
        $this->assertSame(7150000.0, (float) $project->profitReport->selling_amount);
        $this->assertSame(600000.0, (float) collect($project->profitReport->purchase_items)->firstWhere('label', 'Freight (MCC)')['amount']);

        $settlement = $project->settlement;
        $this->assertSame('confirmed', $settlement->status);
        $this->assertEqualsWithDelta($figures['net'], (float) $settlement->net_profit, 0.01);
        $this->assertSame($figures['rate_per_lac'], (int) $settlement->rate_per_lac);
    }

    public function test_confirming_a_draft_opens_the_report_and_works_the_draft_out_again(): void
    {
        [$project] = $this->projectWithInvestors();
        $inputs = app(ProfitShareReportService::class)->settlementInputs($project);
        $draft = app(\App\Services\Investment\SettlementService::class)->calculateAndSettle($project, 0, $this->admin->id, manualNetProfit: $inputs['net'], settledOn: Carbon::parse('2026-11-10'), fixedRatePerLac: $inputs['rate']);

        \Livewire\Livewire::test(\App\Filament\Resources\ProjectSettlements\Pages\ViewProjectSettlement::class, ['record' => $draft->getKey()])
            ->callAction('confirm', data: $this->editedForm($project, 7250000, 583125))
            ->assertHasNoActionErrors();

        $project = $project->fresh();
        $figures = app(ProfitShareReportService::class)->figures($project, $project->profitReport);
        $settlement = $project->settlement;

        $this->assertNull(\App\Models\ProjectSettlement::query()->find($draft->getKey()), 'the old draft is replaced');
        $this->assertSame(1, \App\Models\ProjectSettlement::query()->where('project_id', $project->id)->count());
        $this->assertSame('confirmed', $settlement->status);
        $this->assertSame('2026-11-10', $settlement->settled_at->toDateString(), 'the draft\'s settlement date is kept');
        $this->assertEqualsWithDelta($figures['net'], (float) $settlement->net_profit, 0.01);
        $this->assertGreaterThan($inputs['net'], (float) $settlement->net_profit);
        // Every investor's share is their lakhs × the new rate per lakh (45 lakh in all).
        $this->assertEqualsWithDelta(45 * $figures['rate_per_lac'], (float) $settlement->payouts()->sum('profit_share_amount'), 0.01);
    }

    public function test_the_settlement_button_shows_only_after_the_report_is_saved(): void
    {
        $group = InvestorGroup::query()->create(['company_id' => $this->company->id]);
        app(InvestorGroupService::class)->addMember($group, Investor::query()->create(['company_id' => $this->company->id, 'name' => 'A', 'phone' => '01710000001']), ['amount' => 500000, 'payment_method' => 'bank', 'invested_at' => '2026-09-10'], $this->admin);
        app(InvestorGroupService::class)->startGroup($group, Carbon::parse('2026-09-10'), $this->admin);
        $project = $group->fresh()->projects()->firstOrFail();
        $project->update(['status' => 'closed']);
        $page = fn () => \Livewire\Livewire::test(\App\Filament\Resources\InvestmentProjects\Pages\ViewInvestmentProject::class, ['record' => $project->getKey()]);

        $page()->assertActionHidden('shareProfit')->assertActionVisible('profitReport');
        $this->assertFalse(app(ProjectProfitShareService::class)->canShare($project));

        ProjectProfitReport::query()->create(['company_id' => $this->company->id, 'project_id' => $project->id, 'purchase_items' => [['label' => 'Goods', 'amount' => 500000]], 'selling_amount' => 600000, 'local_items' => []]);

        $page()->assertActionVisible('shareProfit');
    }

    public function test_a_report_with_a_loss_settles_as_a_loss_that_costs_no_capital(): void
    {
        [$project, $investors] = $this->projectWithInvestors();
        $project->profitReport->update(['selling_amount' => 6000000]);

        $settlement = app(ProjectProfitShareService::class)->share($project->fresh(), 0, $this->admin->id);

        $this->assertEquals(-461925, $settlement->net_profit);
        $this->assertEquals(0, $settlement->payouts()->sum('capital_loss_amount'));
        $this->assertEquals(0, $settlement->payouts()->sum('profit_share_amount'));
    }
}
