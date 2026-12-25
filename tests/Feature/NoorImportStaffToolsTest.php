<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\EmailAttachment;
use App\Models\EmailMailbox;
use App\Models\EmailMessage;
use App\Models\EmailThread;
use App\Models\FormLead;
use App\Models\ImportRecord;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\Product;
use App\Models\StaffSheet;
use App\Models\StockMovement;
use App\Models\StorefrontBlogComment;
use App\Models\StorefrontBlogPost;
use App\Models\StorefrontBlogSubscriber;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\NoorImport\ExportFile;
use App\Services\NoorImport\ImportReport;
use App\Services\NoorImport\NoorImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Step 1b import: the staff app's pieces of the Noor Solar website (unfinished forms, contact log, blog comments and
 * subscribers, stock ledger, staff sheets, staff inbox), added to a copy of tests/fixtures/noor-export.
 */
class NoorImportStaffToolsTest extends TestCase
{
    use RefreshDatabase;

    private const JINKO = 'cmwtjkuqg00027dh8a1egwp3n';

    private const LONGI = 'cmwtjkuqg00028dh8longi550w';

    private const QUOTE = 'quote-2';

    private const POST = 'cmwtjkur5000f7dh8xefgasc5';

    private const PARTS = [
        'category', 'product', 'account', 'quote_request', 'blog',
        'form_lead', 'contact_log', 'blog_comment', 'blog_subscriber', 'stock_movement', 'staff_sheet', 'email_thread',
    ];

    protected Company $company;

    protected User $sales;

    /** @var list<string> */
    protected array $folders = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
        $this->company = $this->makeCompany('Noor Solar Energy', 'noor-solar');
        app(CompanyContext::class)->set($this->company);
        $this->sales = User::factory()->create(['email' => 'sales@noor.test', 'role' => 'sales_staff', 'is_active' => true]);
        $this->sales->companies()->syncWithoutDetaching([$this->company->getKey() => ['role' => 'sales_staff', 'is_default' => true]]);
        EmailMailbox::query()->create(['company_id' => $this->company->getKey(), 'name' => 'Sales', 'address' => 'info@noor.test', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        foreach ($this->folders as $folder) {
            File::deleteDirectory($folder);
        }

        parent::tearDown();
    }

    public function test_unfinished_forms_come_in_without_old_alerts_and_tied_to_their_request(): void
    {
        $existing = FormLead::query()->create(['capture_key' => 'tab-live', 'form_id' => 'quote', 'status' => FormLead::STATUS_ABANDONED, 'phone' => '01700000009']);

        $report = $this->import();

        $typing = FormLead::query()->where('capture_key', 'tab-1')->sole();
        $this->assertSame(FormLead::STATUS_ABANDONED, $typing->status);
        $this->assertNotNull($typing->notified_at);
        $this->assertSame('01711111111', $typing->phone);
        $this->assertSame($this->product(self::JINKO)->getKey(), (int) $typing->product_id);

        $converted = FormLead::query()->where('capture_key', 'tab-2')->sole();
        $this->assertSame(FormLead::STATUS_CONVERTED, $converted->status);
        $this->assertSame($this->lead()->getKey(), (int) $converted->lead_id);

        $contacted = FormLead::query()->where('capture_key', 'tab-3')->sole();
        $this->assertSame($this->sales->getKey(), (int) $contacted->contacted_by);
        $this->assertNotNull($contacted->contacted_at);

        // Older than 90 days and never sent: the ERP would remove it anyway.
        $this->assertFalse(FormLead::query()->withTrashed()->where('capture_key', 'tab-old')->exists());
        $this->assertSame(1, $report->total('form_lead', ImportReport::SKIPPED));

        // Already sent to the ERP by the website: kept as it is.
        $this->assertSame(1, FormLead::query()->where('capture_key', 'tab-live')->count());
        $this->assertSame('01700000009', $existing->fresh()->phone);
    }

    public function test_the_contact_log_goes_to_the_lead_history_and_the_form_note(): void
    {
        $report = $this->import();

        $activity = LeadActivity::query()->where('lead_id', $this->lead()->getKey())->where('type', 'whatsapp')->where('note', 'like', 'Old website:%')->sole();
        $this->assertSame($this->sales->getKey(), (int) $activity->user_id);
        $this->assertSame('2026-12-02 10:00', $activity->created_at->copy()->utc()->format('Y-m-d H:i'));
        $this->assertStringContainsString('01722222222', $activity->note);

        $call = LeadActivity::query()->where('lead_id', $this->lead()->getKey())->where('type', 'call')->where('note', 'like', 'Old website:%')->sole();
        $this->assertStringContainsString('(failed: busy)', $call->note);
        $this->assertStringContainsString('[gone@noor.test]', $call->note);

        $this->assertStringContainsString('Call to 01711111111', (string) FormLead::query()->where('capture_key', 'tab-1')->sole()->note);
        $this->assertSame(1, $report->total('contact_log', ImportReport::SKIPPED));
    }

    public function test_the_lead_keeps_its_contact_counts_and_follow_up_without_an_old_reminder(): void
    {
        $this->import();

        $lead = $this->lead();
        $this->assertSame(2, $lead->contact_attempts);
        $this->assertSame('2026-12-02 10:00', $lead->last_contacted_at->copy()->utc()->format('Y-m-d H:i'));
        $this->assertSame($this->sales->getKey(), (int) $lead->last_contacted_by);
        $this->assertSame('2026-12-05', $lead->next_follow_up_at->format('Y-m-d'));
        $this->assertNotNull($lead->follow_up_reminded_at);
    }

    public function test_comments_replies_subscribers_and_the_articles_counts_come_in_once(): void
    {
        $this->import();

        $post = StorefrontBlogPost::query()->where('slug', 'commercial-rooftop-solar-fire-safety-bangladesh')->sole();
        $this->assertSame(7, (int) $post->likes_count);
        $this->assertSame(120, (int) $post->views_count);

        $comment = StorefrontBlogComment::query()->where('author_name', 'Karim')->sole();
        $this->assertSame($post->getKey(), (int) $comment->storefront_blog_post_id);
        $this->assertSame(3, (int) $comment->likes_count);
        $this->assertSame(StorefrontBlogComment::STATUS_APPROVED, $comment->status);

        $reply = StorefrontBlogComment::query()->where('author_name', 'Noor Solar')->sole();
        $this->assertSame($comment->getKey(), (int) $reply->parent_id);
        $this->assertSame(StorefrontBlogComment::STATUS_HIDDEN, StorefrontBlogComment::query()->where('author_name', 'Spammer')->sole()->status);
        $this->assertFalse(StorefrontBlogComment::query()->where('author_name', 'Lost')->exists());

        $this->assertSame(['a@buyer.test', 'b@buyer.test'], StorefrontBlogSubscriber::query()->orderBy('email')->pluck('email')->all());
        $this->assertSame('bn', StorefrontBlogSubscriber::query()->where('email', 'b@buyer.test')->value('locale'));

        $again = $this->import();

        $this->assertSame(7, (int) $post->fresh()->likes_count);
        $this->assertSame(4, StorefrontBlogComment::query()->count());
        $this->assertSame(4, $again->total('blog_comment', ImportReport::EXISTING));
        $this->assertSame(2, $again->total('blog_subscriber', ImportReport::EXISTING));
    }

    public function test_the_stock_ledger_is_replayed_and_ends_at_the_old_stock(): void
    {
        $this->import();

        $jinko = $this->product(self::JINKO);
        $this->assertSame(8, (int) $jinko->stock);
        $this->assertSame(['opening', 'purchase', 'sale', 'return', 'adjustment'], StockMovement::query()->where('product_id', $jinko->getKey())->orderBy('created_at')->pluck('type')->all());

        $sale = StockMovement::query()->where('product_id', $jinko->getKey())->where('type', 'sale')->sole();
        $this->assertSame(4, (int) $sale->quantity);
        $this->assertSame(15000.0, (float) $sale->unit_price);
        $this->assertSame('Rahim', $sale->customer_name);
        $this->assertSame($this->lead()->getKey(), (int) $sale->lead_id);
        $this->assertSame($this->sales->getKey(), (int) $sale->created_by);
        $this->assertSame('2026-12-03', $sale->created_at->format('Y-m-d'));

        $opening = StockMovement::query()->where('product_id', $jinko->getKey())->where('type', 'opening')->sole();
        $this->assertSame(5, (int) $opening->quantity);
        $this->assertSame(12000.0, (float) $jinko->cost_price);
        $this->assertSame(3, (int) $jinko->reorder_level);

        // No ledger rows: the old stock is one opening row.
        $this->assertSame(6, (int) $this->product(self::LONGI)->stock);

        $again = $this->import();
        $this->assertSame(8, (int) $jinko->fresh()->stock);
        $this->assertSame(0, $again->total('stock_movement', ImportReport::CREATED));
    }

    public function test_a_product_that_already_has_erp_stock_rows_is_left_alone(): void
    {
        $this->import(only: ['category', 'product']);
        $jinko = $this->product(self::JINKO);
        StockMovement::query()->create(['product_id' => $jinko->getKey(), 'type' => 'opening', 'quantity' => 2]);

        $report = $this->import();

        $this->assertSame(2, (int) $jinko->fresh()->stock);
        $this->assertStringContainsString('Jinko 620W (8)', implode("\n", $report->notes()['stock_movement'] ?? []));
    }

    public function test_staff_sheets_keep_their_grid_and_a_private_sheet_needs_its_owner(): void
    {
        $report = $this->import();

        $team = StaffSheet::query()->where('title', 'Price list')->sole();
        $this->assertSame(StaffSheet::VISIBILITY_TEAM, $team->visibility);
        $this->assertNull($team->owner_id);
        $this->assertSame('Model', $team->data['columns'][0]['title']);
        $this->assertSame(2, $team->row_count);

        $mine = StaffSheet::query()->where('title', 'My notes')->sole();
        $this->assertSame(StaffSheet::VISIBILITY_PRIVATE, $mine->visibility);
        $this->assertSame($this->sales->getKey(), (int) $mine->owner_id);

        $this->assertFalse(StaffSheet::query()->where('title', 'Secret')->exists());
        $this->assertSame(1, $report->total('staff_sheet', ImportReport::SKIPPED));
        $this->assertStringContainsString('gone@noor.test', implode("\n", $report->notes()['staff_sheet'] ?? []));
    }

    public function test_the_staff_inbox_comes_in_with_files_and_links(): void
    {
        $this->import();

        $thread = EmailThread::query()->where('subject', 'Quotation Q-2026-000002')->sole();
        $this->assertSame($this->lead()->getKey(), (int) $thread->lead_id);
        $this->assertSame(EmailThread::STATUS_OPEN, $thread->status);
        $this->assertSame(2, $thread->message_count);
        $this->assertSame(1, $thread->unread_count);
        $this->assertTrue($thread->has_attachments);

        $out = EmailMessage::query()->where('thread_id', $thread->getKey())->where('direction', EmailMessage::OUT)->sole();
        $this->assertSame($this->sales->getKey(), (int) $out->user_id);
        $this->assertSame('m1@noor.test', $out->message_id);
        $this->assertSame([['address' => 'rahim@buyer.test', 'name' => null]], $out->to_addresses);

        $file = EmailAttachment::query()->sole();
        $this->assertSame('quotation.pdf', $file->filename);
        Storage::disk('local')->assertExists($file->path);

        $this->assertSame(EmailThread::STATUS_CLOSED, EmailThread::query()->where('subject', 'Done talk')->sole()->status);
    }

    public function test_a_message_already_in_the_mailbox_is_not_copied_and_its_thread_is_used(): void
    {
        $mailbox = EmailMailbox::query()->sole();
        $thread = EmailThread::query()->create(['company_id' => $this->company->getKey(), 'mailbox_id' => $mailbox->getKey(), 'subject' => 'Received here already', 'status' => 'open']);
        EmailMessage::query()->create(['company_id' => $this->company->getKey(), 'thread_id' => $thread->getKey(), 'mailbox_id' => $mailbox->getKey(), 'direction' => 'in', 'status' => 'received', 'message_id' => 'm2@buyer.test', 'subject' => 'Re', 'sent_at' => now()]);

        $report = $this->import();

        $this->assertSame(1, EmailMessage::query()->where('message_id', 'm2@buyer.test')->count());
        $this->assertSame($thread->getKey(), (int) EmailMessage::query()->where('message_id', 'm1@noor.test')->value('thread_id'));
        $this->assertSame($this->lead()->getKey(), (int) $thread->fresh()->lead_id);
        $this->assertSame(1, $report->total('email_message', ImportReport::EXISTING));
    }

    public function test_without_a_single_mailbox_the_inbox_waits_and_says_why(): void
    {
        EmailMailbox::query()->create(['company_id' => $this->company->getKey(), 'name' => 'Other', 'address' => 'other@noor.test', 'is_active' => true]);

        $report = $this->import();

        $this->assertSame(0, EmailThread::query()->count());
        $this->assertSame(2, $report->total('email_thread', ImportReport::SKIPPED));
        $this->assertStringContainsString('--mailbox', implode("\n", $report->notes()['email_thread'] ?? []));

        $this->import(options: ['mailbox' => 'other@noor.test']);
        $this->assertSame(2, EmailThread::query()->where('mailbox_id', EmailMailbox::query()->where('address', 'other@noor.test')->value('id'))->count());
    }

    public function test_a_dry_run_writes_nothing(): void
    {
        $report = $this->import(dryRun: true);

        $this->assertGreaterThan(0, $report->total('form_lead', ImportReport::CREATED));
        $this->assertGreaterThan(0, $report->total('stock_movement', ImportReport::CREATED));
        $this->assertSame(0, FormLead::query()->count());
        $this->assertSame(0, StockMovement::query()->count());
        $this->assertSame(0, StaffSheet::query()->count());
        $this->assertSame(0, EmailThread::query()->count());
        $this->assertSame(0, StorefrontBlogComment::query()->count());
    }

    // ------------------------------------------------------------- helpers

    /** @param list<string>|null $only @param array<string, mixed> $options */
    protected function import(bool $dryRun = false, ?array $only = null, array $options = []): ImportReport
    {
        $this->folder ??= $this->exportFolder();
        $report = app(NoorImportService::class)->run($this->company, ExportFile::open($this->folder), $dryRun, [], $only ?? self::PARTS, $options);
        app(CompanyContext::class)->set($this->company);

        return $report;
    }

    protected ?string $folder = null;

    protected function lead(): Lead
    {
        return Lead::query()->where('reference', 'Q-2026-000002')->sole();
    }

    protected function product(string $oldId): Product
    {
        return Product::query()->findOrFail((int) ImportRecord::query()->where('entity', 'product')->where('source_id', $oldId)->value('record_id'));
    }

    protected function exportFolder(): string
    {
        $folder = sys_get_temp_dir().'/noor-staff-tools-test-'.uniqid();
        mkdir($folder, 0777, true);
        $this->folders[] = $folder;
        File::copyDirectory(base_path('tests/fixtures/noor-export'), $folder);

        $document = json_decode((string) file_get_contents($folder.'/noor-export.json'), true);
        $tables = &$document['tables'];
        $recent = now()->subDays(2)->toIso8601String();

        foreach ($tables['QuoteRequest'] as &$quote) {
            if ($quote['id'] === self::QUOTE) {
                $quote += ['contactAttempts' => 2, 'lastContactAt' => '2026-12-02T10:00:00.000Z', 'lastContactBy' => 'sales@noor.test', 'followUpAt' => '2026-12-05T04:00:00.000Z', 'followUpNotified' => true];
            }
        }
        unset($quote);

        foreach ($tables['Product'] as &$product) {
            if ($product['id'] === self::JINKO) {
                $product += ['stockQty' => 8, 'lowStockAt' => 3, 'costPriceBdt' => 12000];
            }

            if ($product['id'] === self::LONGI) {
                $product += ['stockQty' => 6];
            }
        }
        unset($product);

        foreach ($tables['BlogPost'] as &$post) {
            if ($post['id'] === self::POST) {
                $post += ['likesCount' => 7, 'viewsCount' => 120];
            }
        }
        unset($post);

        $tables['AdminUser'] = [
            ['id' => 'admin-sales', 'email' => 'Sales@Noor.test', 'name' => 'Sales', 'role' => 'SALES', 'isActive' => true],
            ['id' => 'admin-gone', 'email' => 'gone@noor.test', 'name' => 'Gone', 'role' => 'SALES', 'isActive' => false],
        ];
        $tables['FormLead'] = [
            ['id' => 'fl-1', 'captureKey' => 'tab-1', 'formId' => 'quote', 'phone' => '+8801711111111', 'productId' => self::JINKO, 'status' => 'CAPTURED', 'createdAt' => $recent, 'updatedAt' => $recent],
            ['id' => 'fl-2', 'captureKey' => 'tab-2', 'formId' => 'quote', 'email' => 'rahim@buyer.test', 'status' => 'CONVERTED', 'quoteId' => self::QUOTE, 'createdAt' => $recent, 'updatedAt' => $recent],
            ['id' => 'fl-3', 'captureKey' => 'tab-3', 'formId' => 'contact', 'phone' => '01733333333', 'status' => 'CONTACTED', 'contactedBy' => 'sales@noor.test', 'note' => 'Call back', 'createdAt' => $recent, 'updatedAt' => $recent],
            ['id' => 'fl-old', 'captureKey' => 'tab-old', 'formId' => 'quote', 'phone' => '01744444444', 'status' => 'ABANDONED', 'createdAt' => now()->subDays(120)->toIso8601String()],
            ['id' => 'fl-live', 'captureKey' => 'tab-live', 'formId' => 'quote', 'phone' => '01755555555', 'status' => 'ABANDONED', 'createdAt' => $recent],
        ];
        $tables['ContactLog'] = [
            ['id' => 'cl-1', 'targetType' => 'QUOTE', 'targetId' => self::QUOTE, 'channel' => 'WHATSAPP', 'to' => '01722222222', 'status' => 'OPENED_APP', 'actor' => 'sales@noor.test', 'createdAt' => '2026-12-02T10:00:00.000Z'],
            ['id' => 'cl-2', 'targetType' => 'QUOTE', 'targetId' => self::QUOTE, 'channel' => 'CALL', 'to' => '01722222222', 'status' => 'FAILED', 'error' => 'busy', 'actor' => 'gone@noor.test', 'createdAt' => '2026-12-02T09:00:00.000Z'],
            ['id' => 'cl-3', 'targetType' => 'FORM_LEAD', 'targetId' => 'fl-1', 'channel' => 'CALL', 'to' => '01711111111', 'status' => 'SENT', 'actor' => 'sales@noor.test', 'createdAt' => $recent],
            ['id' => 'cl-4', 'targetType' => 'AFFILIATE', 'targetId' => 'aff-1', 'channel' => 'EMAIL', 'to' => 'a@b.test', 'status' => 'SENT', 'actor' => 'sales@noor.test', 'createdAt' => $recent],
        ];
        $tables['BlogComment'] = [
            ['id' => 'c-1', 'postId' => self::POST, 'postSlug' => 'commercial-rooftop-solar-fire-safety-bangladesh', 'authorName' => 'Karim', 'content' => 'Very useful', 'likesCount' => 3, 'status' => 'APPROVED', 'createdAt' => '2026-12-01T10:00:00.000Z'],
            ['id' => 'c-3', 'postId' => self::POST, 'postSlug' => 'commercial-rooftop-solar-fire-safety-bangladesh', 'authorName' => 'Spammer', 'content' => 'Buy now', 'status' => 'HIDDEN', 'createdAt' => '2026-12-01T12:00:00.000Z'],
            ['id' => 'c-2', 'postId' => self::POST, 'postSlug' => 'commercial-rooftop-solar-fire-safety-bangladesh', 'authorName' => 'Noor Solar', 'content' => 'Thank you', 'status' => 'APPROVED', 'parentId' => 'c-1', 'createdAt' => '2026-12-01T11:00:00.000Z'],
            ['id' => 'c-4', 'postId' => self::POST, 'postSlug' => 'commercial-rooftop-solar-fire-safety-bangladesh', 'authorName' => 'Pending', 'content' => 'Hmm', 'status' => 'PENDING', 'createdAt' => '2026-12-01T13:00:00.000Z'],
            ['id' => 'c-5', 'postSlug' => 'a-post-that-is-gone', 'authorName' => 'Lost', 'content' => 'Where?', 'status' => 'APPROVED', 'createdAt' => '2026-12-01T13:00:00.000Z'],
        ];
        $tables['BlogSubscriber'] = [
            ['id' => 's-1', 'email' => 'A@Buyer.test', 'locale' => 'en', 'createdAt' => '2026-12-01T10:00:00.000Z'],
            ['id' => 's-2', 'email' => 'b@buyer.test', 'locale' => 'bn', 'createdAt' => '2026-12-01T10:00:00.000Z'],
            ['id' => 's-3', 'email' => 'not-an-email', 'locale' => 'en'],
        ];
        $tables['StockMovement'] = [
            ['id' => 'sm-1', 'productId' => self::JINKO, 'type' => 'IN', 'quantity' => 10, 'balanceAfter' => 15, 'unitPriceBdt' => 12000, 'actor' => 'sales@noor.test', 'createdAt' => '2026-12-02T10:00:00.000Z'],
            ['id' => 'sm-2', 'productId' => self::JINKO, 'type' => 'SALE', 'quantity' => -4, 'balanceAfter' => 11, 'unitPriceBdt' => 15000, 'customerName' => 'Rahim', 'customerPhone' => '01711111111', 'quoteId' => self::QUOTE, 'actor' => 'sales@noor.test', 'createdAt' => '2026-12-03T10:00:00.000Z'],
            ['id' => 'sm-3', 'productId' => self::JINKO, 'type' => 'RETURN', 'quantity' => 1, 'balanceAfter' => 12, 'actor' => 'sales@noor.test', 'createdAt' => '2026-12-04T10:00:00.000Z'],
            ['id' => 'sm-4', 'productId' => self::JINKO, 'type' => 'ADJUST', 'quantity' => -4, 'balanceAfter' => 8, 'note' => 'Counted', 'actor' => 'gone@noor.test', 'createdAt' => '2026-12-05T10:00:00.000Z'],
        ];
        $tables['StaffSheet'] = [
            ['id' => 'sh-1', 'title' => 'Price list', 'data' => json_encode(['columns' => [['title' => 'Model'], ['title' => 'MRP']], 'data' => [['Jinko', '15000'], ['Longi', '14000']]]), 'visibility' => 'TEAM', 'ownerId' => 'admin-gone', 'createdBy' => 'gone@noor.test', 'updatedBy' => 'sales@noor.test', 'createdAt' => '2026-12-01T10:00:00.000Z', 'updatedAt' => '2026-12-02T10:00:00.000Z'],
            ['id' => 'sh-2', 'title' => 'My notes', 'data' => json_encode(['data' => [['a']]]), 'visibility' => 'PRIVATE', 'ownerId' => 'admin-sales', 'createdBy' => 'sales@noor.test', 'updatedBy' => 'sales@noor.test'],
            ['id' => 'sh-3', 'title' => 'Secret', 'data' => json_encode(['data' => [['b']]]), 'visibility' => 'PRIVATE', 'ownerId' => 'admin-gone', 'createdBy' => 'gone@noor.test', 'updatedBy' => 'gone@noor.test'],
        ];
        $tables['EmailThread'] = [
            ['id' => 't-1', 'subject' => 'Quotation Q-2026-000002', 'customerEmail' => 'rahim@buyer.test', 'customerName' => 'Rahim', 'quoteId' => self::QUOTE, 'status' => 'OPEN', 'unreadCount' => 1, 'awaitingReply' => true, 'createdAt' => '2026-12-02T10:00:00.000Z'],
            ['id' => 't-2', 'subject' => 'Done talk', 'customerEmail' => 'x@buyer.test', 'status' => 'DONE', 'unreadCount' => 0, 'createdAt' => '2026-12-01T10:00:00.000Z'],
        ];
        $tables['EmailMessage'] = [
            ['id' => 'e-1', 'threadId' => 't-1', 'direction' => 'OUT', 'messageIdHash' => 'h1', 'messageId' => '<m1@noor.test>', 'fromEmail' => 'info@noor.test', 'toEmail' => 'rahim@buyer.test', 'subject' => 'Quotation Q-2026-000002', 'textBody' => 'Please find the quotation.', 'snippet' => 'Please', 'sentBy' => 'sales@noor.test', 'status' => 'SENT', 'attachmentsJson' => json_encode([['name' => 'quotation.pdf', 'url' => '/uploads/mail/quotation.pdf', 'mimeType' => 'application/pdf', 'size' => 9]]), 'createdAt' => '2026-12-02T10:00:00.000Z'],
            ['id' => 'e-2', 'threadId' => 't-1', 'direction' => 'IN', 'messageIdHash' => 'h2', 'messageId' => '<m2@buyer.test>', 'inReplyTo' => '<m1@noor.test>', 'fromEmail' => 'rahim@buyer.test', 'toEmail' => 'info@noor.test', 'subject' => 'Re: Quotation Q-2026-000002', 'textBody' => 'Thanks, what about delivery?', 'htmlBody' => '<p>Thanks<script>alert(1)</script></p>', 'snippet' => 'Thanks', 'status' => 'RECEIVED', 'createdAt' => '2026-12-03T10:00:00.000Z'],
            ['id' => 'e-3', 'threadId' => 't-2', 'direction' => 'IN', 'messageIdHash' => 'h3', 'messageId' => '<m3@buyer.test>', 'fromEmail' => 'x@buyer.test', 'toEmail' => 'info@noor.test', 'subject' => 'Done talk', 'textBody' => 'ok', 'snippet' => 'ok', 'status' => 'RECEIVED', 'createdAt' => '2026-12-01T10:00:00.000Z'],
        ];

        mkdir($folder.'/files/mail', 0777, true);
        file_put_contents($folder.'/files/mail/quotation.pdf', '%PDF-1.4');
        $document['files']['/uploads/mail/quotation.pdf'] = ['contentType' => 'application/pdf', 'size' => 8, 'file' => 'files/mail/quotation.pdf'];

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

        return $company;
    }
}
