<?php

namespace Tests\Feature;

use App\Jobs\DispatchWebsiteWebhookJob;
use App\Models\AttentionItem;
use App\Models\Category;
use App\Models\Company;
use App\Models\Customer;
use App\Models\ImportRecord;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadItem;
use App\Models\Product;
use App\Models\ProductSpec;
use App\Models\StockMovement;
use App\Models\StorefrontBlogPost;
use App\Models\StorefrontCaseStudy;
use App\Models\StorefrontFaq;
use App\Models\StorefrontPortalRequest;
use App\Models\StorefrontProject;
use App\Models\StorefrontRedirect;
use App\Models\StorefrontSetting;
use App\Models\StorefrontTeamMember;
use App\Models\StorefrontTestimonial;
use App\Services\CompanyContext;
use App\Services\NoorImport\ImportReport;
use App\Services\TasneemImport\TasneemExportFile;
use App\Services\TasneemImport\TasneemImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Website-admin move, step 2b: `tasneem:import` brings the Tasneem Knit website's export
 * (tests/fixtures/tasneem-export, written in the format of the website's scripts/export-for-erp.ts by hand; no real
 * customer data) into one company. Built like the Noor Solar import and its tests.
 */
class TasneemImportTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    /** @var list<string> */
    protected array $folders = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
        $this->company = $this->makeCompany('Tasneem Knit Industry', 'tasneem-knit');
        app(CompanyContext::class)->set($this->company);
    }

    protected function tearDown(): void
    {
        foreach ($this->folders as $folder) {
            File::deleteDirectory($folder);
        }

        parent::tearDown();
    }

    // -------------------------------------------------------------- dry run

    public function test_a_dry_run_writes_nothing_anywhere(): void
    {
        $setting = StorefrontSetting::nextjsFor($this->company->getKey());
        $report = $this->import(dryRun: true, withAccounts: true);

        $this->assertSame(0, Category::query()->count());
        $this->assertSame(0, Product::query()->count());
        $this->assertSame(0, StorefrontBlogPost::query()->count());
        $this->assertSame(0, Lead::query()->withTrashed()->count());
        $this->assertSame(0, Customer::query()->count());
        $this->assertSame(0, ImportRecord::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertNull($setting->fresh()->legal_name);

        // ... but it found what a real run would do.
        $this->assertSame(4, $report->total('category', ImportReport::CREATED));
        $this->assertSame(3, $report->total('product', ImportReport::CREATED));
        $this->assertSame(2, $report->total('quote', ImportReport::CREATED));
        $this->assertGreaterThan(0, $report->filesCopied());
    }

    public function test_a_dry_run_and_the_real_run_that_follows_give_the_same_numbers(): void
    {
        $confirm = $this->confirmEverything();

        $dry = $this->import(dryRun: true, confirmations: $confirm, withAccounts: true);
        $real = $this->import(dryRun: false, confirmations: $confirm, withAccounts: true);

        $this->assertSame($dry->counts(), $real->counts());
        $this->assertSame($dry->filesCopied(), $real->filesCopied());
        $this->assertSame($dry->notes(), $real->notes());
    }

    public function test_a_dry_run_does_not_tell_the_website_and_a_real_run_tells_it_once(): void
    {
        Queue::fake();
        $this->webhookOn();

        $this->import(dryRun: true, confirmations: $this->confirmEverything());
        Queue::assertNotPushed(DispatchWebsiteWebhookJob::class);

        $this->import(dryRun: false, confirmations: $this->confirmEverything());
        Queue::assertPushed(DispatchWebsiteWebhookJob::class, 1);
    }

    // ------------------------------------------------------------ catalogue

    public function test_categories_come_in_with_parent_key_fact_tags_and_bangla(): void
    {
        $this->import(dryRun: false);

        $circular = Category::query()->where('slug', 'circular-knitting')->sole();
        $this->assertNull($circular->parent_id);
        $this->assertSame('14G – 44G', $circular->key_fact);
        $this->assertSame('T-Shirts, Fleece', $circular->tags);
        $this->assertSame('Circular machinery', $circular->tagline);
        $this->assertSame('সার্কুলার নিটিং মেশিন', $circular->translationFor('name', 'bn'));
        $this->assertSame('সার্কুলার মেশিনারি', $circular->translationFor('tagline', 'bn'));

        // The static category names its parent; the database one gets it from the machines.
        $this->assertSame($circular->getKey(), Category::query()->where('slug', 'interlock')->sole()->parent_id);
        $single = Category::query()->where('slug', 'single-jersey')->sole();
        $this->assertSame($circular->getKey(), $single->parent_id);
        $this->assertSame('shirt', $single->icon);
        $this->assertNull(Category::query()->where('slug', 'dyeing')->sole()->parent_id);
    }

    public function test_a_category_already_here_is_kept_and_never_put_under_another(): void
    {
        $mine = Category::query()->create(['name' => 'My single jersey', 'slug' => 'single-jersey']);

        $report = $this->import(dryRun: false);

        $this->assertSame(3, $report->total('category', ImportReport::CREATED));
        $this->assertSame('My single jersey', $mine->fresh()->name);
        $this->assertNull($mine->fresh()->parent_id);
        $this->assertSame($mine->getKey(), Product::query()->where('slug', 'jl-sj-30')->sole()->category_id, 'the machines go into the category that is here');
    }

    public function test_a_machine_becomes_a_product_with_specification_rows_pictures_price_and_stock(): void
    {
        $this->import(dryRun: false);

        $product = Product::query()->where('slug', 'jl-sj-30')->sole();
        $this->assertSame('Jiunn Long SJ 30', $product->name);
        $this->assertSame('JL-SJ-30', $product->sku);
        $this->assertSame('Jiunn Long', $product->brand);
        $this->assertSame(Product::AVAILABILITY_IN_STOCK, $product->availability_mode);
        $this->assertTrue((bool) $product->show_price);
        $this->assertEquals(1500000, $product->price);
        $this->assertTrue((bool) $product->is_active);
        $this->assertSame(Category::query()->where('slug', 'single-jersey')->sole()->getKey(), $product->category_id);
        $this->assertSame("Good machine.\n\n- Fast\n- Quiet", $product->description);
        $this->assertSame("ভালো মেশিন।\n\n- দ্রুত", $product->translationFor('description', 'bn'));
        $this->assertSame('জিউন লং এসজে ৩০', $product->translationFor('name', 'bn'));
        $this->assertSame('Jiunn Long SJ 30 price', $product->meta_title);
        $this->assertSame('2026-10-01', $product->created_at->format('Y-m-d'));

        // The primary gallery picture comes first; its full link to the old site and its path are one picture.
        $this->assertSame('JL-ONE', Storage::disk('public')->get($product->image));
        $this->assertCount(1, $product->gallery_images);
        $this->assertSame('JL-TWO', Storage::disk('public')->get($product->gallery_images[0]));

        $specs = ProductSpec::query()->where('product_id', $product->getKey())->orderBy('sort_order')->get();
        $this->assertSame(
            ['Manufacturer', 'Machine type', 'Cylinder diameter', 'Gauge', 'Feeders', 'Fabric type', 'Application', 'Country of origin', 'Warranty'],
            $specs->pluck('label')->all(),
        );
        $this->assertSame('90', $specs->firstWhere('label', 'Feeders')->value);
        $this->assertSame("T-shirts\nPolo", $specs->firstWhere('label', 'Application')->value);
        $this->assertSame("টি-শার্ট\nপোলো", $specs->firstWhere('label', 'Application')->translationFor('value', 'bn'));

        $movement = StockMovement::query()->where('product_id', $product->getKey())->sole();
        $this->assertSame('opening', $movement->type);
        $this->assertSame(2, (int) $movement->quantity);
    }

    public function test_a_draft_machine_without_a_price_and_a_static_machine(): void
    {
        $this->import(dryRun: false);

        $draft = Product::query()->where('slug', 'draft-dyeing')->sole();
        $this->assertFalse((bool) $draft->is_active);
        $this->assertFalse((bool) $draft->show_price);
        $this->assertSame(Product::AVAILABILITY_ON_REQUEST, $draft->availability_mode);
        $this->assertSame(0, StockMovement::query()->where('product_id', $draft->getKey())->count());

        $static = Product::query()->where('slug', 'yu-yuan-34')->sole();
        $this->assertSame(Product::AVAILABILITY_OUT_OF_STOCK, $static->availability_mode);
        $this->assertSame(Category::query()->where('slug', 'interlock')->sole()->getKey(), $static->category_id);
        $this->assertSame('YU-PIC', Storage::disk('public')->get($static->image));
        $this->assertSame('18G – 36G', ProductSpec::query()->where('product_id', $static->getKey())->where('label', 'Gauge')->sole()->value);
    }

    public function test_a_product_the_website_had_pushed_to_the_erp_is_kept_and_only_gets_its_missing_spec_rows(): void
    {
        $mine = Product::query()->create(['name' => 'JL from the ERP', 'sku' => 'JL-SJ-30', 'price' => 10, 'sale_price' => 10]);

        $report = $this->import(dryRun: false);

        $this->assertSame(2, $report->total('product', ImportReport::CREATED));
        $this->assertSame(1, $report->total('product', ImportReport::EXISTING));
        $this->assertSame('JL from the ERP', $mine->fresh()->name);
        $this->assertEquals(10, $mine->fresh()->price);
        $this->assertSame(9, ProductSpec::query()->where('product_id', $mine->getKey())->count());
        $this->assertSame(0, StockMovement::query()->where('product_id', $mine->getKey())->count());
        $this->assertStringContainsString('JL-SJ-30', implode("\n", $report->notes()['product']));
    }

    // ------------------------------------------------------------------ blog

    public function test_blog_posts_from_the_database_and_the_code_with_their_covers(): void
    {
        $report = $this->import(dryRun: false);

        $this->assertSame(3, $report->total('blog', ImportReport::CREATED));

        $live = StorefrontBlogPost::query()->where('slug', 'knitting-basics')->sole();
        $this->assertTrue($live->is_published);
        $this->assertSame('2026-10-05', $live->published_at->format('Y-m-d'));
        $this->assertSame('knit, basics', $live->tags);
        $this->assertSame('Admin Staff', $live->author_name);
        $this->assertSame('নিটিং বেসিক', $live->translationFor('title', 'bn'));
        $this->assertSame('বাংলা লেখা', $live->translationFor('content', 'bn'));
        $this->assertSame('POOL-COVER', Storage::disk('public')->get($live->cover_image), 'the cover the website assigned');

        $draft = StorefrontBlogPost::query()->where('slug', 'draft-post')->sole();
        $this->assertFalse($draft->is_published);
        $this->assertNull($draft->cover_image, 'a generated title card is a page, not a file');

        $this->assertSame('STATIC-COVER', Storage::disk('public')->get(StorefrontBlogPost::query()->where('slug', 'static-article')->sole()->cover_image));

        $notes = implode("\n", $report->notes()['blog']);
        $this->assertStringContainsString('blog category', $notes);
        $this->assertStringContainsString('knitting-basics', $notes, 'a post with /uploads/ pictures in its text is listed');
    }

    // ------------------------------------------------- the owner's yes (samples)

    public function test_sample_content_waits_for_the_owners_yes_and_is_listed_for_review(): void
    {
        $report = $this->import(dryRun: false);

        $review = $report->reviewRows();
        $this->assertSame(['gallery-1'], array_keys($review['project']));
        $this->assertSame(['rahman-fashions'], array_keys($review['case_study']));
        $this->assertCount(1, $review['faq']);
        $this->assertSame(['TK-QUOTE-CCCCCCCCCCCC'], array_keys($review['quote']));
        $this->assertArrayHasKey('status', $review['quote']['TK-QUOTE-CCCCCCCCCCCC']);

        $this->assertSame(1, StorefrontProject::query()->count());
        $this->assertSame(['own-review'], StorefrontCaseStudy::query()->pluck('slug')->all());
        $this->assertSame(2, StorefrontFaq::query()->count());
        $this->assertSame(1, $report->total('project', ImportReport::SKIPPED), 'a seed item never shown is skipped');
    }

    public function test_confirmed_samples_come_in(): void
    {
        $this->import(dryRun: false, confirmations: $this->confirmEverything());

        $seed = StorefrontProject::query()->where('slug', 'seed-installation')->sole();
        $this->assertSame('SEED-PIC', Storage::disk('public')->get($seed->image));
        $this->assertNull($seed->thumbnail, 'a thumbnail that is the picture itself is not copied twice');
        $this->assertSame(Category::query()->where('slug', 'circular-knitting')->sole()->getKey(), $seed->category_id);

        $study = StorefrontCaseStudy::query()->where('slug', 'rahman-fashions')->sole();
        $this->assertSame(StorefrontCaseStudy::STATUS_APPROVED, $study->status);
        $this->assertSame('Overlay headline', $study->headline, 'the approved database row lays its fields over the built-in one');
        $this->assertSame('ওভারলে শিরোনাম', $study->translationFor('headline', 'bn'));
        $this->assertSame('Static summary.', $study->summary);
        $this->assertSame("Background.\n\nSolution.", $study->story);
        $this->assertSame('https://images.unsplash.com/photo-1.jpg', $study->person_image);
        $this->assertSame('drive', $study->video_type);
        $this->assertSame('CAT-PIC', Storage::disk('public')->get($study->video_thumbnail));
        $this->assertSame('Machine on the floor', $study->gallery[0]['caption']);

        $this->assertSame(3, StorefrontFaq::query()->count());
    }

    public function test_a_closed_quote_needs_a_confirmed_won_or_lost(): void
    {
        $id = 'TK-QUOTE-CCCCCCCCCCCC';

        $this->import(dryRun: false, confirmations: ['quote' => [$id => ['confirm' => true]]]);
        $this->assertSame(0, Lead::query()->where('external_reference', $id)->count(), 'confirmed without a status: nothing is guessed');

        $this->import(dryRun: false, confirmations: ['quote' => [$id => ['confirm' => false, 'status' => 'won']]]);
        $this->assertSame(0, Lead::query()->where('external_reference', $id)->count());

        $report = $this->import(dryRun: false, confirmations: ['quote' => [$id => ['confirm' => true, 'status' => 'lost']]]);
        $this->assertSame('lost', Lead::query()->where('external_reference', $id)->sole()->status);
        $this->assertSame(1, $report->total('quote', ImportReport::CREATED));
    }

    // ------------------------------------------------------- the other content

    public function test_projects_reviews_case_studies_team_faq_and_redirects(): void
    {
        $report = $this->import(dryRun: false);

        $video = StorefrontProject::query()->sole();
        $this->assertSame(StorefrontProject::MEDIA_VIDEO, $video->media_type);
        $this->assertSame('https://www.youtube.com/watch?v=abc', $video->video_url);
        $this->assertNull($video->video_path);
        $this->assertSame('VIDEO-THUMB', Storage::disk('public')->get($video->thumbnail));
        $this->assertSame('March 2026', $video->completion_date);
        $this->assertSame('আসল ভিডিও ইনস্টলেশন', $video->translationFor('title', 'bn'));
        $this->assertSame(Category::query()->where('slug', 'single-jersey')->sole()->getKey(), $video->category_id);

        $this->assertTrue(StorefrontTestimonial::query()->where('author_name', 'Karim')->sole()->is_active);
        $pending = StorefrontTestimonial::query()->where('author_name', 'Pending Person')->sole();
        $this->assertFalse($pending->is_active);
        $this->assertSame(StorefrontTestimonial::SOURCE_VISITOR, $pending->source);
        $this->assertSame(4, $pending->rating);
        $this->assertSame(0, StorefrontTestimonial::query()->where('author_name', 'Spammer')->count());
        $this->assertSame(1, $report->total('testimonial', ImportReport::SKIPPED));
        $this->assertTrue(StorefrontSetting::nextjsFor($this->company->getKey())->guest_reviews_enabled, 'the old site took visitor reviews');

        $own = StorefrontCaseStudy::query()->where('slug', 'own-review')->sole();
        $this->assertSame(StorefrontCaseStudy::STATUS_PENDING, $own->status);
        $this->assertSame('VR-PHOTO', Storage::disk('public')->get($own->gallery[0]['path']));
        $this->assertSame('নিজ গ্রাহক', $own->translationFor('name', 'bn'));

        $founder = StorefrontTeamMember::query()->where('role', 'Managing Director')->sole();
        $this->assertSame('Md. Founder', $founder->name);
        $this->assertSame('/founder', $founder->profile_url);
        $this->assertSame('FOUNDER', Storage::disk('public')->get($founder->photo));
        $this->assertNull(StorefrontTeamMember::query()->where('role', 'Chief Executive Officer')->sole()->name, 'a name still to be confirmed stays empty');

        $faq = StorefrontFaq::query()->orderBy('sort_order')->get();
        $this->assertSame(['How do you import machines?', 'Spare parts after commissioning?'], $faq->pluck('question')->all());
        $this->assertSame('আপনারা কীভাবে মেশিন আমদানি করেন?', $faq[0]->translationFor('question', 'bn'));

        $this->assertTrue(StorefrontRedirect::query()->where('source', '/circular-knitting-machine-bd')->sole()->is_active);
        $this->assertFalse(StorefrontRedirect::query()->where('source', '/old-admin-page')->sole()->is_active, 'the old admin list was never applied');
        $this->assertSame(0, StorefrontRedirect::query()->where('source', '/broken-redirect')->count());

        $bangla = StorefrontRedirect::query()->where('source', '/blog/nitting-basic')->sole();
        $this->assertSame('/blog/knitting-basics', $bangla->destination, 'the Bangla blog address leads to the post');
        $this->assertTrue($bangla->is_active);
        $this->assertTrue($bangla->is_permanent);

        $this->assertSame(1, $report->total('affiliate', ImportReport::SKIPPED));
    }

    public function test_the_portal_settings_and_requests(): void
    {
        $report = $this->import(dryRun: false);

        $setting = StorefrontSetting::nextjsFor($this->company->getKey());
        $this->assertTrue($setting->portal_is_open);
        $this->assertSame(9, $setting->portal_domain_rating);
        $this->assertSame('2026-11-01', $setting->portal_dr_checked_at->format('Y-m-d'));
        $this->assertSame('portal@example.test', $setting->portal_contact_email);

        $request = StorefrontPortalRequest::query()->sole();
        $this->assertSame('guest_post', $request->service);
        $this->assertSame('reviewing', $request->status);
        $this->assertSame('Checking the site.', $request->admin_notes);
        $this->assertSame(1, $report->total('portal_request', ImportReport::CREATED));
    }

    public function test_the_company_facts_fill_only_empty_fields(): void
    {
        $setting = StorefrontSetting::nextjsFor($this->company->getKey());
        $setting->tagline = 'Our own tagline';
        $setting->save();

        $report = $this->import(dryRun: false);
        $setting->refresh();

        $this->assertSame('Our own tagline', $setting->tagline, 'staff text is never overwritten');
        $this->assertSame('TASNEEM KNITTING INDUSTRY', $setting->legal_name);
        $this->assertSame('BSCIC, Narayanganj', $setting->contact_address);
        $this->assertSame('বিসিক, নারায়ণগঞ্জ', $setting->translationFor('contact_address', 'bn'));
        $this->assertSame(['head_office', 'china_office', 'showroom'], array_column($setting->offices, 'key'));
        $this->assertSame('ঢাকা হেড অফিস', $setting->offices[0]['translations']['name']['bn']);
        $this->assertSame('https://maps.app.goo.gl/abc', $setting->offices[2]['map_url']);
        $this->assertSame(['bin', 'etin', 'trade_licence', 'irc'], array_column($setting->registration_details, 'key'));
        $this->assertSame('Through 30.06.2026', $setting->registration_details[2]['valid_until']);
        $this->assertSame([['label' => null, 'email' => 'hello@tasneem.example.test']], $setting->contact_emails);
        $this->assertCount(2, $setting->contact_lines);
        $this->assertSame(['facebook', 'linkedin', 'trustpilot'], array_column($setting->social_links, 'platform'));
        $this->assertSame('https://www.trustpilot.com/review/tasneemknitindustry.com', $setting->social_links[2]['url']);
        $this->assertEqualsWithDelta(23.6290744, (float) $setting->geo_latitude, 0.0000001);

        $notes = implode("\n", $report->notes()['company']);
        $this->assertStringContainsString('registeredAddress', $notes);
        $this->assertStringContainsString('tagline', $notes, 'what was kept is listed');
    }

    // ------------------------------------------------------------- quotes

    public function test_quotes_become_leads_with_items_details_and_the_website_reference(): void
    {
        $this->import(dryRun: false);

        $lead = Lead::query()->where('external_reference', 'TK-QUOTE-AAAAAAAAAAAA')->sole();
        $this->assertSame('website', $lead->source);
        $this->assertStringStartsWith('Q-', $lead->reference);
        $this->assertSame('new', $lead->status);
        $this->assertSame('01712345678', $lead->phone);
        $this->assertSame('Mill One', $lead->company_name);
        $this->assertSame('Please quote.', $lead->note);
        $this->assertSame('2026-11-01', $lead->created_at->format('Y-m-d'));
        $this->assertSame(
            ['Machine Type', 'Gauge', 'Cylinder Diameter', 'Feeders', 'Production Target', 'Delivery Requirement'],
            array_column($lead->request_details, 'label'),
        );

        $item = LeadItem::query()->where('lead_id', $lead->getKey())->sole();
        $this->assertSame(Product::query()->where('slug', 'jl-sj-30')->sole()->getKey(), $item->product_id);
        $this->assertSame('2', $item->quantity);
        $this->assertStringContainsString('Called once.', LeadActivity::query()->where('lead_id', $lead->getKey())->sole()->note);
        $this->assertSame(1, AttentionItem::query()->where('lead_id', $lead->getKey())->count(), 'a request still new waits on Needs attention');

        $quoted = Lead::query()->where('external_reference', 'TK-QUOTE-BBBBBBBBBBBB')->sole();
        $this->assertSame('quoted', $quoted->status);
        $this->assertSame('1', $quoted->quantity_note);
        $this->assertSame(0, LeadItem::query()->where('lead_id', $quoted->getKey())->count());
    }

    public function test_a_quote_the_website_had_already_sent_is_kept_and_only_completed(): void
    {
        $sent = Lead::query()->create(['name' => 'Buyer One', 'phone' => '01712345678', 'source' => 'website', 'external_reference' => 'TK-QUOTE-AAAAAAAAAAAA', 'status' => 'contacted']);

        $report = $this->import(dryRun: false);

        $this->assertSame(1, Lead::query()->where('external_reference', 'TK-QUOTE-AAAAAAAAAAAA')->count());
        $sent->refresh();
        $this->assertSame('contacted', $sent->status, 'the status staff set is kept');
        $this->assertSame('Mill One', $sent->company_name);
        $this->assertNotEmpty($sent->request_details);
        $this->assertSame(1, $sent->items()->count());
        $this->assertSame(1, $report->total('quote', ImportReport::EXISTING));
    }

    // ------------------------------------------------------------- accounts

    public function test_accounts_move_only_with_with_accounts(): void
    {
        $report = $this->import(dryRun: false);

        $this->assertSame(0, Customer::query()->count());
        $this->assertSame(3, $report->total('account', ImportReport::SKIPPED));
        $this->assertStringContainsString('--with-accounts', implode("\n", $report->notes()['account']));
    }

    public function test_only_an_approved_account_with_a_phone_comes_in_and_signs_in_with_the_old_password(): void
    {
        $report = $this->import(dryRun: false, withAccounts: true);

        $customer = Customer::query()->sole();
        $this->assertSame('approved@example.test', $customer->email);
        $this->assertSame('01755555555', $customer->phone);
        $this->assertSame('AB Mill', $customer->business_name);
        $this->assertSame('Road 1, Dhaka', $customer->address);
        $this->assertTrue(Hash::check('old-secret', $customer->password));

        $notes = implode("\n", $report->notes()['account']);
        $this->assertStringContainsString('pending@example.test', $notes, 'an account not approved waits for the owner question');
        $this->assertStringContainsString('emailonly@example.test', $notes, 'an e-mail-only account is listed');
        $this->assertSame(2, $report->total('account', ImportReport::SKIPPED));
    }

    // ------------------------------------------------------------- re-runs

    public function test_running_it_again_makes_no_copies_and_keeps_what_staff_changed(): void
    {
        $confirm = $this->confirmEverything();
        $this->import(dryRun: false, confirmations: $confirm, withAccounts: true);

        Product::query()->where('slug', 'jl-sj-30')->sole()->update(['name' => 'Edited by staff']);
        StorefrontBlogPost::query()->where('slug', 'draft-post')->sole()->delete();
        $setting = StorefrontSetting::nextjsFor($this->company->getKey());
        $setting->legal_name = null;
        $setting->save();
        $counts = [Product::query()->withTrashed()->count(), ProductSpec::query()->count(), StockMovement::query()->count(), Lead::query()->withTrashed()->count(), LeadItem::query()->count(), Customer::query()->count(), Category::query()->count()];

        $again = $this->import(dryRun: false, confirmations: $confirm, withAccounts: true);

        foreach ($again->counts() as $entity => $outcomes) {
            $this->assertSame(0, $outcomes[ImportReport::CREATED] ?? 0, $entity);
        }

        $this->assertSame($counts, [Product::query()->withTrashed()->count(), ProductSpec::query()->count(), StockMovement::query()->count(), Lead::query()->withTrashed()->count(), LeadItem::query()->count(), Customer::query()->count(), Category::query()->count()]);
        $this->assertSame('Edited by staff', Product::query()->where('slug', 'jl-sj-30')->sole()->name);
        $this->assertSame(0, StorefrontBlogPost::query()->where('slug', 'draft-post')->count(), 'a post staff put in Trash is not brought back');
        $this->assertNull($setting->fresh()->legal_name, 'a field staff cleared is not filled again');
    }

    // -------------------------------------------------------- bad input, safety

    public function test_one_bad_row_is_reported_and_the_others_still_come_in(): void
    {
        $path = $this->export(function (array &$document): void {
            // A date nobody can read makes that one account fail inside its own savepoint.
            $document['tables']['Customer'][0]['createdAt'] = 'not a date';
        });

        $report = $this->import(dryRun: false, path: $path, withAccounts: true);

        $this->assertSame(1, $report->total('account', ImportReport::FAILED));
        $this->assertStringContainsString('cu1', implode("\n", $report->notes()['account']));
        $this->assertTrue($report->hasFailures());
        $this->assertSame(0, Customer::query()->count());
        $this->assertSame(3, $report->total('product', ImportReport::CREATED));
        $this->assertSame(2, $report->total('quote', ImportReport::CREATED));
    }

    public function test_a_file_entry_that_points_outside_the_export_folder_is_never_read(): void
    {
        $path = $this->export(function (array &$document): void {
            $document['files']['/images/founder/founder.jfif']['file'] = '../../../../etc/passwd';
        });

        $report = $this->import(dryRun: false, path: $path);

        $this->assertNull(StorefrontTeamMember::query()->where('role', 'Managing Director')->sole()->photo);
        $this->assertStringContainsString('/images/founder/founder.jfif', implode("\n", $report->notes()['team']));
    }

    public function test_only_limits_the_run_and_an_unknown_part_is_refused(): void
    {
        $this->import(dryRun: false, only: ['redirect']);

        $this->assertSame(3, StorefrontRedirect::query()->count(), 'two from the website, one Bangla blog address');
        $this->assertSame(0, Product::query()->count());

        $this->expectException(\InvalidArgumentException::class);
        $this->import(dryRun: false, only: ['redirects']);
    }

    public function test_a_file_that_is_not_a_tasneem_export_or_has_another_version_is_refused(): void
    {
        $path = $this->export(function (array &$document): void {
            $document['version'] = 2;
        });

        try {
            TasneemExportFile::open($path);
            $this->fail('A version 2 export must be refused.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertStringContainsString('version', $exception->getMessage());
        }

        $folder = $this->folder();
        file_put_contents($folder.'/tasneem-export.json', json_encode(['format' => 'noor-solar-export', 'version' => 1, 'tables' => []]));

        $this->expectException(\InvalidArgumentException::class);
        TasneemExportFile::open($folder);
    }

    // ----------------------------------------------------------- companies

    public function test_each_company_gets_its_own_copy_and_never_touches_the_other(): void
    {
        $this->import(dryRun: false);
        $other = $this->makeCompany('Other Co', 'other-co');

        $this->import(dryRun: false, company: $other);

        app(CompanyContext::class)->set($this->company);
        $this->assertSame(3, Product::query()->count());
        $this->assertSame(3, Product::query()->withoutGlobalScopes()->where('company_id', $other->getKey())->count());
        $this->assertSame(2, Lead::query()->withoutGlobalScopes()->where('company_id', $other->getKey())->count());
        $this->assertSame(
            ImportRecord::query()->withoutGlobalScopes()->where('company_id', $this->company->getKey())->count(),
            ImportRecord::query()->withoutGlobalScopes()->where('company_id', $other->getKey())->count(),
        );
        $this->assertSame(['tasneem-knit'], ImportRecord::query()->withoutGlobalScopes()->distinct()->pluck('source')->all());
    }

    // ----------------------------------------------------------------- the command

    public function test_the_command_dry_run_prints_the_table_and_writes_the_review_file(): void
    {
        $folder = $this->exportFolder();

        $this->artisan('tasneem:import', ['path' => $folder, '--company' => 'tasneem-knit'])
            ->expectsOutputToContain('DRY RUN for Tasneem Knit Industry')
            ->expectsOutputToContain('Waiting for your confirmation')
            ->assertSuccessful();

        $this->assertSame(0, Product::query()->count());

        $review = json_decode((string) file_get_contents($folder.'/tasneem-import-review.json'), true);
        $this->assertSame(false, $review['project']['gallery-1']['confirm']);
        $this->assertNull($review['quote']['TK-QUOTE-CCCCCCCCCCCC']['status']);
    }

    public function test_the_command_applies_with_the_edited_review_file_and_with_accounts(): void
    {
        $folder = $this->exportFolder();
        $this->artisan('tasneem:import', ['path' => $folder, '--company' => (string) $this->company->getKey()])->assertSuccessful();

        $review = json_decode((string) file_get_contents($folder.'/tasneem-import-review.json'), true);
        $review['quote']['TK-QUOTE-CCCCCCCCCCCC'] = ['confirm' => true, 'status' => 'won'];
        file_put_contents($folder.'/confirmed.json', json_encode($review));

        $this->artisan('tasneem:import', ['path' => $folder, '--company' => 'tasneem-knit', '--apply' => true, '--confirm' => $folder.'/confirmed.json', '--with-accounts' => true])
            ->expectsOutputToContain('IMPORT into Tasneem Knit Industry')
            ->assertSuccessful();

        $this->assertSame('won', Lead::query()->where('external_reference', 'TK-QUOTE-CCCCCCCCCCCC')->sole()->status);
        $this->assertSame(1, Customer::query()->count());
        $this->assertSame(0, StorefrontProject::query()->where('slug', 'seed-installation')->count());
    }

    public function test_the_command_refuses_a_missing_company_a_bad_path_and_a_noor_export(): void
    {
        $folder = $this->exportFolder();

        $this->artisan('tasneem:import', ['path' => $folder])->assertFailed();
        $this->artisan('tasneem:import', ['path' => $folder, '--company' => 'nobody'])->assertFailed();
        $this->artisan('tasneem:import', ['path' => base_path('tests/fixtures/noor-export'), '--company' => 'tasneem-knit'])->assertFailed();
        $this->artisan('tasneem:import', ['path' => $folder, '--company' => 'tasneem-knit', '--only' => ['nonsense']])->assertFailed();

        $this->assertSame(0, Product::query()->count());
    }

    // ---------------------------------------------------------------- helpers

    /**
     * @param  array<string, array<string, mixed>>  $confirmations
     * @param  list<string>  $only
     */
    protected function import(bool $dryRun, ?string $path = null, array $confirmations = [], array $only = [], ?Company $company = null, bool $withAccounts = false): ImportReport
    {
        $report = app(TasneemImportService::class)->run($company ?? $this->company, TasneemExportFile::open($path ?? $this->fixture()), $dryRun, $confirmations, $only, $withAccounts);
        app(CompanyContext::class)->set($company ?? $this->company);

        return $report;
    }

    protected function fixture(): string
    {
        return base_path('tests/fixtures/tasneem-export');
    }

    protected function exportFolder(): string
    {
        $folder = $this->folder();
        File::copyDirectory($this->fixture(), $folder);

        return $folder;
    }

    /** @param callable(array<string, mixed>&): void $change */
    protected function export(callable $change): string
    {
        $folder = $this->exportFolder();
        $document = json_decode((string) file_get_contents($folder.'/tasneem-export.json'), true);
        $change($document);
        file_put_contents($folder.'/tasneem-export.json', json_encode($document, JSON_UNESCAPED_UNICODE));

        return $folder;
    }

    protected function folder(): string
    {
        $folder = sys_get_temp_dir().'/tasneem-import-test-'.uniqid();
        mkdir($folder, 0777, true);
        $this->folders[] = $folder;

        return $folder;
    }

    /** @return array<string, array<string, mixed>> */
    protected function confirmEverything(): array
    {
        return [
            'project' => ['*' => true],
            'case_study' => ['*' => true],
            'faq' => ['*' => true],
            'quote' => ['*' => ['confirm' => true, 'status' => 'lost']],
        ];
    }

    protected function webhookOn(): void
    {
        $setting = StorefrontSetting::query()->withoutGlobalScopes()->where('company_id', $this->company->getKey())->firstOrFail();
        $setting->website_api_credentials = ['webhook_url' => 'https://site.example.test/hook', 'webhook_secret' => 'secret', 'is_enabled' => true];
        $setting->save();

        Cache::flush();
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
