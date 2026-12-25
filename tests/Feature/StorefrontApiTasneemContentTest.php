<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\Lead;
use App\Models\Product;
use App\Models\ProductSpec;
use App\Models\StorefrontCaseStudy;
use App\Models\StorefrontProject;
use App\Models\StorefrontRedirect;
use App\Models\StorefrontSetting;
use App\Models\StorefrontTeamMember;
use App\Models\StorefrontTestimonial;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * What the Tasneem Knit website reads and sends through the storefront API (Tasneem move, step 2a): the management
 * team, address redirects, verified reviews (case studies), the gallery fields of a project, the category tree, the
 * machine filters on the product list, the "out of stock" label, the company profile on /site, a visitor's review of
 * the company, a quote form's extra answers and public quote tracking. Every list stays inside its own company.
 */
class StorefrontApiTasneemContentTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected string $apiToken;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->company, $this->apiToken] = $this->makeSite('Tasneem Knit Industry', 'tasneem');
        app(CompanyContext::class)->set($this->company);
    }

    // ------------------------------------------------------------------ team

    public function test_the_team_is_listed_in_order_with_its_bangla_text_and_an_unconfirmed_name_as_null(): void
    {
        StorefrontTeamMember::query()->create([
            'name' => 'Md. Mamunur Rashid',
            'role' => 'Managing Director',
            'bio' => 'Leads sourcing.',
            'profile_url' => '/founder',
            'sort_order' => 1,
            'translations' => ['name' => ['bn' => 'মোঃ মামুনুর রশীদ'], 'role' => ['bn' => 'ব্যবস্থাপনা পরিচালক']],
        ]);
        StorefrontTeamMember::query()->create(['role' => 'Finance Director', 'sort_order' => 2, 'profile_url' => 'javascript:alert(1)']);
        StorefrontTeamMember::query()->create(['name' => 'Hidden', 'role' => 'Off', 'is_active' => false]);

        $english = $this->api('team')->assertOk()->json('data');
        $this->assertSame(['id', 'name', 'role', 'bio', 'photo_url', 'profile_url'], array_keys($english[0]));
        $this->assertSame(['Md. Mamunur Rashid', null], array_column($english, 'name'));
        $this->assertSame('/founder', $english[0]['profile_url']);
        $this->assertNull($english[1]['profile_url'], 'only a path or an http(s) link leaves the ERP');

        $bangla = $this->api('team', '?lang=bn')->json('data');
        $this->assertSame('মোঃ মামুনুর রশীদ', $bangla[0]['name']);
        $this->assertSame('ব্যবস্থাপনা পরিচালক', $bangla[0]['role']);
        $this->assertSame('Leads sourcing.', $bangla[0]['bio']);
    }

    // ------------------------------------------------------------- redirects

    public function test_the_active_redirects_are_served_with_their_status_code(): void
    {
        StorefrontRedirect::query()->create(['source' => 'https://tasneem.example.test/old-machines/', 'destination' => '/machines']);
        StorefrontRedirect::query()->create(['source' => '/promo', 'destination' => 'https://example.com/offer', 'is_permanent' => false]);
        StorefrontRedirect::query()->create(['source' => '/off', 'destination' => '/x', 'is_active' => false]);
        StorefrontRedirect::query()->create(['source' => '/gone', 'destination' => '/y'])->delete();

        $rows = $this->api('redirects')->assertOk()->json('data');

        $this->assertSame(['/old-machines', '/promo'], array_column($rows, 'source'));
        $this->assertSame(['source', 'destination', 'permanent', 'status', 'updated_at'], array_keys($rows[0]));
        $this->assertTrue($rows[0]['permanent']);
        $this->assertSame(308, $rows[0]['status']);
        $this->assertFalse($rows[1]['permanent']);
        $this->assertSame(307, $rows[1]['status']);
    }

    // ---------------------------------------------------------- case studies

    public function test_only_approved_case_studies_are_listed_and_opened(): void
    {
        $this->caseStudy(['slug' => 'rahim-textiles', 'status' => StorefrontCaseStudy::STATUS_APPROVED]);
        $this->caseStudy(['slug' => 'waiting', 'name' => 'Waiting', 'status' => StorefrontCaseStudy::STATUS_PENDING]);
        $this->caseStudy(['slug' => 'rejected', 'name' => 'Rejected', 'status' => StorefrontCaseStudy::STATUS_REJECTED]);

        $this->assertSame(['rahim-textiles'], array_column($this->api('case-studies')->assertOk()->json('data'), 'slug'));
        $this->api('case-studies/rahim-textiles')->assertOk();
        $this->api('case-studies/waiting')->assertNotFound()->assertJsonPath('error', 'case_study_not_found');
        $this->api('case-studies/rejected')->assertNotFound();
    }

    public function test_a_case_study_page_carries_the_story_photos_and_video_in_the_visitors_language(): void
    {
        $photo = app(CompanyStorageService::class)->publicDirectory($this->company, 'storefront/case-studies').'/machine.webp';

        $this->caseStudy([
            'slug' => 'rahim-textiles',
            'status' => StorefrontCaseStudy::STATUS_APPROVED,
            'headline' => 'Production up by a third',
            'story' => 'We bought two machines.',
            'gallery' => [
                ['path' => $photo, 'caption' => 'Installed', 'tag' => 'Installation'],
                ['path' => '', 'caption' => 'No picture'],
            ],
            'video_type' => StorefrontCaseStudy::VIDEO_YOUTUBE,
            'video_url' => 'https://www.youtube.com/watch?v=abc',
            'translations' => ['headline' => ['bn' => 'উৎপাদন এক-তৃতীয়াংশ বেড়েছে']],
        ]);

        $english = $this->api('case-studies/rahim-textiles')->json('data');
        $this->assertSame('Production up by a third', $english['headline']);
        $this->assertSame('We bought two machines.', $english['story']);
        $this->assertSame(5, $english['rating']);
        $this->assertCount(1, $english['gallery'], 'an item without a picture is dropped');
        $this->assertStringContainsString('machine.webp', $english['gallery'][0]['url']);
        $this->assertSame('Installation', $english['gallery'][0]['tag']);
        $this->assertSame(['type' => 'youtube', 'url' => 'https://www.youtube.com/watch?v=abc', 'title' => null, 'thumbnail_url' => null], $english['video']);
        $this->assertTrue($english['has_video']);

        $this->assertSame('উৎপাদন এক-তৃতীয়াংশ বেড়েছে', $this->api('case-studies/rahim-textiles', '?lang=bn')->json('data.headline'));
    }

    public function test_a_case_study_keeps_at_most_twelve_photos_and_a_rating_between_one_and_five(): void
    {
        $gallery = array_map(fn (int $i): array => ['path' => 'p/'.$i.'.webp', 'caption' => str_repeat('c', 300)], range(1, 15));

        $study = $this->caseStudy(['slug' => 'many', 'gallery' => $gallery, 'rating' => 9]);

        $this->assertCount(StorefrontCaseStudy::MAX_GALLERY, $study->gallery);
        $this->assertSame(StorefrontCaseStudy::MAX_CAPTION, mb_strlen($study->gallery[0]['caption']));
        $this->assertSame(5, $study->rating);
    }

    // -------------------------------------------------------- gallery (projects)

    public function test_a_video_project_sends_its_link_still_picture_and_machine_category(): void
    {
        $category = Category::query()->create(['name' => 'Single jersey', 'slug' => 'single-jersey', 'is_active' => true]);

        StorefrontProject::query()->create([
            'title' => 'Gazipur installation',
            'slug' => 'gazipur-installation',
            'media_type' => StorefrontProject::MEDIA_VIDEO,
            'video_url' => 'https://www.youtube.com/watch?v=xyz',
            'category_id' => $category->getKey(),
        ]);
        StorefrontProject::query()->create(['title' => 'Photo only', 'slug' => 'photo-only', 'video_url' => 'https://example.com/v.mp4']);

        $rows = collect($this->api('projects')->assertOk()->json('data'))->keyBy('slug');

        $this->assertSame('video', $rows['gazipur-installation']['media_type']);
        $this->assertSame('https://www.youtube.com/watch?v=xyz', $rows['gazipur-installation']['video_url']);
        $this->assertSame('single-jersey', $rows['gazipur-installation']['category']['slug']);
        $this->assertSame('image', $rows['photo-only']['media_type'], 'every project that existed before is a picture');
        $this->assertNull($rows['photo-only']['video_url'], 'a picture project sends no video');
    }

    // -------------------------------------------------------------- catalogue

    public function test_categories_carry_their_parent_key_fact_and_labels(): void
    {
        $main = Category::query()->create(['name' => 'Circular knitting', 'slug' => 'circular-knitting', 'is_active' => true]);
        Category::query()->create([
            'name' => 'Single jersey',
            'slug' => 'single-jersey',
            'is_active' => true,
            'parent_id' => $main->getKey(),
            'key_fact' => '18G – 32G',
            'tags' => 'T-shirts, Polo shirts, ,Sportswear',
            'translations' => ['tags' => ['bn' => 'টি-শার্ট, পোলো শার্ট']],
        ]);

        $categories = collect($this->api('categories')->assertOk()->json('data'))->keyBy('slug');

        $this->assertNull($categories['circular-knitting']['parent']);
        $this->assertSame([], $categories['circular-knitting']['tags']);
        $this->assertSame('circular-knitting', $categories['single-jersey']['parent']['slug']);
        $this->assertSame('18G – 32G', $categories['single-jersey']['key_fact']);
        $this->assertSame(['T-shirts', 'Polo shirts', 'Sportswear'], $categories['single-jersey']['tags']);

        $bangla = collect($this->api('categories', '?lang=bn')->json('data'))->keyBy('slug');
        $this->assertSame(['টি-শার্ট', 'পোলো শার্ট'], $bangla['single-jersey']['tags']);
    }

    public function test_a_main_category_lists_the_products_of_the_categories_under_it(): void
    {
        $main = Category::query()->create(['name' => 'Circular knitting', 'slug' => 'circular-knitting', 'is_active' => true]);
        $sub = Category::query()->create(['name' => 'Rib', 'slug' => 'rib', 'is_active' => true, 'parent_id' => $main->getKey()]);
        $other = Category::query()->create(['name' => 'Dyeing', 'slug' => 'dyeing', 'is_active' => true]);

        $this->product('Main machine', 'M-1', ['category_id' => $main->getKey()]);
        $this->product('Rib machine', 'R-1', ['category_id' => $sub->getKey()]);
        $this->product('Dyeing machine', 'D-1', ['category_id' => $other->getKey()]);

        $names = array_column($this->api('products', '?category=circular-knitting')->assertOk()->json('data'), 'name');
        sort($names);

        $this->assertSame(['Main machine', 'Rib machine'], $names);
        $this->assertSame(['Rib machine'], array_column($this->api('products', '?category=rib')->json('data'), 'name'));
    }

    /** Three levels (Gadgets → Fan → Solar, 2026-12-18): each level lists everything under it, and says its depth. */
    public function test_a_category_lists_every_level_under_it_and_says_how_deep_it_is(): void
    {
        $gadgets = Category::query()->create(['name' => 'Gadgets', 'slug' => 'gadgets', 'is_active' => true]);
        $fan = Category::query()->create(['name' => 'Fan', 'slug' => 'fan', 'is_active' => true, 'parent_id' => $gadgets->getKey()]);
        $solar = Category::query()->create(['name' => 'Solar', 'slug' => 'solar', 'is_active' => true, 'parent_id' => $fan->getKey()]);
        $hidden = Category::query()->create(['name' => 'Turbo', 'slug' => 'turbo', 'is_active' => false, 'parent_id' => $fan->getKey()]);

        $this->product('Gadget', 'G-1', ['category_id' => $gadgets->getKey()]);
        $this->product('Table fan', 'F-1', ['category_id' => $fan->getKey()]);
        $this->product('Solar fan', 'S-1', ['category_id' => $solar->getKey()]);
        $this->product('Turbo fan', 'T-1', ['category_id' => $hidden->getKey()]);

        $names = array_column($this->api('products', '?category=gadgets')->assertOk()->json('data'), 'name');
        sort($names);
        $this->assertSame(['Gadget', 'Solar fan', 'Table fan'], $names, 'An inactive sub-category is left out.');

        $names = array_column($this->api('products', '?category=fan')->assertOk()->json('data'), 'name');
        sort($names);
        $this->assertSame(['Solar fan', 'Table fan'], $names);

        $categories = collect($this->api('categories')->assertOk()->json('data'))->keyBy('slug');
        $this->assertSame(1, $categories['gadgets']['depth']);
        $this->assertSame(2, $categories['fan']['depth']);
        $this->assertSame(3, $categories['solar']['depth']);
        $this->assertSame('fan', $categories['solar']['parent']['slug']);
        $this->assertArrayNotHasKey('turbo', $categories->all());
    }

    public function test_products_are_filtered_by_brand_and_specification_rows_and_can_carry_every_row(): void
    {
        $match = $this->product('Jiunn Long 34"', 'JL-34', ['brand' => 'Jiunn Long']);
        $this->spec($match, 'Gauge', '28G', 1);
        $this->spec($match, 'Cylinder diameter', '34"', 2);
        $this->spec($match, 'Feeders', '72', 3);

        $otherGauge = $this->product('Jiunn Long 30"', 'JL-30', ['brand' => 'Jiunn Long']);
        $this->spec($otherGauge, 'Gauge', '24G', 1);

        $otherBrand = $this->product('Pailung 34"', 'PL-34', ['brand' => 'Pailung']);
        $this->spec($otherBrand, 'Gauge', '28G', 1);

        // The list is newest first.
        $this->assertSame(['JL-30', 'JL-34'], array_column($this->api('products', '?brand=jiunn%20long')->json('data'), 'sku'));
        $this->assertSame(['JL-34'], array_column($this->api('products', '?brand=Jiunn+Long&spec[gauge]=28g')->json('data'), 'sku'));
        $this->assertSame(['PL-34', 'JL-34'], array_column($this->api('products', '?spec[Gauge]=28G')->json('data'), 'sku'));

        $plain = $this->api('products', '?brand=Pailung')->json('data.0');
        $this->assertArrayNotHasKey('specs', $plain);

        $withSpecs = $this->api('products', '?brand=Jiunn+Long&spec[Gauge]=28G&include=specs')->json('data.0');
        $this->assertSame([
            ['label' => 'Gauge', 'value' => '28G'],
            ['label' => 'Cylinder diameter', 'value' => '34"'],
            ['label' => 'Feeders', 'value' => '72'],
        ], $withSpecs['specs']);
    }

    public function test_a_machine_labelled_out_of_stock_stays_listed_with_that_label(): void
    {
        $this->product('Sold-out machine', 'SO-1', ['stock' => 0, 'availability_mode' => Product::AVAILABILITY_OUT_OF_STOCK, 'show_price' => false]);
        $this->product('Hidden machine', 'HM-1', ['stock' => 0]);

        $rows = $this->api('products')->assertOk()->json('data');

        $this->assertSame(['SO-1'], array_column($rows, 'sku'));
        $this->assertSame('out_of_stock', $rows[0]['availability']);
        $this->assertFalse($rows[0]['orderable']);
    }

    // ---------------------------------------------------------- company profile

    public function test_site_carries_the_company_profile_and_drops_what_is_incomplete(): void
    {
        $this->settings()->update([
            'legal_name' => 'TASNEEM KNITTING INDUSTRY',
            'offices' => [
                ['key' => 'showroom', 'name' => 'Showroom', 'address' => 'Plot-594, Narayanganj', 'map_url' => 'https://maps.app.goo.gl/x', 'translations' => ['name' => ['bn' => 'শোরুম']]],
                ['key' => 'Bad Key', 'name' => '', 'address' => 'No name'],
            ],
            'registration_details' => [
                ['key' => 'bin', 'label' => 'BIN', 'value' => '006673859-0112', 'document_url' => 'https://drive.google.com/file/d/1'],
                ['key' => 'etin', 'label' => 'e-TIN', 'value' => ''],
                ['key' => 'irc', 'label' => 'IRC', 'value' => '260326112298025', 'valid_until' => 'Through 11.02.2027', 'document_url' => '/images/certificates/irc.jpg'],
            ],
            'contact_emails' => [['label' => 'Business', 'email' => 'hello@tasneem.test'], ['label' => 'Broken', 'email' => 'not-an-email']],
            'google_maps_embed_url' => 'https://www.google.com/maps/embed?pb=1',
            'geo_latitude' => 23.6290744,
            'geo_longitude' => 90.4781418,
        ]);

        $company = $this->api('site')->assertOk()->json('data.content.company');

        $this->assertSame('TASNEEM KNITTING INDUSTRY', $company['legal_name']);
        $this->assertCount(1, $company['offices']);
        $this->assertSame('showroom', $company['offices'][0]['key']);
        $this->assertSame('https://maps.app.goo.gl/x', $company['offices'][0]['map_url']);
        $this->assertSame(['bin', 'irc'], array_column($company['registrations'], 'key'));
        $this->assertSame('/images/certificates/irc.jpg', $company['registrations'][1]['document_url']);
        $this->assertSame([['label' => 'Business', 'email' => 'hello@tasneem.test']], $company['emails']);
        $this->assertSame(23.6290744, $company['map']['latitude']);
        $this->assertSame('https://www.google.com/maps/embed?pb=1', $company['map']['embed_url']);

        $this->assertSame('শোরুম', $this->api('site', '?lang=bn')->json('data.content.company.offices.0.name'));
    }

    public function test_an_empty_company_profile_is_empty_not_invented(): void
    {
        $company = $this->api('site')->assertOk()->json('data.content.company');

        $this->assertNull($company['legal_name']);
        $this->assertSame([], $company['offices']);
        $this->assertSame([], $company['registrations']);
        $this->assertSame([], $company['emails']);
        $this->assertNull($company['map']['latitude']);
    }

    // ------------------------------------------------------- visitor reviews

    public function test_a_visitor_review_of_the_company_waits_switched_off_until_staff_approve_it(): void
    {
        $this->settings()->update(['guest_reviews_enabled' => true]);

        $this->send('testimonials', ['author_name' => 'Karim', 'company' => 'Karim Knit', 'rating' => 4, 'comment' => 'Fast delivery of the machine.', 'client_ip' => '203.0.113.5'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');

        $row = StorefrontTestimonial::query()->sole();
        $this->assertFalse($row->is_active);
        $this->assertSame(StorefrontTestimonial::SOURCE_VISITOR, $row->source);
        $this->assertSame(4, $row->rating);
        $this->assertSame([], $this->api('testimonials')->json('data'), 'not shown before approval');

        $row->update(['is_active' => true]);
        $this->assertSame(4, $this->api('testimonials')->json('data.0.rating'));
        $this->assertSame($row->created_at->toIso8601String(), $this->api('testimonials')->json('data.0.created_at'));
    }

    public function test_a_visitor_review_needs_the_switch_and_a_real_message(): void
    {
        $this->send('testimonials', ['author_name' => 'Karim', 'rating' => 5, 'comment' => 'Fast delivery of the machine.'])
            ->assertForbidden()
            ->assertJsonPath('error', 'guest_reviews_disabled');

        $this->settings()->update(['guest_reviews_enabled' => true]);

        $this->send('testimonials', ['author_name' => 'Karim', 'rating' => 6, 'comment' => 'short'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['rating', 'comment']);

        $this->assertSame(0, StorefrontTestimonial::query()->count());
    }

    // ------------------------------------------------------------------ quotes

    public function test_a_quote_keeps_the_forms_extra_answers_and_the_visitor_tracks_it_with_reference_and_phone(): void
    {
        $response = $this->send('quote-requests', [
            'external_reference' => 'TK-QUOTE-1A2B3C4D5E6F',
            'name' => 'Rahim',
            'phone' => '+880 1712-345678',
            'company' => 'Rahim Knit',
            'quantity' => '2',
            'items' => [['name' => 'Single jersey machine', 'quantity' => '2']],
            'details' => [
                ['label' => 'Gauge', 'value' => '28G'],
                ['label' => 'Cylinder diameter', 'value' => ' 34" '],
                ['label' => 'Preferred brand', 'value' => ''],
            ],
        ])->assertCreated();

        $lead = Lead::query()->sole();
        $this->assertSame([['label' => 'Gauge', 'value' => '28G'], ['label' => 'Cylinder diameter', 'value' => '34"']], $lead->request_details);

        $reference = (string) $response->json('data.reference');

        $tracked = $this->send('quote-requests/track', ['reference' => $reference, 'phone' => '01712345678'])->assertOk()->json('data');
        $this->assertSame($reference, $tracked['reference']);
        $this->assertSame('new', $tracked['status']);
        $this->assertSame('Single jersey machine', $tracked['items'][0]['name']);
        $this->assertArrayNotHasKey('quotation', $tracked);

        // The website's own old reference works too.
        $this->send('quote-requests/track', ['reference' => 'TK-QUOTE-1A2B3C4D5E6F', 'phone' => '8801712345678'])->assertOk();

        $this->send('quote-requests/track', ['reference' => $reference, 'phone' => '01899999999'])
            ->assertNotFound()
            ->assertJsonPath('error', 'request_not_found');
        $this->send('quote-requests/track', ['reference' => $reference])->assertUnprocessable();
    }

    // --------------------------------------------------------------- isolation

    public function test_another_companys_content_is_never_served(): void
    {
        [$other] = $this->makeSite('Noor Solar Energy', 'noor-solar');

        app(CompanyContext::class)->set($other);
        StorefrontTeamMember::query()->create(['name' => 'Other person', 'role' => 'CEO']);
        StorefrontRedirect::query()->create(['source' => '/other', 'destination' => '/x']);
        StorefrontCaseStudy::query()->create(['name' => 'Other', 'slug' => 'other-story', 'status' => StorefrontCaseStudy::STATUS_APPROVED]);
        $otherLead = Lead::query()->create(['name' => 'Other', 'phone' => '01712345678', 'source' => 'website', 'status' => 'new']);
        app(CompanyContext::class)->set($this->company);

        $this->assertSame([], $this->api('team')->json('data'));
        $this->assertSame([], $this->api('redirects')->json('data'));
        $this->assertSame([], $this->api('case-studies')->json('data'));
        $this->api('case-studies/other-story')->assertNotFound();
        $this->send('quote-requests/track', ['reference' => (string) $otherLead->reference, 'phone' => '01712345678'])->assertNotFound();
    }

    // ----------------------------------------------------------------- helpers

    protected function caseStudy(array $attributes): StorefrontCaseStudy
    {
        return StorefrontCaseStudy::query()->create($attributes + [
            'name' => 'Rahim Uddin',
            'customer_company' => 'Rahim Textiles',
            'district' => 'Gazipur',
            'machine_model' => 'Jiunn Long 34"',
        ]);
    }

    protected function spec(Product $product, string $label, string $value, int $order): void
    {
        ProductSpec::query()->create(['product_id' => $product->getKey(), 'label' => $label, 'value' => $value, 'sort_order' => $order]);
    }

    protected function product(string $name, string $sku, array $attributes = []): Product
    {
        return Product::query()->create($attributes + [
            'name' => $name,
            'sku' => $sku,
            'price' => 500,
            'sale_price' => 500,
            'cost_price' => 300,
            'stock' => 20,
            'unit' => 'pcs',
            'weight_kg' => 1,
            'reorder_level' => 1,
            'vat_rate' => 0,
            'is_active' => true,
            'status' => Product::STATUS_AVAILABLE,
        ]);
    }

    protected function settings(): StorefrontSetting
    {
        return StorefrontSetting::query()->withoutGlobalScopes()->where('company_id', $this->company->getKey())->where('site_type', StorefrontSetting::SITE_NEXTJS)->firstOrFail();
    }

    protected function api(string $path, string $query = ''): TestResponse
    {
        $response = $this->getJson('/api/v1/storefront/'.$path.$query, ['Authorization' => 'Bearer '.$this->apiToken]);
        app(CompanyContext::class)->set($this->company);

        return $response;
    }

    protected function send(string $path, array $data): TestResponse
    {
        $response = $this->postJson('/api/v1/storefront/'.$path, $data, ['Authorization' => 'Bearer '.$this->apiToken]);
        app(CompanyContext::class)->set($this->company);

        return $response;
    }

    /** @return array{0: Company, 1: string} */
    protected function makeSite(string $name, string $slug): array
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

        [, $token] = CompanyApiKey::generate($company);

        return [$company->fresh(), $token];
    }
}
