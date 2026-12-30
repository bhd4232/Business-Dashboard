<?php

namespace Tests\Feature;

use App\Filament\Pages\InvestorSheetSyncSettings;
use App\Ims\Sheets\GoogleSheetsClient;
use App\Models\Account;
use App\Models\Company;
use App\Models\FundSource;
use App\Models\Investor;
use App\Models\InvestorBankAccount;
use App\Models\InvestorGroup;
use App\Models\InvestorGroupMember;
use App\Models\InvestorSheetRow;
use App\Models\InvestorSheetSync;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\Investment\InvestorGroupService;
use App\Services\Investment\InvestorSheetSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Google Sheet sync for investors (owner decisions 2026-12-30): new rows make
 * investors (and group deposits) at once, a corrected row corrects the
 * investor, money already booked is never changed from the sheet.
 */
class InvestorSheetSyncTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = ['SL', 'ইনভেস্টরদের নাম', 'পিতার নাম', 'ঠিকানা', 'ফোন নাম্বার', 'NID/Passport', 'বিনিয়োগ (৳)', 'Group', 'A/C Name', 'Bank', 'Branch', 'A/C Number', 'Routing'];

    private Company $company;

    private User $staff;

    private FundSource $fundSource;

    /** @var array<string, list<list<string>>> what the fake sheet holds, per tab */
    private array $sheet = [];

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-01-10 10:00:00');
        $this->company = Company::query()->create(['name' => 'Sheet Co', 'slug' => 'sheet-co', 'invoice_prefix' => 'SHC', 'currency' => 'BDT', 'timezone' => 'UTC', 'is_active' => true]);
        app(CompanyContext::class)->set($this->company);
        $this->staff = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        Auth::login($this->staff);

        $account = Account::query()->create(['name' => 'Bank', 'type' => 'bank', 'opening_balance' => 100000000]);
        $this->fundSource = FundSource::query()->create(['name' => 'Payouts', 'type' => 'owner_investment', 'account_id' => $account->id]);

        $test = $this;
        $this->app->instance(InvestorSheetSyncService::class, $this->app->make(InvestorSheetSyncService::class));
        app(InvestorSheetSyncService::class)->useClient(fn (string $key): GoogleSheetsClient => new class($key, $test) extends GoogleSheetsClient
        {
            public function __construct(string $key, private InvestorSheetSyncTest $test)
            {
                parent::__construct($key);
            }

            public function tabs(string $spreadsheetId): array
            {
                return array_keys($this->test->sheetTabs());
            }

            public function rows(string $spreadsheetId, array $tabs): array
            {
                return array_intersect_key($this->test->sheetTabs(), array_flip($tabs));
            }
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @return array<string, list<list<string>>> */
    public function sheetTabs(): array
    {
        return $this->sheet;
    }

    public function test_a_new_row_makes_the_investor_their_bank_account_and_the_group_deposit(): void
    {
        $group = $this->openGroup('G1');
        $this->sheet = ['INV 1' => [self::HEADER, $this->karim()]];

        $summary = $this->runSync();

        $this->assertSame(['created' => 1, 'updated' => 0, 'deposits' => 1, 'unchanged' => 0, 'issues' => 0, 'rows' => 1], $summary);
        $investor = Investor::query()->sole();
        $this->assertSame('Karim Uddin', $investor->name);
        $this->assertSame('01711000001', $investor->phone);
        $this->assertSame('1990123456789', $investor->nid_number);
        $this->assertSame('Abdul Karim', $investor->guardian_name);

        $member = InvestorGroupMember::query()->where('investor_id', $investor->id)->sole();
        $this->assertSame($group->id, $member->group_id);
        $this->assertEquals(1000000, (float) $member->amount);
        $this->assertSame('bank', $member->payment_method);
        $this->assertSame($this->staff->id, $member->received_by, 'recorded under the person who set the sync up');

        $bank = $investor->bankAccounts()->sole();
        $this->assertSame(InvestorBankAccount::STATUS_APPROVED, $bank->status);
        $this->assertTrue($bank->is_default);
        $this->assertSame('1234567890123', $bank->account_number);
        $this->assertDatabaseHas('audit_logs', ['action' => 'investor_sheet.created', 'auditable_id' => $investor->id]);
    }

    public function test_an_unchanged_row_is_left_alone_so_an_erp_edit_stays(): void
    {
        $this->openGroup('G1');
        $this->sheet = ['INV 1' => [self::HEADER, $this->karim()]];
        $this->runSync();
        $investor = Investor::query()->sole();
        $investor->update(['address' => 'Changed in the ERP']);

        $summary = $this->runSync();

        $this->assertSame(1, $summary['unchanged']);
        $this->assertSame(0, $summary['deposits'], 'the deposit is not added twice');
        $this->assertSame('Changed in the ERP', $investor->fresh()->address);
        $this->assertSame(1, InvestorGroupMember::query()->count());
    }

    public function test_a_corrected_row_corrects_the_investor_and_a_new_bank_number_becomes_the_payment_account(): void
    {
        $this->openGroup('G1');
        $this->sheet = ['INV 1' => [self::HEADER, $this->karim()]];
        $this->runSync();

        $this->sheet = ['INV 1' => [self::HEADER, $this->karim(['address' => 'House 5, Road 2, Dhaka', 'phone' => '01711000099', 'account' => '9999888877776'])]];
        $summary = $this->runSync();

        $this->assertSame(1, $summary['updated']);
        $investor = Investor::query()->sole();
        $this->assertSame('House 5, Road 2, Dhaka', $investor->address);
        $this->assertSame('01711000099', $investor->phone);
        $this->assertSame(1, InvestorGroupMember::query()->count(), 'the same deposit, not a second one');
        $default = $investor->bankAccounts()->where('is_default', true)->sole();
        $this->assertSame('9999888877776', $default->account_number);
        $this->assertDatabaseHas('audit_logs', ['action' => 'investor_sheet.corrected', 'auditable_id' => $investor->id]);
    }

    public function test_a_corrected_nid_still_finds_the_investor_by_phone(): void
    {
        $this->openGroup('G1');
        $this->sheet = ['INV 1' => [self::HEADER, $this->karim()]];
        $this->runSync();

        $this->sheet = ['INV 1' => [self::HEADER, $this->karim(['nid' => '১৯৯০১২৩৪৫৬৭৮০'])]];
        $this->runSync();

        $this->assertSame(1, Investor::query()->count());
        $this->assertSame('1990123456780', Investor::query()->sole()->nid_number);
    }

    public function test_money_already_booked_is_never_changed_from_the_sheet(): void
    {
        $this->openGroup('G1');
        $this->sheet = ['INV 1' => [self::HEADER, $this->karim()]];
        $this->runSync();

        $this->sheet = ['INV 1' => [self::HEADER, $this->karim(['amount' => '12,00,000'])]];
        $summary = $this->runSync();

        $this->assertSame(1, $summary['issues']);
        $this->assertEquals(1000000, (float) InvestorGroupMember::query()->sole()->amount);
        $row = InvestorSheetRow::query()->sole();
        $this->assertSame(InvestorSheetRow::STATUS_ISSUE, $row->status);
        $this->assertStringContainsString('differs from the deposit in the ERP', collect($row->messages)->pluck('message')->implode(' '));
    }

    public function test_new_money_for_a_running_group_waits_for_a_person(): void
    {
        $group = $this->openGroup('G4');
        $other = Investor::query()->create(['company_id' => $this->company->id, 'name' => 'First', 'phone' => '01811000000', 'nid_number' => '5555555555']);
        app(InvestorGroupService::class)->addMember($group, $other, ['amount' => 500000, 'payment_method' => 'bank', 'invested_at' => '2026-01-01'], $this->staff);
        app(InvestorGroupService::class)->startGroup($group->fresh(), Carbon::parse('2026-01-01'), $this->staff);
        $this->sheet = ['INV 4' => [self::HEADER, $this->karim(['group' => 'g4', 'amount' => '500000'])]];

        $summary = $this->runSync();

        $this->assertSame(1, $summary['created'], 'the investor is still made');
        $this->assertSame(1, $summary['issues']);
        $this->assertSame(0, InvestorGroupMember::query()->where('investor_id', Investor::query()->where('phone', '01711000001')->value('id'))->count());
        $this->assertStringContainsString('already running', collect(InvestorSheetRow::query()->sole()->messages)->pluck('message')->implode(' '));
    }

    public function test_one_person_in_two_groups_is_one_investor_with_two_deposits(): void
    {
        $this->openGroup('G1');
        $this->openGroup('G4');
        $this->sheet = ['INV' => [self::HEADER, $this->karim(), $this->karim(['group' => 'G4', 'amount' => '500000'])]];

        $summary = $this->runSync();

        $this->assertSame(2, $summary['deposits']);
        $investor = Investor::query()->sole();
        $this->assertSame(1500000.0, $investor->totalInvestedLifetime());
    }

    public function test_a_tab_can_stand_for_one_group(): void
    {
        $group = $this->openGroup('G2');
        $header = array_values(array_diff(self::HEADER, ['Group']));
        $row = $this->karim();
        unset($row[7]);
        $this->sheet = ['Group two' => [$header, array_values($row)], 'Notes' => [['just a note']]];
        $sync = $this->connect(tabs: [['tab' => 'Group two', 'group_id' => $group->id]]);

        app(InvestorSheetSyncService::class)->run($sync);

        $this->assertSame($group->id, InvestorGroupMember::query()->sole()->group_id);
    }

    public function test_a_row_without_nid_for_a_new_person_needs_attention_and_makes_nothing(): void
    {
        $this->sheet = ['INV 1' => [self::HEADER, $this->karim(['nid' => '', 'group' => '', 'amount' => ''])]];

        $summary = $this->runSync();

        $this->assertSame(1, $summary['issues']);
        $this->assertSame(0, Investor::query()->count());
        $this->assertStringContainsString('NID / passport number is missing', collect(InvestorSheetRow::query()->sole()->messages)->pluck('message')->implode(' '));
    }

    public function test_the_real_client_signs_in_as_the_service_account_and_reads_formatted_values(): void
    {
        app(InvestorSheetSyncService::class)->useClient(fn (string $key): GoogleSheetsClient => new GoogleSheetsClient($key));
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'token-1', 'expires_in' => 3600]),
            'sheets.googleapis.com/v4/spreadsheets/*/values:batchGet*' => Http::response(['valueRanges' => [['values' => [self::HEADER, $this->karim(['group' => '', 'amount' => ''])]]]]),
        ]);
        $sync = $this->connect(tabs: [['tab' => 'INV 1', 'group_id' => null]]);

        $summary = app(InvestorSheetSyncService::class)->run($sync);

        $this->assertSame(1, $summary['created']);
        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'oauth2.googleapis.com/token') && str_contains((string) $request->body(), 'jwt-bearer'));
        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'valueRenderOption=FORMATTED_VALUE') && $request->hasHeader('Authorization', 'Bearer token-1'));
    }

    public function test_a_sheet_that_is_not_shared_says_whom_to_share_it_with(): void
    {
        app(InvestorSheetSyncService::class)->useClient(fn (string $key): GoogleSheetsClient => new GoogleSheetsClient($key));
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'token-2', 'expires_in' => 3600]),
            'sheets.googleapis.com/*' => Http::response(['error' => ['code' => 403]], 403),
        ]);
        $sync = $this->connect();

        try {
            app(InvestorSheetSyncService::class)->run($sync);
            $this->fail('the run should fail');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('sync@zamzam-erp.iam.gserviceaccount.com', $exception->getMessage());
        }

        $this->assertSame(InvestorSheetSync::STATUS_FAILED, $sync->fresh()->last_status);
        $this->assertStringContainsString('not shared', (string) $sync->fresh()->last_error);
    }

    public function test_a_group_written_wrongly_and_corrected_does_not_book_the_money_twice(): void
    {
        $this->openGroup('G1');
        $right = $this->openGroup('G2');
        $this->sheet = ['INV' => [self::HEADER, $this->karim()]];
        $this->runSync();

        $this->sheet = ['INV' => [self::HEADER, $this->karim(['group' => 'G2'])]];
        $summary = $this->runSync();

        $this->assertSame(0, $summary['deposits']);
        $this->assertSame(1, $summary['issues']);
        $this->assertSame(1, InvestorGroupMember::query()->count());
        $this->assertStringContainsString('money of this investor that the sheet does not show', $this->messages());

        // The wrong deposit is removed on the group page; the sheet then books the right group.
        InvestorGroupMember::query()->sole()->delete();
        $this->assertSame(1, $this->runSync()['deposits']);
        $this->assertSame($right->id, InvestorGroupMember::query()->sole()->group_id);
    }

    public function test_money_already_in_the_erp_that_the_sheet_does_not_show_is_not_added_to_again(): void
    {
        $old = $this->openGroup('G1');
        $this->openGroup('G2');
        $investor = Investor::query()->create(['company_id' => $this->company->id, 'name' => 'Karim Uddin', 'phone' => '01711000001', 'nid_number' => '1990123456789']);
        app(InvestorGroupService::class)->addMember($old, $investor, ['amount' => 1000000, 'payment_method' => 'bank', 'invested_at' => '2026-01-01'], $this->staff);
        $this->sheet = ['INV' => [self::HEADER, $this->karim(['group' => 'G2'])]];

        $summary = $this->runSync();

        $this->assertSame(0, $summary['deposits']);
        $this->assertSame(1, InvestorGroupMember::query()->count());
    }

    public function test_a_removed_deposit_does_not_come_back_from_the_sheet(): void
    {
        $this->openGroup('G1');
        $this->sheet = ['INV' => [self::HEADER, $this->karim()]];
        $this->runSync();
        InvestorGroupMember::query()->sole()->delete();

        $this->sheet = ['INV' => [self::HEADER, $this->karim(['address' => 'A new address'])]];
        $summary = $this->runSync();

        $this->assertSame(0, InvestorGroupMember::query()->count());
        $this->assertSame(1, $summary['issues']);
        $this->assertStringContainsString('was removed in the ERP', $this->messages());
    }

    public function test_two_people_with_one_phone_never_overwrite_each_other(): void
    {
        $this->sheet = ['INV' => [
            self::HEADER,
            $this->karim(['group' => '', 'amount' => '']),
            $this->karim(['name' => 'Rahim Uddin', 'nid' => '2222222222', 'group' => '', 'amount' => '']),
        ]];

        $this->runSync();
        $summary = $this->runSync();

        $this->assertSame(1, $summary['issues']);
        $investor = Investor::query()->sole();
        $this->assertSame('Karim Uddin', $investor->name);
        $this->assertSame('1990123456789', $investor->nid_number);
    }

    public function test_a_mistyped_nid_does_not_rewrite_another_investor(): void
    {
        $other = Investor::query()->create(['company_id' => $this->company->id, 'name' => 'Someone Else', 'phone' => '01999000000', 'nid_number' => '1990123456789']);
        $this->sheet = ['INV' => [self::HEADER, $this->karim(['group' => '', 'amount' => ''])]];

        $summary = $this->runSync();

        $this->assertSame(1, $summary['issues']);
        $this->assertSame('Someone Else', $other->fresh()->name);
        $this->assertSame(1, Investor::query()->count());
    }

    public function test_changing_nid_and_phone_at_once_never_makes_a_second_investor(): void
    {
        $this->openGroup('G1');
        $this->sheet = ['INV' => [self::HEADER, $this->karim()]];
        $this->runSync();

        $this->sheet = ['INV' => [self::HEADER, $this->karim(['nid' => '3333333333', 'phone' => '01511000000'])]];
        $this->runSync();
        $summary = $this->runSync();

        $this->assertSame(1, $summary['issues']);
        $this->assertSame(1, Investor::query()->count());
        $this->assertSame(1, InvestorGroupMember::query()->count());
    }

    public function test_the_same_person_twice_for_one_group_is_one_deposit_and_a_warning(): void
    {
        $this->openGroup('G1');
        $this->sheet = ['INV' => [self::HEADER, $this->karim(), $this->karim()]];

        $this->runSync();
        $summary = $this->runSync();

        $this->assertSame(1, $summary['issues']);
        $this->assertStringContainsString('twice for group', $this->messages());
        $this->assertSame(1, InvestorGroupMember::query()->count());
    }

    public function test_two_runs_cannot_overlap(): void
    {
        $sync = $this->connect();
        $lock = Cache::lock('investor-sheet-sync:'.$sync->id, 600);
        $lock->get();

        $this->expectExceptionMessage('being synced right now');

        try {
            app(InvestorSheetSyncService::class)->run($sync);
        } finally {
            $lock->release();
        }
    }

    public function test_googles_refusals_say_what_to_do(): void
    {
        app(InvestorSheetSyncService::class)->useClient(fn (string $key): GoogleSheetsClient => new GoogleSheetsClient($key));
        $sync = $this->connect();
        $answers = [
            [400, 'This operation is not supported for this document', 'Excel file, not a Google Sheet'],
            [400, "Unable to parse range: 'INV 9'", 'was not found in the sheet'],
            [403, 'Google Sheets API has not been used in project 123 before or it is disabled.', 'is not turned on'],
            [500, 'Internal error encountered.', 'Internal error encountered.'],
        ];
        $next = 0;
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'token-3', 'expires_in' => 3600]),
            'sheets.googleapis.com/*' => function () use (&$next, $answers) {
                return Http::response(['error' => ['code' => $answers[$next][0], 'message' => $answers[$next][1]]], $answers[$next][0]);
            },
        ]);

        foreach ($answers as $index => [, , $expected]) {
            $next = $index;

            try {
                app(InvestorSheetSyncService::class)->testConnection($sync);
                $this->fail('the connection should fail');
            } catch (\RuntimeException $exception) {
                $this->assertStringContainsString($expected, $exception->getMessage());
            }
        }
    }

    public function test_the_settings_page_saves_the_key_encrypted_and_shows_whom_to_share_with(): void
    {
        Livewire::test(InvestorSheetSyncSettings::class)
            ->set('data.enabled', true)
            ->set('data.spreadsheet', 'https://docs.google.com/spreadsheets/d/1AbCdEfGhIjKlMnOpQrStUvWxYz0123456789/edit#gid=0')
            ->set('data.service_account_json', $this->serviceAccountJson())
            ->set('data.payment_method', 'cash')
            ->call('save')
            ->assertHasNoErrors();

        $sync = InvestorSheetSync::query()->sole();
        $this->assertSame('1AbCdEfGhIjKlMnOpQrStUvWxYz0123456789', $sync->spreadsheet_id);
        $this->assertSame('sync@zamzam-erp.iam.gserviceaccount.com', $sync->serviceAccountEmail());
        $this->assertSame($this->staff->id, $sync->run_as_user_id);
        $this->assertStringNotContainsString('service_account', (string) DB::table('investor_sheet_syncs')->value('service_account_json'), 'the key is encrypted at rest');

        Livewire::test(InvestorSheetSyncSettings::class)->assertSee('sync@zamzam-erp.iam.gserviceaccount.com');
    }

    public function test_the_settings_page_refuses_a_key_that_is_not_a_service_account(): void
    {
        Livewire::test(InvestorSheetSyncSettings::class)
            ->set('data.spreadsheet', 'https://docs.google.com/spreadsheets/d/1AbCdEfGhIjKlMnOpQrStUvWxYz0123456789/edit')
            ->set('data.service_account_json', '{"hello": "world"}')
            ->call('save')
            ->assertHasErrors(['data.service_account_json']);

        $this->assertSame(0, InvestorSheetSync::query()->count());
    }

    public function test_only_people_who_manage_investments_open_the_page(): void
    {
        $this->assertTrue(InvestorSheetSyncSettings::canAccess(), 'a super admin opens it');

        $accountant = User::factory()->create(['role' => 'accountant', 'is_active' => true]);
        $this->actingAs($accountant);
        $this->assertFalse($accountant->hasPermission('investments.manage'));
        $this->assertFalse(InvestorSheetSyncSettings::canAccess());

        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $this->actingAs($manager);
        $this->assertTrue(InvestorSheetSyncSettings::canAccess());
    }

    public function test_the_command_syncs_only_companies_that_turned_it_on_and_is_scheduled(): void
    {
        $this->openGroup('G1');
        $this->sheet = ['INV 1' => [self::HEADER, $this->karim()]];
        $sync = $this->connect();
        $sync->update(['enabled' => false]);

        $this->artisan('investments:sync-sheets')->assertSuccessful();
        $this->assertSame(0, Investor::query()->count());

        $sync->update(['enabled' => true]);
        $this->artisan('investments:sync-sheets')->assertSuccessful();
        $this->assertSame(1, Investor::query()->withoutGlobalScopes()->count());

        $this->artisan('schedule:list')->expectsOutputToContain('investments:sync-sheets')->assertSuccessful();
    }

    // ------------------------------------------------------------ helpers

    /** @return array<string, mixed> */
    private function runSync(): array
    {
        $sync = InvestorSheetSync::query()->first() ?? $this->connect();

        return app(InvestorSheetSyncService::class)->run($sync->fresh());
    }

    private function connect(array $tabs = []): InvestorSheetSync
    {
        return InvestorSheetSync::query()->create([
            'company_id' => $this->company->id,
            'enabled' => true,
            'spreadsheet_id' => '1AbCdEfGhIjKlMnOpQrStUvWxYz0123456789',
            'service_account_json' => $this->serviceAccountJson(),
            'payment_method' => 'bank',
            'tabs' => $tabs,
            'run_as_user_id' => $this->staff->id,
        ]);
    }

    /** Every row message of the last run. */
    private function messages(): string
    {
        return InvestorSheetRow::query()->get()->flatMap(fn (InvestorSheetRow $row): array => collect($row->messages)->pluck('message')->all())->implode(' ');
    }

    private function openGroup(string $code): InvestorGroup
    {
        return InvestorGroup::query()->create(['company_id' => $this->company->id, 'group_code' => $code, 'name' => 'Group '.$code, 'payout_fund_source_id' => $this->fundSource->id]);
    }

    /** @return list<string> one sheet row, as Google shows it */
    private function karim(array $change = []): array
    {
        $values = [...[
            'name' => 'Karim Uddin', 'guardian' => 'Abdul Karim', 'address' => 'Mirpur, Dhaka', 'phone' => '০১৭১১০০০০০১', 'nid' => '১৯৯০১২৩৪৫৬৭৮৯',
            'amount' => '10,00,000', 'group' => 'G1', 'account' => '1234567890123',
        ], ...$change];

        return ['১', $values['name'], $values['guardian'], $values['address'], $values['phone'], $values['nid'], $values['amount'], $values['group'], 'Karim Uddin', 'Dutch-Bangla Bank', 'Mirpur', $values['account'], '090261725'];
    }

    private function serviceAccountJson(): string
    {
        static $pem = null;

        if ($pem === null) {
            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            openssl_pkey_export($key, $pem);
        }

        return (string) json_encode([
            'type' => 'service_account',
            'project_id' => 'zamzam-erp',
            'private_key_id' => 'abc123',
            'private_key' => $pem,
            'client_email' => 'sync@zamzam-erp.iam.gserviceaccount.com',
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ]);
    }
}
