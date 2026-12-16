<?php

namespace Tests\Feature;

use App\Filament\Resources\InvestmentProjects\Pages\EditInvestmentProject;
use App\Filament\Resources\InvestmentProjects\RelationManagers\InvestmentsRelationManager as ProjectInvestmentsRelationManager;
use App\Filament\Resources\InvestorGroups\Pages\ViewInvestorGroup;
use App\Filament\Resources\InvestorGroups\RelationManagers\MembersRelationManager;
use App\Filament\Resources\Investors\InvestorResource;
use App\Filament\Resources\Investors\Pages\CreateInvestor;
use App\Filament\Resources\Investors\Pages\EditInvestor;
use App\Filament\Resources\Investors\Pages\ViewInvestor;
use App\Models\Account;
use App\Models\Company;
use App\Models\FundSource;
use App\Models\Investment;
use App\Models\InvestmentDocument;
use App\Models\InvestmentProject;
use App\Models\Investor;
use App\Models\InvestorGroup;
use App\Models\InvestorNominee;
use App\Models\ProjectProfitReport;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\Investment\InvestorGroupService;
use App\Services\Investment\ProfitShareReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner request 2026-11-28: an investor can name several nominees (all shown), is a person or a company
 * (trade licence + TIN + an authorised representative), and an investment can be held by two investors
 * (one amount, one payout to the main investor).
 */
class InvestorTypesNomineesAndJointTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-28 10:00:00');
        $this->company = Company::query()->create(['name' => 'Joint Co', 'slug' => 'joint-co', 'invoice_prefix' => 'JNT', 'currency' => 'BDT', 'timezone' => 'UTC', 'is_active' => true]);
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

    private function person(string $name, string $phone, ?string $nid = null): Investor
    {
        return Investor::query()->create(['company_id' => $this->company->id, 'name' => $name, 'phone' => $phone, 'nid_number' => $nid ?? '19'.random_int(10000000000, 99999999999)]);
    }

    /** @return array<string, mixed> */
    private function companyData(array $override = []): array
    {
        return [
            'investor_type' => Investor::TYPE_COMPANY,
            'name' => 'Rupali Traders Ltd',
            'phone' => '01700000001',
            'trade_licence_number' => 'TL-2024-0099',
            'tin_number' => '123456789012',
            'representative_name' => 'Kabir Hossain',
            'representative_designation' => 'Managing Director',
            'representative_nid' => '1988123456789',
            'representative_phone' => '01800000002',
            ...$override,
        ];
    }

    // ---- Several nominees -------------------------------------------------------------------------------

    public function test_staff_add_several_nominees_on_the_investor_form_and_the_shares_must_total_one_hundred(): void
    {
        $base = ['name' => 'Abdul Karim', 'phone' => '01712345678', 'nid_number' => '1990123456789'];

        Livewire::test(CreateInvestor::class)
            ->fillForm([...$base, 'nominees' => [
                ['name' => 'Karima Begum', 'relation' => 'Wife', 'share_percent' => 60],
                ['name' => 'Rafi Karim', 'relation' => 'Son', 'share_percent' => 30],
            ]])
            ->call('create')
            ->assertHasFormErrors(['nominees']);

        $this->assertSame(0, Investor::query()->count());

        Livewire::test(CreateInvestor::class)
            ->fillForm([...$base, 'nominees' => [
                ['name' => 'Karima Begum', 'relation' => 'Wife', 'share_percent' => 60],
                ['name' => 'Rafi Karim', 'relation' => 'Son', 'share_percent' => 40],
            ]])
            ->call('create')
            ->assertHasNoFormErrors();

        $investor = Investor::query()->sole();
        $this->assertSame(['Karima Begum', 'Rafi Karim'], $investor->nominees()->pluck('name')->all());
        $this->assertSame('Karima Begum', $investor->nominee_name, 'The first nominee is mirrored on the investor.');
    }

    public function test_the_investor_page_shows_every_nominee_with_its_share(): void
    {
        $investor = $this->person('Abdul Karim', '01712345678');
        InvestorNominee::query()->create(['company_id' => $this->company->id, 'investor_id' => $investor->id, 'name' => 'Karima Begum', 'share_percent' => 60]);
        InvestorNominee::query()->create(['company_id' => $this->company->id, 'investor_id' => $investor->id, 'name' => 'Rafi Karim', 'share_percent' => 40]);

        Livewire::test(ViewInvestor::class, ['record' => $investor->getKey()])
            ->assertSee('Karima Begum')->assertSee('Rafi Karim')->assertSee('60')->assertSee('40');

        $this->assertCount(2, $investor->nomineeList());
    }

    public function test_an_investor_with_only_the_old_single_nominee_still_shows_it_and_the_edit_form_carries_it(): void
    {
        $investor = $this->person('Nurul Islam', '01999888777');
        $investor->forceFill(['nominee_name' => 'Ayesha Islam', 'nominee_phone' => '01988877766'])->save();

        $this->assertSame(['Ayesha Islam'], $investor->nomineeList()->pluck('name')->all());

        Livewire::test(EditInvestor::class, ['record' => $investor->getKey()])
            ->assertFormSet(fn (array $state): array => ['nominees' => $state['nominees']])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(1, $investor->nominees()->count(), 'Saving the form turns the old single nominee into a nominee row.');
    }

    // ---- Company investor -------------------------------------------------------------------------------

    public function test_a_company_investor_needs_trade_licence_tin_and_a_full_representative_and_no_nid(): void
    {
        Livewire::test(CreateInvestor::class)
            ->fillForm($this->companyData())
            ->call('create')
            ->assertHasNoFormErrors();

        $company = Investor::query()->sole();
        $this->assertTrue($company->isCompany());
        $this->assertNull($company->nid_number);
        $this->assertSame('TL-2024-0099', $company->investorId(), 'The trade licence number is the company\'s ID.');
        $this->assertSame('1988123456789', $company->representative_nid);
        $this->assertSame(0, $company->nominees()->count());

        foreach (['trade_licence_number', 'tin_number', 'representative_name', 'representative_designation', 'representative_nid', 'representative_phone'] as $field) {
            Livewire::test(CreateInvestor::class)
                ->fillForm($this->companyData(['phone' => '0170000'.random_int(1000, 9999), $field => null, 'trade_licence_number' => $field === 'trade_licence_number' ? null : 'TL-'.random_int(1000, 9999), 'tin_number' => $field === 'tin_number' ? null : (string) random_int(100000000, 999999999)]))
                ->call('create')
                ->assertHasFormErrors([$field => 'required']);
        }
    }

    public function test_a_trade_licence_or_tin_belongs_to_one_investor_only(): void
    {
        Investor::query()->create(['company_id' => $this->company->id, ...$this->companyData(['phone' => '01711111111'])]);

        Livewire::test(CreateInvestor::class)
            ->fillForm($this->companyData(['phone' => '01722222222', 'tin_number' => '999999999999', 'trade_licence_number' => 'tl-2024-0099 ']))
            ->call('create')
            ->assertHasFormErrors(['trade_licence_number']);

        try {
            Investor::query()->create(['company_id' => $this->company->id, ...$this->companyData(['phone' => '01733333333', 'trade_licence_number' => 'OTHER-1'])]);
            $this->fail('The same TIN must not be used twice.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('tin_number', $exception->errors());
        }

        try {
            Investor::query()->create(['company_id' => $this->company->id, 'investor_type' => 'company', 'name' => 'No papers Ltd', 'phone' => '01744444444']);
            $this->fail('A company without licence, TIN and representative must not be saved.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('trade_licence_number', $exception->errors());
            $this->assertArrayHasKey('representative_phone', $exception->errors());
        }
    }

    public function test_the_company_form_shows_company_fields_and_hides_the_personal_ones(): void
    {
        Livewire::test(CreateInvestor::class)
            ->assertFormFieldIsVisible('nid_number')
            ->assertFormFieldIsHidden('trade_licence_number')
            ->assertFormFieldIsHidden('paper_trade_licence')
            ->fillForm(['investor_type' => Investor::TYPE_COMPANY])
            ->assertFormFieldIsHidden('nid_number')
            ->assertFormFieldIsHidden('guardian_name')
            ->assertFormFieldIsHidden('paper_investor_nid')
            ->assertFormFieldIsVisible('trade_licence_number')
            ->assertFormFieldIsVisible('tin_number')
            ->assertFormFieldIsVisible('representative_name')
            ->assertFormFieldIsVisible('paper_trade_licence')
            ->assertFormFieldIsVisible('paper_tin_certificate')
            ->assertFormFieldIsVisible('paper_representative_nid');
    }

    public function test_a_company_is_asked_for_its_own_papers_and_a_person_for_theirs(): void
    {
        $company = Investor::query()->create(['company_id' => $this->company->id, ...$this->companyData()]);

        $this->assertSame(['Trade licence copy', 'TIN certificate', 'Representative NID / passport copy'], array_keys($company->documentChecklist()));
        $this->assertContains($company->getKey(), Investor::query()->missingDocuments()->pluck('id')->all());

        foreach ([InvestmentDocument::CATEGORY_TRADE_LICENCE, InvestmentDocument::CATEGORY_TIN_CERTIFICATE, InvestmentDocument::CATEGORY_REPRESENTATIVE_NID] as $category) {
            $company->documents()->create(['company_id' => $this->company->id, 'category' => $category, 'file_path' => $this->company->storageRoot().'/private/investment-documents/'.$category.'.pdf']);
        }

        $this->assertNotContains($company->getKey(), Investor::query()->missingDocuments()->pluck('id')->all());
        $this->assertSame(['NID / passport copy'], array_keys($this->person('Plain', '01755555555')->documentChecklist()));
    }

    public function test_the_company_page_shows_the_company_and_its_representative_not_a_nominee(): void
    {
        $company = Investor::query()->create(['company_id' => $this->company->id, ...$this->companyData()]);

        Livewire::test(ViewInvestor::class, ['record' => $company->getKey()])
            ->assertSee('TL-2024-0099')->assertSee('123456789012')
            ->assertSee('Kabir Hossain')->assertSee('Managing Director')
            ->assertDontSee('No nominee recorded.');
    }

    // ---- Joint investors --------------------------------------------------------------------------------

    private function projectWithJointInvestment(): array
    {
        $project = InvestmentProject::query()->create([
            'company_id' => $this->company->id, 'name' => 'Joint deal', 'duration_type' => '2_month', 'trade_cycle_days' => 60,
            'start_date' => '2026-09-10', 'end_date' => '2026-11-10', 'investor_share_percent' => 35, 'channel_partner_share_percent' => 10, 'company_share_percent' => 55, 'status' => 'closed',
        ]);
        $main = $this->person('Rahim', '01710000001');
        $co = $this->person('Karim', '01710000002');
        $main->bankAccounts()->create(['company_id' => $this->company->id, 'type' => 'bank', 'bank_name' => 'Rahim Bank', 'account_number' => 'AC-RAHIM-1']);
        Investment::query()->create(['company_id' => $this->company->id, 'project_id' => $project->id, 'investor_id' => $main->id, 'co_investor_id' => $co->id, 'amount' => 1000000, 'payment_method' => 'bank', 'invested_at' => '2026-09-10', 'status' => 'active']);
        ProjectProfitReport::query()->create(['company_id' => $this->company->id, 'project_id' => $project->id, 'machine_name' => 'Machine', 'purchase_items' => [['label' => 'Buy', 'amount' => 1000000]], 'selling_amount' => 1200000, 'local_items' => []]);

        return [$project->fresh(), $main, $co];
    }

    public function test_the_joint_investor_must_be_another_investor_of_the_same_company(): void
    {
        [$project, $main] = $this->projectWithJointInvestment();
        $other = Company::query()->create(['name' => 'Other', 'slug' => 'other', 'invoice_prefix' => 'OTH', 'currency' => 'BDT', 'timezone' => 'UTC', 'is_active' => true]);
        $foreign = Investor::query()->withoutGlobalScopes()->create(['company_id' => $other->id, 'name' => 'Foreign', 'phone' => '01799999999', 'nid_number' => '1900000000001']);

        foreach ([$main->id => 'co_investor_id', $foreign->id => 'co_investor_id'] as $coId => $field) {
            try {
                Investment::query()->create(['company_id' => $this->company->id, 'project_id' => $project->id, 'investor_id' => $main->id, 'co_investor_id' => $coId, 'amount' => 1000, 'payment_method' => 'cash', 'invested_at' => '2026-09-10']);
                $this->fail('A joint investor that is the main investor or from another company must be refused.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey($field, $exception->errors());
            }
        }
    }

    public function test_a_joint_investment_is_one_line_under_the_main_investor_and_names_both(): void
    {
        [$project, $main, $co] = $this->projectWithJointInvestment();
        $service = app(ProfitShareReportService::class);

        $lines = $service->lines($project, 3000);
        $this->assertCount(1, $lines, 'One amount, one payout line.');
        $this->assertSame('Rahim & Karim', $lines->first()['name']);
        $this->assertSame(30000.0, $lines->first()['profit']);
        $this->assertSame('Rahim Bank, AC- AC-RAHIM-1', $lines->first()['bank'], 'Paid to the main investor\'s account.');

        $this->assertCount(1, $service->lines($project, 3000, $main->id));
        $this->assertCount(1, $service->lines($project, 3000, $co->id), 'The joint investor\'s own report is the same line.');
        $this->assertFalse(InvestorResource::canDelete($co), 'A joint investor\'s record is kept: deleting it would drop the name from the investment.');
    }

    public function test_the_register_and_the_reports_print_the_joint_investor(): void
    {
        [$project, $main, $co] = $this->projectWithJointInvestment();
        $this->actingAs($this->admin)->withSession(['current_company_id' => $this->company->id]);

        $this->get(route('investments.reports.project-register', $project))->assertOk()->assertSee('Joint investor')->assertSee('Karim');
        $this->get(route('investments.reports.profit-share', $project))->assertOk()->assertSee('Rahim &amp; Karim', false);
        $this->get(route('investments.reports.profit-share-investor', ['project' => $project, 'investor' => $co->id]))->assertOk()->assertSee('Rahim &amp; Karim', false);
    }

    public function test_a_group_deposit_held_jointly_is_copied_into_each_project(): void
    {
        $group = InvestorGroup::query()->create(['company_id' => $this->company->id]);
        $main = $this->person('Rahim', '01710000001');
        $co = $this->person('Karim', '01710000002');

        $member = app(InvestorGroupService::class)->addMember($group, $main, ['amount' => 500000, 'payment_method' => 'bank', 'invested_at' => '2026-09-10', 'co_investor_id' => $co->id], $this->admin);
        $this->assertSame($co->id, $member->co_investor_id);

        $project = app(InvestorGroupService::class)->startGroup($group->fresh(), Carbon::parse('2026-09-10'), $this->admin);

        $this->assertSame($co->id, $project->investments()->sole()->co_investor_id);
        $this->assertSame('Rahim & Karim', $project->investments()->sole()->load(['investor', 'coInvestor'])->holderNames());
        $this->assertSame(1, $co->jointInvestments()->count());
    }

    public function test_staff_add_a_joint_investor_from_the_project_and_the_group_member_forms(): void
    {
        $project = InvestmentProject::query()->create([
            'company_id' => $this->company->id, 'name' => 'Open deal', 'duration_type' => '2_month', 'trade_cycle_days' => 60,
            'start_date' => '2026-12-01', 'end_date' => '2027-01-30', 'investor_share_percent' => 35, 'channel_partner_share_percent' => 10, 'company_share_percent' => 55, 'status' => 'open',
        ]);
        $main = $this->person('Rahim', '01710000001');
        $co = $this->person('Karim', '01710000002');

        Livewire::test(ProjectInvestmentsRelationManager::class, ['ownerRecord' => $project, 'pageClass' => EditInvestmentProject::class])
            ->callTableAction('create', data: ['investor_id' => $main->id, 'co_investor_id' => $main->id, 'amount' => 100000, 'payment_method' => 'cash', 'invested_at' => '2026-11-28'])
            ->assertHasTableActionErrors(['co_investor_id']);

        $this->assertSame(0, Investment::query()->count());

        Livewire::test(ProjectInvestmentsRelationManager::class, ['ownerRecord' => $project, 'pageClass' => EditInvestmentProject::class])
            ->callTableAction('create', data: ['investor_id' => $main->id, 'co_investor_id' => $co->id, 'amount' => 100000, 'payment_method' => 'cash', 'invested_at' => '2026-11-28'])
            ->assertHasNoTableActionErrors()
            ->assertSee('Karim');

        $this->assertSame($co->id, Investment::query()->sole()->co_investor_id);

        $group = InvestorGroup::query()->create(['company_id' => $this->company->id]);

        Livewire::test(MembersRelationManager::class, ['ownerRecord' => $group, 'pageClass' => ViewInvestorGroup::class])
            ->mountTableAction('create')
            ->setTableActionData(['investor_id' => $main->id, 'co_investor_id' => $co->id, 'amount' => 250000, 'payment_method' => 'bank', 'invested_at' => '2026-11-27'])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $this->assertSame($co->id, $group->members()->sole()->co_investor_id);
    }
}
