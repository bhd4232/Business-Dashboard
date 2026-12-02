<?php

namespace Tests\Feature;

use App\Models\AttentionItem;
use App\Models\Company;
use App\Models\Customer;
use App\Models\ImportRecord;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadAttachment;
use App\Models\LeadItem;
use App\Models\Product;
use App\Models\StorefrontSetting;
use App\Models\WebsiteFormCapture;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use App\Services\Crm\AttentionQueueService;
use App\Services\CustomerAccountService;
use App\Services\NoorImport\ExportFile;
use App\Services\NoorImport\Importers\AccountImporter;
use App\Services\NoorImport\ImportReport;
use App\Services\NoorImport\NoorImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Step 6c: the website's customer accounts and quotation requests, from the export folder (tests/fixtures/noor-export).
 *
 * The fixture's accounts: Rahim (a real bcryptjs `$2b$` hash of "Correct-Horse-9"), Old Timer (`$2a$`, "Old-Pass-2024",
 * phone written +880...), Email Only (no phone), Taken Phone, Bad Hash, Site Admin (role admin) and Email Clash. Its
 * requests: Q-2026-000001 quoted and answered, 000002 new (one product, an internal note, assigned), 000003 closed,
 * 000004 spam, 000005 won (two priced items, the whole history, two files one missing), one without a number and one
 * with an unknown status.
 */
class NoorImportRequestsTest extends TestCase
{
    use RefreshDatabase;

    private const PARTS = ['category', 'product', 'account', 'quote_request', 'form_capture', 'contact_log'];

    protected Company $company;

    /** @var list<string> */
    protected array $folders = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
        $this->company = $this->makeCompany('Noor Solar Energy', 'noor-solar');
        app(CompanyContext::class)->set($this->company);
    }

    protected function tearDown(): void
    {
        foreach ($this->folders as $folder) {
            File::deleteDirectory($folder);
        }

        parent::tearDown();
    }

    // ------------------------------------------------------- password hashes

    #[DataProvider('hashes')]
    public function test_a_bcrypt_hash_is_rewritten_to_the_spelling_laravel_accepts_and_anything_else_is_refused(string $hash, ?string $expected): void
    {
        $this->assertSame($expected, AccountImporter::laravelHash($hash));
    }

    /** @return array<string, array{0: string, 1: ?string}> */
    public static function hashes(): array
    {
        $salted = 'DKlrG4HWaT7Zc1crRlWCX.JjBoPUlZkUif5.4ajBxfryt3dMzjvLS';

        return [
            '2b becomes 2y' => ['$2b$10$'.$salted, '$2y$10$'.$salted],
            '2a becomes 2y' => ['$2a$12$'.$salted, '$2y$12$'.$salted],
            '2y stays' => ['$2y$10$'.$salted, '$2y$10$'.$salted],
            'surrounding spaces' => [' $2b$10$'.$salted."\n", '$2y$10$'.$salted],
            'the buggy 2x spelling' => ['$2x$10$'.$salted, null],
            'cost too low' => ['$2b$03$'.$salted, null],
            'cost too high' => ['$2b$32$'.$salted, null],
            'too short' => ['$2b$10$abc', null],
            'too long' => ['$2b$10$'.$salted.'x', null],
            'argon' => ['$argon2id$v=19$m=65536,t=4,p=1$c29tZXNhbHQ$abc', null],
            'plain text' => ['password', null],
            'empty' => ['', null],
        ];
    }

    // ------------------------------------------------------------- accounts

    public function test_an_account_comes_in_as_a_customer_who_signs_in_with_the_old_password(): void
    {
        $this->import(dryRun: false);

        $rahim = Customer::query()->where('email', 'rahim@example.test')->sole();
        $this->assertSame('Rahim', $rahim->name);
        $this->assertSame('01711111111', $rahim->phone);
        $this->assertSame('Gazipur', $rahim->address);
        $this->assertSame('Rahim Textile', $rahim->business_name);
        $this->assertSame('website', $rahim->customer_source);
        $this->assertSame('regular', $rahim->customer_type);
        $this->assertTrue((bool) $rahim->is_active);
        $this->assertTrue($rahim->isRegistered());
        $this->assertSame('2026-01-02', $rahim->created_at->format('Y-m-d'));
        $this->assertStringStartsWith('$2y$10$', $rahim->password);

        // The real check the website's sign-in makes, with the password the customer typed on the old site.
        $this->assertTrue(Hash::check('Correct-Horse-9', $rahim->password));
        $this->assertFalse(Hash::check('wrong-password', $rahim->password));
        $this->assertSame($rahim->getKey(), app(CustomerAccountService::class)->attemptLogin('rahim@example.test', 'Correct-Horse-9')?->getKey());
        $this->assertSame($rahim->getKey(), app(CustomerAccountService::class)->attemptLogin('+8801711111111', 'Correct-Horse-9')?->getKey());
    }

    public function test_a_hash_written_with_2a_works_and_a_phone_written_with_plus_880_is_stored_the_local_way(): void
    {
        $this->import(dryRun: false);

        $old = Customer::query()->where('email', 'old@example.test')->sole();
        $this->assertSame('01822222222', $old->phone);
        $this->assertNull($old->business_name);
        $this->assertTrue(Hash::check('Old-Pass-2024', $old->password));
        $this->assertSame($old->getKey(), app(CustomerAccountService::class)->attemptLogin('old@example.test', 'Old-Pass-2024')?->getKey());
    }

    public function test_only_the_accounts_that_can_be_moved_come_in_and_the_others_are_listed(): void
    {
        Customer::query()->create(['name' => 'Past buyer', 'phone' => '01933333333']);
        Customer::query()->create(['name' => 'Clash', 'phone' => '01000000001', 'email' => 'CLASH@example.test'])->delete();

        $report = $this->import(dryRun: false);

        $this->assertSame(2, $report->total('account', ImportReport::CREATED));
        $this->assertSame(5, $report->total('account', ImportReport::SKIPPED));
        $this->assertSame(['rahim@example.test', 'old@example.test'], Customer::query()->whereNotNull('password')->orderBy('id')->pluck('email')->all());

        $notes = implode("\n", $report->notes()['account']);
        $this->assertStringContainsString('only an e-mail address', $notes);
        $this->assertStringContainsString('Email Only <emailonly@example.test>', $notes);
        $this->assertStringContainsString('not a bcrypt hash', $notes);
        $this->assertStringContainsString('Bad Hash <badhash@example.test>', $notes);
        $this->assertStringContainsString('Taken Phone (01933333333)', $notes);
        $this->assertStringContainsString('Email Clash <clash@example.test>', $notes, 'an e-mail in Trash still counts, in any letter case');
        $this->assertStringNotContainsString('Site Admin', $notes, 'an admin is not a customer and is not even listed');
    }

    public function test_a_phone_that_already_belongs_to_a_customer_is_never_taken_over(): void
    {
        $buyer = Customer::query()->create(['name' => 'Past buyer', 'phone' => '01933333333', 'address' => 'Own address']);

        $this->import(dryRun: false);

        $buyer->refresh();
        $this->assertNull($buyer->password, 'the old site never proved the phone, so the record is not adopted');
        $this->assertSame('Own address', $buyer->address);
        $this->assertSame(1, Customer::query()->where('phone', '01933333333')->count());
    }

    public function test_a_phone_of_a_customer_in_trash_is_not_used_either(): void
    {
        Customer::query()->create(['name' => 'Gone', 'phone' => '01933333333'])->delete();

        $report = $this->import(dryRun: false);

        $this->assertSame(0, Customer::query()->where('email', 'taken@example.test')->count());
        $this->assertStringContainsString('Taken Phone', implode("\n", $report->notes()['account']));
    }

    public function test_an_account_without_a_phone_is_not_made_up_a_phone(): void
    {
        $this->import(dryRun: false);

        $this->assertSame(0, Customer::query()->where('email', 'emailonly@example.test')->count());
        $this->assertSame(0, Customer::query()->whereNull('phone')->count());
    }

    public function test_an_export_made_without_accounts_moves_no_one_and_says_so(): void
    {
        $path = $this->export(function (array &$document): void {
            unset($document['tables']['User']);
            $document['withAccounts'] = false;
        });

        $report = $this->import(dryRun: false, path: $path);

        $this->assertSame(0, Customer::query()->count());
        $this->assertSame([], $report->counts()['account'] ?? []);
        $this->assertStringContainsString('without --with-accounts', implode("\n", $report->notes()['account']));
    }

    public function test_an_account_that_is_in_does_not_come_in_twice_and_keeps_a_new_password(): void
    {
        $this->import(dryRun: false);
        $rahim = Customer::query()->where('email', 'rahim@example.test')->sole();
        app(CustomerAccountService::class)->setPasswordByStaff($rahim, 'Staff-Set-Pass-1');

        $report = $this->import(dryRun: false);

        $this->assertSame(0, $report->total('account', ImportReport::CREATED));
        $this->assertSame(4, $report->total('account', ImportReport::EXISTING));
        $this->assertSame(4, Customer::query()->whereNotNull('password')->count());
        $this->assertTrue(Hash::check('Staff-Set-Pass-1', $rahim->refresh()->password));
    }

    // --------------------------------------------------------------- requests

    public function test_a_request_comes_in_as_a_website_lead_with_its_number_and_details(): void
    {
        $this->import(dryRun: false);

        $lead = Lead::query()->where('reference', 'Q-2026-000001')->sole();
        $this->assertSame('website', $lead->source);
        $this->assertSame('quoted', $lead->status);
        $this->assertSame('Rahim', $lead->name);
        $this->assertSame('01711111111', $lead->phone);
        $this->assertSame('rahim@example.test', $lead->email);
        $this->assertSame('Rahim Textile', $lead->company_name);
        $this->assertSame('Gazipur', $lead->location);
        $this->assertSame('2 containers', $lead->quantity_note);
        $this->assertSame('Need panels', $lead->note);
        $this->assertSame('/en/products/jinko-620w', $lead->source_page);
        $this->assertSame('facebook', $lead->utm_source);
        $this->assertNull($lead->utm_medium);
        $this->assertSame('Jinko 620W × 500', $lead->interest);
        $this->assertSame('2026-10-02 03:00', $lead->created_at->format('Y-m-d H:i'));
        $this->assertNull($lead->external_reference, 'the old requests are not told to the website again');
        $this->assertNull($lead->assigned_to);

        $won = Lead::query()->where('reference', 'Q-2026-000005')->sole();
        $this->assertSame(['google', 'cpc', 'spring', '/en/projects', 'Win Ltd'], [$won->utm_source, $won->utm_medium, $won->utm_campaign, $won->source_page, $won->company_name]);

        // A phone written +880... is stored the ERP's way, so a customer is found by it.
        $this->assertSame('01822222222', Lead::query()->where('reference', 'Q-2026-000002')->value('phone'));
    }

    public function test_the_request_of_a_signed_in_customer_belongs_to_their_account(): void
    {
        $this->import(dryRun: false);

        $rahim = Customer::query()->where('email', 'rahim@example.test')->sole();
        $this->assertSame($rahim->getKey(), Lead::query()->where('reference', 'Q-2026-000001')->value('submitted_by_customer_id'));
        $this->assertSame(
            Customer::query()->where('email', 'old@example.test')->value('id'),
            Lead::query()->where('reference', 'Q-2026-000002')->value('submitted_by_customer_id'),
        );
        $this->assertNull(Lead::query()->where('reference', 'Q-2026-000003')->value('submitted_by_customer_id'), 'a guest request');
    }

    public function test_the_request_of_an_account_that_was_not_moved_is_still_imported_without_the_link(): void
    {
        $this->import(dryRun: false, only: ['quote_request']);

        $this->assertSame(7, Lead::query()->withTrashed()->count());
        $this->assertSame(0, Lead::query()->withTrashed()->whereNotNull('submitted_by_customer_id')->count());
    }

    public function test_the_items_link_to_the_imported_products_and_keep_what_the_buyer_typed(): void
    {
        $this->import(dryRun: false);

        $first = Lead::query()->where('reference', 'Q-2026-000001')->sole()->items()->sole();
        $this->assertSame('Jinko 620W', $first->name);
        $this->assertSame('JKM620N', $first->model);
        $this->assertSame('500', $first->quantity);
        $this->assertSame('pcs', $first->unit_note);
        $this->assertSame(Product::query()->where('slug', 'jinko-620w')->value('id'), $first->product_id);

        // Request 5: the old order is kept (sort order, not the order of the file); a line that is not a product has none.
        $items = Lead::query()->where('reference', 'Q-2026-000005')->sole()->items;
        $this->assertSame(['Growatt 10 kW Inverter', 'Custom mounting rail'], $items->pluck('name')->all());
        $this->assertSame(Product::query()->where('slug', 'growatt-10kw')->value('id'), $items[0]->product_id);
        $this->assertNull($items[1]->product_id);
        $this->assertSame('Growatt 10 kW Inverter × 2, Custom mounting rail × 200', Lead::query()->where('reference', 'Q-2026-000005')->value('interest'));
    }

    public function test_a_request_from_before_items_existed_becomes_one_item_from_its_product(): void
    {
        $this->import(dryRun: false);

        $item = Lead::query()->where('reference', 'Q-2026-000002')->sole()->items()->sole();
        $this->assertSame('Longi 550W', $item->name);
        $this->assertSame('LR5-550', $item->model);
        $this->assertSame('300 pcs', $item->quantity);
        $this->assertSame(Product::query()->where('slug', 'longi-550w')->value('id'), $item->product_id);
    }

    public function test_an_item_of_a_product_that_was_not_imported_keeps_its_name_and_has_no_link(): void
    {
        $this->import(dryRun: false, only: ['quote_request']);

        $item = Lead::query()->where('reference', 'Q-2026-000001')->sole()->items()->sole();
        $this->assertSame('Jinko 620W', $item->name);
        $this->assertNull($item->product_id);
    }

    public function test_the_status_follows_the_owners_decision_closed_is_lost_and_spam_goes_to_trash(): void
    {
        $report = $this->import(dryRun: false);

        $this->assertSame('lost', Lead::query()->where('reference', 'Q-2026-000003')->value('status'), 'CLOSED is lost');
        $this->assertSame('won', Lead::query()->where('reference', 'Q-2026-000005')->value('status'));
        $this->assertSame('lost', Lead::query()->where('reference', 'Q-2026-000006')->value('status') ?? Lead::query()->where('name', 'No Number')->value('status'));
        $this->assertSame('new', Lead::query()->where('reference', 'Q-2026-000002')->value('status'));

        // Spam is in Trash, not gone: it can be looked at and restored.
        $this->assertNull(Lead::query()->where('reference', 'Q-2026-000004')->first());
        $spam = Lead::query()->onlyTrashed()->where('reference', 'Q-2026-000004')->sole();
        $this->assertSame('Spammer', $spam->name);
        $this->assertSame('lost', $spam->status);
        $this->assertSame(6, Lead::query()->count());
        $this->assertSame(7, $report->total('quote_request', ImportReport::CREATED));

        $spam->restore();
        $this->assertSame(7, Lead::query()->count());
    }

    public function test_an_unknown_status_comes_in_as_new_and_is_said(): void
    {
        $report = $this->import(dryRun: false);

        $this->assertSame('new', Lead::query()->where('name', 'Odd Status')->value('status'));
        $this->assertStringContainsString('"WEIRD"', implode("\n", $report->notes()['quote_request']));
    }

    public function test_a_request_without_a_number_gets_the_next_one_and_numbers_carry_on_after_the_highest(): void
    {
        $this->import(dryRun: false);

        $this->assertMatchesRegularExpression('/^Q-\d{4}-\d{6}$/', (string) Lead::query()->where('name', 'No Number')->value('reference'));
        $this->assertSame(1, Lead::query()->where('name', 'No Number')->count());
        // A request the new site receives next is numbered after every imported one of the year.
        $imported = Lead::query()->withTrashed()->where('reference', 'like', 'Q-2026-%')->pluck('reference')->sort()->last();
        $next = Lead::nextReference($this->company->getKey());

        if (now()->format('Y') === '2026') {
            $this->assertGreaterThan($imported, $next);
        }

        $this->assertMatchesRegularExpression('/^Q-\d{4}-\d{6}$/', $next);
    }

    public function test_a_number_already_used_here_is_not_renumbered_and_the_row_fails_loudly(): void
    {
        Lead::query()->create(['name' => 'A test request', 'phone' => '01700000000', 'source' => 'website', 'reference' => 'Q-2026-000003'])->delete();

        $report = $this->import(dryRun: false);

        $this->assertSame(1, $report->total('quote_request', ImportReport::FAILED));
        $this->assertSame(6, $report->total('quote_request', ImportReport::CREATED));
        $this->assertTrue($report->hasFailures());
        $this->assertStringContainsString('Q-2026-000003 was not imported', implode("\n", $report->notes()['quote_request']));
        $this->assertSame(0, Lead::query()->withTrashed()->where('name', 'Closer')->count());
        $this->assertSame(1, Lead::query()->withTrashed()->where('reference', 'Q-2026-000003')->count());
    }

    // --------------------------------------------------------------- history

    public function test_the_history_keeps_the_notes_the_status_changes_and_the_priced_lines_in_date_order(): void
    {
        $this->import(dryRun: false);

        $lead = Lead::query()->where('reference', 'Q-2026-000005')->sole();
        $lines = $lead->activities()->orderBy('created_at')->orderBy('id')->get();

        // The priced lines come first (written at the request's own time), then the old timeline in order.
        $this->assertSame('note', $lines[0]->type);
        $this->assertSame('Priced lines on the old website: Growatt 10 kW Inverter × 2 @ BDT 150,000; Custom mounting rail × 200 @ BDT 900', $lines[0]->note);

        $rest = $lines->slice(1)->values();
        $this->assertSame(['status_change', 'note', 'message', 'note', 'note', 'note'], $rest->pluck('type')->all());
        $this->assertSame('Status changed from NEW to CONTACTED [staff@example.test]', $rest[0]->note);
        $this->assertSame('Customer wants a site visit [staff@example.test]', $rest[1]->note);
        $this->assertSame('Quotation mailed [staff@example.test]', $rest[2]->note);
        $this->assertSame('Assigned to Sales [staff@example.test]', $rest[3]->note);
        $this->assertSame('quotation.pdf [staff@example.test]', $rest[4]->note);
        $this->assertSame('Accepted quotation [customer]', $rest[5]->note);
        $this->assertSame('2026-11-04 09:00', $rest[0]->created_at->format('Y-m-d H:i'));
        $this->assertSame('2026-11-04 14:00', $rest[5]->created_at->format('Y-m-d H:i'));
        $this->assertNull($rest[0]->user_id);
    }

    public function test_the_lines_of_the_old_erp_sync_and_the_submission_line_are_not_imported_and_are_counted(): void
    {
        $report = $this->import(dryRun: false);

        $texts = LeadActivity::query()->pluck('note')->implode("\n");
        $this->assertStringNotContainsString('Synced', $texts);
        $this->assertStringNotContainsString('Shipped', $texts);
        $this->assertSame(3, $report->total('quote_activity', ImportReport::SKIPPED));
        $this->assertSame(14, $report->total('quote_activity', ImportReport::CREATED), 'request 1: its priced line, a status change and the staff app\'s "reached" line; 2: its internal note and three staff app lines; 5: the priced lines and six timeline lines');
    }

    // ------------------------------------------------------------ the staff app's outreach tracking (Noor Solar move, step 8)

    public function test_the_follow_up_the_last_contact_and_the_count_of_tries_are_kept(): void
    {
        $this->import(dryRun: false);

        $first = Lead::query()->where('reference', 'Q-2026-000001')->sole();
        $this->assertSame('2026-12-10 05:00', $first->next_follow_up_at->utc()->format('Y-m-d H:i'));
        $this->assertNull($first->follow_up_reminded_at, 'no reminder went out on the old site: the ERP sends it when it is due');
        $this->assertSame('2026-11-22 10:00', $first->last_contacted_at->utc()->format('Y-m-d H:i'));
        $this->assertSame('sales@noorsolaren.com', $first->last_contacted_by);
        $this->assertSame(0, $first->contact_attempts);

        $second = Lead::query()->where('reference', 'Q-2026-000002')->sole();
        $this->assertSame(3, $second->contact_attempts);
        $this->assertNull($second->last_contacted_at);
        $this->assertEquals($second->next_follow_up_at, $second->follow_up_reminded_at, 'the reminder had already gone out: it is not sent twice');
    }

    public function test_the_staff_apps_own_history_lines_become_history_lines(): void
    {
        $this->import(dryRun: false);

        $reached = Lead::query()->where('reference', 'Q-2026-000001')->sole()->activities()->where('note', 'like', 'Reached%')->sole();
        $this->assertSame('message', $reached->type, 'a WhatsApp contact is a message');
        $this->assertSame('Reached (whatsapp): Asked for the container price [sales@noorsolaren.com]', $reached->note);
        $this->assertSame('2026-11-22', $reached->created_at->utc()->format('Y-m-d'));

        $second = Lead::query()->where('reference', 'Q-2026-000002')->sole()->activities()->pluck('type', 'note');
        $this->assertSame('call', $second['No answer (call) [sales@noorsolaren.com]']);
        $this->assertTrue($second->has('Follow-up set for 2026-11-25 05:00 [sales@noorsolaren.com]'));
        $this->assertTrue($second->has('Follow-up cleared [sales@noorsolaren.com]'));
    }

    public function test_the_contact_log_becomes_history_lines_of_the_requests_it_is_about(): void
    {
        $report = $this->import(dryRun: false);

        $first = Lead::query()->where('reference', 'Q-2026-000001')->sole()->activities()->pluck('type', 'note');
        $this->assertSame('call', $first['Call to 01711111111 (opened on the staff app) [sales@noorsolaren.com]']);
        $this->assertSame('message', $first['WhatsApp to 01711111111 (opened on the staff app) [sales@noorsolaren.com]']);

        $second = Lead::query()->where('reference', 'Q-2026-000002')->sole()->activities()->pluck('type', 'note');
        $this->assertTrue($second->has('E-mail to old@example.test — Hello (failed: Mailbox full) [sales@noorsolaren.com]'));

        // The e-mail that was SENT is not copied (the request's own history has it), the others have no history here.
        $this->assertFalse($first->keys()->contains(fn (string $note): bool => str_contains($note, 'Your quotation')));
        $this->assertSame(5, $report->total('contact_log', ImportReport::CREATED), 'two calls/messages, a failed e-mail, and two lines about unfinished forms');
        $this->assertSame(5, $report->total('contact_log', ImportReport::SKIPPED), 'the sent e-mail, an unknown request, an unknown form, an account and a thread');
        $this->assertStringContainsString('2 contact log lines were not imported', implode("\n", $report->notes()['contact_log']));
    }

    public function test_a_second_run_copies_no_contact_twice_and_a_dry_run_none(): void
    {
        $this->import(dryRun: true);
        $this->assertSame(0, LeadActivity::query()->count());

        $this->import(dryRun: false);
        $count = LeadActivity::query()->count();

        $again = $this->import(dryRun: false);

        $this->assertSame($count, LeadActivity::query()->count());
        $this->assertSame(0, $again->total('contact_log', ImportReport::CREATED));
    }

    public function test_an_export_from_before_the_outreach_columns_still_imports(): void
    {
        $path = $this->export(function (array &$document): void {
            foreach ($document['tables']['QuoteRequest'] as &$request) {
                unset($request['lastContactAt'], $request['lastContactBy'], $request['contactAttempts'], $request['followUpAt'], $request['followUpNotified']);
            }
            unset($request, $document['tables']['ContactLog']);
        });

        $this->import(dryRun: false, path: $path);

        $lead = Lead::query()->where('reference', 'Q-2026-000001')->sole();
        $this->assertNull($lead->next_follow_up_at);
        $this->assertNull($lead->last_contacted_at);
        $this->assertSame(0, $lead->contact_attempts);
    }

    // ------------------------------------------------------------ the unfinished-form log (Noor Solar move, step 8)

    public function test_unfinished_forms_come_in_with_their_status_dates_links_and_campaign(): void
    {
        $this->travelTo(Carbon::parse('2026-12-02 12:00:00'));

        $report = $this->import(dryRun: false);

        $this->assertSame(5, $report->total('form_capture', ImportReport::CREATED));
        $this->assertSame(1, $report->total('form_capture', ImportReport::SKIPPED), 'older than 90 days and never a request');
        $this->assertStringContainsString('1 unfinished forms older than 90 days', implode("\n", $report->notes()['form_capture']));

        $converted = WebsiteFormCapture::query()->where('capture_key', 'capture-key-0001')->sole();
        $this->assertSame('converted', $converted->status);
        $this->assertSame(Lead::query()->where('reference', 'Q-2026-000001')->value('id'), $converted->lead_id, 'linked to the request it became');
        $this->assertSame(Product::query()->where('slug', 'jinko-620w')->value('id'), $converted->product_id);
        $this->assertSame('Jinko 620W', $converted->product_name);
        $this->assertSame('2026-11-30', $converted->created_at->utc()->format('Y-m-d'));

        $abandoned = WebsiteFormCapture::query()->where('capture_key', 'capture-key-0002')->sole();
        $this->assertSame('abandoned', $abandoned->status);
        $this->assertSame('01833333333', $abandoned->phone, 'the phone is written the way the ERP writes it');
        $this->assertSame(['facebook', 'cpc', 'winter'], [$abandoned->utm_source, $abandoned->utm_medium, $abandoned->utm_campaign]);
        $this->assertNotNull($abandoned->notified_at);
        $this->assertSame('2026-12-01 05:10', $abandoned->updated_at->utc()->format('Y-m-d H:i'));

        $this->assertSame('captured', WebsiteFormCapture::query()->where('capture_key', 'capture-key-0003')->value('status'));
        $dismissed = WebsiteFormCapture::query()->where('capture_key', 'capture-key-0004')->sole();
        $this->assertSame(['dismissed', 'sales@noorsolaren.com', 'Not interested'], [$dismissed->status, $dismissed->contacted_by, $dismissed->note]);
        $this->assertNull(WebsiteFormCapture::query()->where('capture_key', 'capture-key-0005')->first());
    }

    public function test_the_contact_log_of_an_unfinished_form_goes_to_its_lead_or_into_its_note(): void
    {
        $this->travelTo(Carbon::parse('2026-12-02 12:00:00'));

        $this->import(dryRun: false);

        $lead = Lead::query()->where('reference', 'Q-2026-000001')->sole()->activities()->pluck('type', 'note');
        $this->assertTrue($lead->has('Call to 01711111111 (opened on the staff app) [sales@noorsolaren.com]'), 'the form became this request: the line is in its history');

        $note = WebsiteFormCapture::query()->where('capture_key', 'capture-key-0002')->value('note');
        $this->assertSame('WhatsApp to +8801833333333 (opened on the staff app) [sales@noorsolaren.com]', $note, 'the form is still a form: the line is in its note');
    }

    public function test_a_second_run_copies_no_unfinished_form_twice_and_an_old_export_still_imports(): void
    {
        $this->travelTo(Carbon::parse('2026-12-02 12:00:00'));

        $this->import(dryRun: false);
        $count = WebsiteFormCapture::query()->count();
        $again = $this->import(dryRun: false);

        $this->assertSame($count, WebsiteFormCapture::query()->count());
        $this->assertSame(0, $again->total('form_capture', ImportReport::CREATED));

        $path = $this->export(function (array &$document): void {
            unset($document['tables']['FormLead']);
        });
        $this->import(dryRun: false, path: $path, company: $this->makeCompany('Other Co', 'other-co'));
        $this->assertSame($count, WebsiteFormCapture::query()->withoutGlobalScopes()->count(), 'an export without the table brings none');
    }

    public function test_the_internal_note_of_a_request_is_kept_as_a_note_in_its_history(): void
    {
        $this->import(dryRun: false);

        $note = Lead::query()->where('reference', 'Q-2026-000002')->sole()->activities()->where('note', 'like', 'Internal note%')->sole();
        $this->assertSame('note', $note->type);
        $this->assertSame('Internal note from the old website: Call back Sunday', $note->note);
        $this->assertSame('Price for Longi?', Lead::query()->where('reference', 'Q-2026-000002')->value('note'), 'the buyers message stays the lead note');
    }

    // ---------------------------------------------------------------- files

    public function test_the_files_go_to_private_storage_and_a_file_the_export_lacks_is_noted(): void
    {
        $report = $this->import(dryRun: false);

        $first = Lead::query()->where('reference', 'Q-2026-000001')->sole()->attachments()->sole();
        $this->assertSame('boq.pdf', $first->filename);
        $this->assertSame('application/pdf', $first->mime);
        $this->assertSame(12, $first->size);

        $location = app(CompanyStorageService::class)->locatePrivate($first->path, $this->company);
        $this->assertSame('%PDF-boq-123', Storage::disk($location['disk'])->get($location['path']));
        $this->assertSame([], array_filter(Storage::disk('public')->allFiles(), fn (string $file): bool => str_contains($file, 'lead-attachments')), 'never a public address');

        // Request 5: the quotation PDF is kept; gone.pdf is not in the export, so it is listed and left out.
        $this->assertSame(['quotation.pdf'], Lead::query()->where('reference', 'Q-2026-000005')->sole()->attachments()->pluck('filename')->all());
        $this->assertStringContainsString('/uploads/quotes/gone.pdf', implode("\n", $report->notes()['quote_request']));
        $this->assertSame(2, $report->total('quote_attachment', ImportReport::CREATED));
        $this->assertSame(4, $report->total('quote_item', ImportReport::CREATED), 'one line each for requests 1 and 2, two for request 5');
    }

    // --------------------------------------------------------- Needs attention

    public function test_a_request_still_new_waits_on_needs_attention_with_its_real_age(): void
    {
        $report = $this->import(dryRun: false);

        $target = app(AttentionQueueService::class)->responseTargetMinutes($this->company);
        $this->assertGreaterThan(0, $target);

        $item = Lead::query()->where('reference', 'Q-2026-000002')->sole()->attentionItem;
        $this->assertSame('website_lead', $item->kind);
        $this->assertNull($item->resolved_at);
        $this->assertNull($item->first_response_at);
        $this->assertSame('2026-11-20 09:00', $item->opened_at->format('Y-m-d H:i'), 'its real age, not the day of the import');
        $this->assertSame($item->opened_at->copy()->addMinutes($target)->toDateTimeString(), $item->due_at->toDateTimeString());
        $this->assertSame('Longi 550W × 300 pcs', $item->note);

        // The two that are still new (2 and the unknown status) wait; nothing else does.
        $this->assertSame(2, AttentionItem::query()->whereNull('resolved_at')->count());
        $this->assertStringContainsString('2 requests are still "new"', implode("\n", $report->notes()['quote_request']));
    }

    public function test_an_answered_request_keeps_when_staff_first_answered(): void
    {
        $this->import(dryRun: false);

        $item = Lead::query()->where('reference', 'Q-2026-000001')->sole()->attentionItem;
        $this->assertSame('2026-10-02 03:00', $item->opened_at->format('Y-m-d H:i'));
        $this->assertSame('2026-10-02 05:00', $item->first_response_at->format('Y-m-d H:i'));
        $this->assertSame('2026-10-02 05:00', $item->resolved_at->format('Y-m-d H:i'));
        $this->assertSame('answered', $item->outcome);

        // A closed request that was answered keeps it too; the old answer time before the request itself (clock skew) is
        // held at the moment the request came in. One nobody ever answered has no item.
        $closed = Lead::query()->where('reference', 'Q-2026-000003')->sole()->attentionItem;
        $this->assertSame('2026-11-02 08:00', $closed->first_response_at->format('Y-m-d H:i'));
        $this->assertSame('lost', Lead::query()->where('reference', 'Q-2026-000003')->value('status'));
        $this->assertNull(Lead::query()->where('name', 'No Number')->sole()->attentionItem);

        // Spam never reaches Needs attention, even when it was "answered" on the old site.
        $spam = Lead::query()->onlyTrashed()->where('reference', 'Q-2026-000004')->sole();
        $this->assertSame(0, AttentionItem::query()->withoutGlobalScopes()->where('lead_id', $spam->getKey())->count());
    }

    public function test_the_notes_say_who_was_assigned_and_what_tracking_the_old_requests_carried(): void
    {
        $report = $this->import(dryRun: false);

        $notes = implode("\n", $report->notes()['quote_request']);
        $this->assertStringContainsString('1 requests were assigned', $notes);
        $this->assertStringContainsString('Q-2026-000001 (Shipped TRK1)', $notes);
    }

    // ------------------------------------------------- dry run, re-run, companies

    public function test_a_dry_run_writes_nothing_and_gives_the_numbers_of_the_real_run(): void
    {
        $dry = $this->import(dryRun: true);

        $this->assertSame(0, Lead::query()->withTrashed()->count());
        $this->assertSame(0, Customer::query()->count());
        $this->assertSame(0, LeadActivity::query()->count());
        $this->assertSame(0, LeadItem::query()->count());
        $this->assertSame(0, LeadAttachment::query()->count());
        $this->assertSame(0, AttentionItem::query()->count());
        $this->assertSame(0, ImportRecord::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());

        $real = $this->import(dryRun: false);

        $this->assertSame($dry->counts(), $real->counts());
        $this->assertSame($dry->filesCopied(), $real->filesCopied());
        $this->assertSame($dry->notes(), $real->notes());
    }

    public function test_running_it_again_makes_no_copies_and_keeps_what_staff_changed(): void
    {
        $this->import(dryRun: false);
        Lead::query()->where('reference', 'Q-2026-000002')->sole()->update(['status' => 'contacted', 'assigned_to' => null]);
        Lead::query()->where('reference', 'Q-2026-000005')->sole()->delete();
        $counts = [Lead::query()->withTrashed()->count(), LeadItem::query()->count(), LeadActivity::query()->count(), LeadAttachment::query()->count(), AttentionItem::query()->count()];

        $report = $this->import(dryRun: false);

        $this->assertSame(0, $report->total('quote_request', ImportReport::CREATED));
        $this->assertSame(7, $report->total('quote_request', ImportReport::EXISTING));
        $this->assertSame($counts, [Lead::query()->withTrashed()->count(), LeadItem::query()->count(), LeadActivity::query()->count(), LeadAttachment::query()->count(), AttentionItem::query()->count()]);
        $this->assertSame('contacted', Lead::query()->where('reference', 'Q-2026-000002')->value('status'));
        $this->assertNull(Lead::query()->where('reference', 'Q-2026-000005')->first(), 'a request staff trashed does not come back');
    }

    public function test_each_company_gets_its_own_requests_with_the_same_numbers(): void
    {
        $this->import(dryRun: false);
        $other = $this->makeCompany('Retail Co', 'retail-co');

        $this->import(dryRun: false, company: $other);

        $this->assertSame(7, Lead::query()->withoutGlobalScopes()->withTrashed()->where('company_id', $this->company->getKey())->count());
        $this->assertSame(7, Lead::query()->withoutGlobalScopes()->withTrashed()->where('company_id', $other->getKey())->count());
        $this->assertSame(2, Lead::query()->withoutGlobalScopes()->where('reference', 'Q-2026-000001')->count());
        $this->assertSame(2, Customer::query()->withoutGlobalScopes()->where('email', 'rahim@example.test')->count());
        $this->assertSame(2, AttentionItem::query()->withoutGlobalScopes()->whereNull('resolved_at')->where('company_id', $other->getKey())->count());
    }

    public function test_only_limits_the_run_to_the_parts_asked_for(): void
    {
        $this->import(dryRun: false, only: ['account']);

        $this->assertSame(4, Customer::query()->whereNotNull('password')->count());
        $this->assertSame(0, Lead::query()->withTrashed()->count());
    }

    public function test_the_command_prints_the_new_parts_and_imports_them(): void
    {
        $folder = $this->exportFolder();

        $this->artisan('noorsolar:import', ['path' => $folder, '--company' => 'noor-solar', '--only' => self::PARTS, '--apply' => true])
            ->expectsOutputToContain('quote_request')
            ->assertSuccessful();

        $this->assertSame(7, Lead::query()->withTrashed()->count());
        $this->assertSame(4, Customer::query()->whereNotNull('password')->count());
    }

    // ---------------------------------------------------------------- helpers

    /**
     * @param  array<string, array<string, mixed>>  $confirmations
     * @param  list<string>|null  $only
     */
    protected function import(bool $dryRun, ?string $path = null, array $confirmations = [], ?array $only = null, ?Company $company = null): ImportReport
    {
        $report = app(NoorImportService::class)->run($company ?? $this->company, ExportFile::open($path ?? $this->fixture()), $dryRun, $confirmations, $only ?? self::PARTS);
        app(CompanyContext::class)->set($company ?? $this->company);

        return $report;
    }

    protected function fixture(): string
    {
        return base_path('tests/fixtures/noor-export');
    }

    protected function exportFolder(): string
    {
        $folder = sys_get_temp_dir().'/noor-requests-test-'.uniqid();
        mkdir($folder, 0777, true);
        $this->folders[] = $folder;
        File::copyDirectory($this->fixture(), $folder);

        return $folder;
    }

    /** @param callable(array<string, mixed>&): void $change */
    protected function export(callable $change): string
    {
        $folder = $this->exportFolder();
        $document = json_decode((string) file_get_contents($folder.'/noor-export.json'), true);
        $change($document);
        file_put_contents($folder.'/noor-export.json', json_encode($document, JSON_UNESCAPED_UNICODE));

        return $folder;
    }

    protected function makeCompany(string $name, string $slug): Company
    {
        $company = Company::query()->create([
            'name' => $name,
            'slug' => $slug,
            'domain' => $slug.'.example.test',
            'domain_verified' => true,
            'invoice_prefix' => strtoupper(substr($slug, 0, 3)),
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);

        StorefrontSetting::query()->create([
            'company_id' => $company->getKey(),
            'site_type' => StorefrontSetting::SITE_NEXTJS,
            'is_published' => true,
            'nextjs_site_enabled' => true,
        ]);

        return $company->fresh();
    }
}
