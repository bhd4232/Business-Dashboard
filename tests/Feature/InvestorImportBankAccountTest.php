<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Company;
use App\Models\FundSource;
use App\Models\Investor;
use App\Models\InvestorGroup;
use App\Models\InvestorBankAccount;
use App\Models\InvestorDraft;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\Investment\InvestorImportService;
use App\Services\InvestorBankAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Owner request 2026-11-28: the investor import also reads the bank columns of the INV sheets (A/C Name, Bank,
 * Branch, A/C Number, Routing); confirming a draft makes an APPROVED payment account for the investor.
 */
class InvestorImportBankAccountTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $admin;

    private InvestorGroup $group;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create(['name' => 'Bank Co', 'slug' => 'bank-co', 'invoice_prefix' => 'BNK', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true]);
        app(CompanyContext::class)->set($this->company);
        $this->admin = User::factory()->create(['role' => 'super_admin']);
        Auth::login($this->admin);
        $account = Account::query()->create(['name' => 'Bank', 'type' => 'bank', 'opening_balance' => 100000000]);
        FundSource::query()->create(['name' => 'Investor money', 'type' => 'owner_investment', 'account_id' => $account->id]);
        // The INV sheets carry an amount per investor, so the import is aimed at an open group, as in the office.
        $this->group = InvestorGroup::query()->create(['company_id' => $this->company->id]);
    }

    /** Two rows of the owner's "INV 1 - 10/04/2026" sheet, as the owner typed them (Bangla digits, Excel-trimmed routing numbers). */
    private function sheet(): string
    {
        return implode("\n", [
            '"তাসনীম নিটিং ইন্ডাস্ট্রি (শেয়ারিং মেশিন বিনিয়োগকারীর বিবরণ), নারায়নগঞ্জ (INV 1 - 10/04/2026)",,,,,,,,,,,,,,,,',
            'SL,ইনভেস্টরদের নাম,পিতার নাম,ঠিকানা,ফোন নাম্বার,NID/Passport,নমিনীর নাম,নমিনী NID/Passport,নমিনীর ফোন নাম্বার,বিনিয়োগ (৳),স্টাম্প নং.,চেক নং.,A/C Name,Bank,Branch,A/C Number,Routing',
            '১,আবীর ওয়াদুদ মজুমদার,আব্দুল ওয়াদুদ মজুমদার,"আফতাব নগর, ঢাকা",০১৯৬২৪২৪৯৭৪,১৪৭৯৯৩৯৬০৩,ফাতেমাতুজ জোহরা,৪৬৪৭৫৬৩৯৯৬,,"200,000","৯৩৬৩৫১২, ৯৩৬৩৫১৩",NCCB/AWCA-0011280,Mr Abeer Wadud Mazumder,Eastern Bank (EBL),Gulshan Avneue,1331260244870,95261733',
            '৬,আসফাক মাহমুদ,মোঃ শাহাদাত হোসেন,"লক্ষ্মিপুর",০১৭৩২৯৪৮১০৫,৭৭৯৩৭১৮৮২১,সিরাজুম মুনিরা,৪২৩০৯২২২৪৯,০১৫১৭১৩৬৬৪৮,"200,000","৯৩৬৩৫৩৬, ৯৩৬৩৫৩৭",NCCB/AWCA-0011285,Serajum Monira,Al Arafa Islami Bank,Laxmipur,1324120006066,6894031',
            'মোট ইনভেস্টমেন্ট এমাউন্ট,,,,,,,,,400000,,,,,,,',
        ]);
    }

    private function import(string $csv): array
    {
        $path = tempnam(sys_get_temp_dir(), 'inv').'.csv';
        file_put_contents($path, $csv);

        return app(InvestorImportService::class)->importFile($path, 'INV_1.csv', ['group_id' => $this->group->id, 'payment_method' => 'bank', 'invested_at' => '2026-04-10']);
    }

    public function test_the_five_bank_columns_are_read_and_a_short_routing_number_gets_its_leading_zeros_back(): void
    {
        $result = $this->import($this->sheet());

        $this->assertSame(2, $result['created']);
        $this->assertSame([], $result['ignored_columns'], 'No column of the owner\'s sheet is left out any more.');

        $abeer = InvestorDraft::query()->where('name', 'আবীর ওয়াদুদ মজুমদার')->sole();
        $this->assertSame('Mr Abeer Wadud Mazumder', $abeer->bank_account_name);
        $this->assertSame('Eastern Bank (EBL)', $abeer->bank_name);
        $this->assertSame('Gulshan Avneue', $abeer->bank_branch);
        $this->assertSame('1331260244870', $abeer->bank_account_number);
        $this->assertSame('095261733', $abeer->bank_routing_number);
        $this->assertSame([], $abeer->blockingIssues());
        $this->assertTrue(collect($abeer->importNoteMessages())->contains(fn (string $note): bool => str_contains($note, '95261733') && str_contains($note, '095261733')));

        $asfak = InvestorDraft::query()->where('name', 'আসফাক মাহমুদ')->sole();
        $this->assertSame('006894031', $asfak->bank_routing_number);
    }

    public function test_confirming_a_draft_makes_an_approved_default_payment_account(): void
    {
        $this->import($this->sheet());
        $draft = InvestorDraft::query()->where('name', 'আবীর ওয়াদুদ মজুমদার')->sole();

        $investor = app(InvestorImportService::class)->confirm($draft);

        $account = $investor->bankAccounts()->sole();
        $this->assertSame(InvestorBankAccount::TYPE_BANK, $account->type);
        $this->assertSame(InvestorBankAccount::STATUS_APPROVED, $account->status);
        $this->assertTrue($account->is_default);
        $this->assertSame('import', $account->source);
        $this->assertSame($this->admin->id, (int) $account->approved_by);
        $this->assertSame('Mr Abeer Wadud Mazumder', $account->account_name);
        $this->assertSame('Eastern Bank (EBL)', $account->bank_name);
        $this->assertSame('Gulshan Avneue', $account->branch_name);
        $this->assertSame('1331260244870', $account->account_number);
        $this->assertSame('095261733', $account->routing_number);
        $this->assertSame('4870', $account->account_last4);
    }

    public function test_a_half_filled_bank_account_blocks_the_draft_until_it_is_completed_or_cleared(): void
    {
        $this->import($this->sheet());
        $draft = InvestorDraft::query()->where('name', 'আবীর ওয়াদুদ মজুমদার')->sole();
        $draft->update(['bank_branch' => null]);

        $this->assertStringContainsString('Branch name', implode(' ', $draft->fresh()->blockingIssues()));

        try {
            app(InvestorImportService::class)->confirm($draft->fresh());
            $this->fail('An incomplete bank account must block the confirmation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('bank_account_number', $exception->errors());
        }

        $this->assertSame(0, Investor::query()->count());

        $draft->update(['bank_branch' => 'Gulshan Avneue', 'bank_routing_number' => '1234']);
        $this->assertStringContainsString('9 digits', implode(' ', $draft->fresh()->blockingIssues()));

        $draft->update(['bank_account_name' => null, 'bank_name' => null, 'bank_branch' => null, 'bank_account_number' => null, 'bank_routing_number' => null]);
        $this->assertSame([], $draft->fresh()->blockingIssues(), 'Cleared bank details are fine: no account is made.');
        $this->assertSame(0, app(InvestorImportService::class)->confirm($draft->fresh())->bankAccounts()->count());
    }

    public function test_an_existing_investor_does_not_get_the_same_account_twice_and_keeps_their_default(): void
    {
        $this->import($this->sheet());
        $first = app(InvestorImportService::class)->confirm(InvestorDraft::query()->where('name', 'আবীর ওয়াদুদ মজুমদার')->sole());

        // The next cycle's sheet lists the same investor again with the same account: nothing is added.
        $this->import($this->sheet());
        $again = InvestorDraft::query()->where('name', 'আবীর ওয়াদুদ মজুমদার')->sole();
        $this->assertSame($first->id, $again->existing_investor_id);
        $this->assertTrue(collect($again->importNoteMessages())->contains(fn (string $note): bool => str_contains($note, 'not added again')));

        $this->assertSame([], $again->blockingIssues());

        // Confirming adds this cycle's deposit to the investor and no second copy of the account.
        app(InvestorImportService::class)->confirm($again);
        $this->assertSame(1, $first->bankAccounts()->count());

        // A different account for an investor who already has an approved default: added, approved, not the default.
        $service = app(InvestorBankAccountService::class);
        $other = $service->addImported($first, ['account_name' => 'Abeer', 'bank_name' => 'Dutch-Bangla Bank', 'branch_name' => 'Gulshan', 'account_number' => '2391520000999', 'routing_number' => '090330827'], $this->admin);

        $this->assertSame(InvestorBankAccount::STATUS_APPROVED, $other->status);
        $this->assertFalse($other->is_default);
        $this->assertSame('1331260244870', $service->defaultAccount($first)->account_number, 'Payments still go to the saved account.');

        // The very same number again is skipped.
        $this->assertNull($service->addImported($first, ['account_name' => 'Abeer', 'bank_name' => 'Dutch-Bangla Bank', 'branch_name' => 'Gulshan', 'account_number' => '2391 5200 00999', 'routing_number' => '090330827'], $this->admin));
        $this->assertSame(2, $first->bankAccounts()->count());
    }

    public function test_the_sample_csv_has_the_five_bank_columns_and_imports_cleanly(): void
    {
        $sample = config('investor_import.sample');
        $csv = implode("\n", [
            implode(',', array_map(fn ($cell) => '"'.str_replace('"', '""', $cell).'"', $sample['headings'])),
            implode(',', array_map(fn ($cell) => '"'.str_replace('"', '""', $cell).'"', $sample['rows'][0])),
        ]);

        foreach (['A/C Name', 'Bank', 'Branch', 'A/C Number', 'Routing'] as $heading) {
            $this->assertContains($heading, $sample['headings']);
        }

        $result = $this->import($csv);
        $this->assertSame(1, $result['created']);
        $this->assertSame([], $result['ignored_columns']);
        $this->assertSame([], InvestorDraft::query()->sole()->bankIssues());
    }
}
