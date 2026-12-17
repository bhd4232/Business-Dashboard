<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\Lead;
use App\Models\LeadAttachment;
use App\Models\LeadItem;
use App\Models\Product;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use App\Services\Crm\FormLeadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * POST /api/v1/storefront/quote-requests: a quotation request from the Next.js site's quote form
 * lands on the CRM as a Lead (source "website") with the products the buyer listed.
 */
class StorefrontApiQuoteRequestTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected string $apiToken;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->company, $this->apiToken] = $this->makeCompany('Noor Solar Energy', 'noor-solar');
        app(CompanyContext::class)->set($this->company);
    }

    // ------------------------------------------------------------ the gates

    public function test_it_needs_the_company_key_and_the_next_js_site_switched_on(): void
    {
        $this->postJson('/api/v1/storefront/quote-requests', $this->payload())->assertStatus(401)->assertJsonPath('error', 'missing_api_key');

        [, $offToken] = $this->makeCompany('Retail Co', 'retail-co', enabled: false);
        $this->quote($this->payload(), $offToken)->assertStatus(403)->assertJsonPath('error', 'nextjs_site_disabled');

        $this->assertSame(0, Lead::query()->withoutGlobalScopes()->count());
    }

    // ------------------------------------------------------------ a request

    public function test_a_request_becomes_a_website_lead_with_its_details_and_items(): void
    {
        $panel = $this->product('Jinko 620W N-Type Panel', 'JKM620', ['slug' => 'jinko-620w']);

        $response = $this->quote($this->payload([
            'name' => '  Rahim Uddin ',
            'phone' => '+880 1712-345678',
            'email' => 'rahim@example.test',
            'company' => 'Rahim Textile Ltd',
            'location' => 'Gazipur',
            'quantity' => '2 containers',
            'message' => 'Need delivery before March.',
            'source_page' => '/en/products/jinko-620w',
            'utm_source' => 'facebook',
            'utm_medium' => 'cpc',
            'utm_campaign' => 'winter-sale',
            'items' => [
                ['product_slug' => 'jinko-620w', 'name' => 'ignored when the product is ours', 'model' => 'JKM620N', 'quantity' => '500 pcs'],
                ['name' => '10kW Hybrid Inverter', 'quantity' => '4', 'unit_note' => 'pcs'],
            ],
        ]))->assertCreated();

        $year = now()->format('Y');
        $response->assertJsonPath('data.reference', "Q-{$year}-000001")
            ->assertJsonPath('data.status', 'new')
            ->assertJsonPath('data.items_count', 2);

        $lead = Lead::query()->firstOrFail();
        $this->assertSame('Rahim Uddin', $lead->name);
        $this->assertSame('01712345678', $lead->phone, 'phones are stored in the local 01XXXXXXXXX form');
        $this->assertSame('website', $lead->source);
        $this->assertSame('new', $lead->status);
        $this->assertSame('Rahim Textile Ltd', $lead->company_name);
        $this->assertSame('Gazipur', $lead->location);
        $this->assertSame('2 containers', $lead->quantity_note);
        $this->assertSame('Need delivery before March.', $lead->note);
        $this->assertSame('/en/products/jinko-620w', $lead->source_page);
        $this->assertSame(['facebook', 'cpc', 'winter-sale'], [$lead->utm_source, $lead->utm_medium, $lead->utm_campaign]);
        $this->assertSame('Jinko 620W N-Type Panel × 500 pcs, 10kW Hybrid Inverter × 4', $lead->interest);
        $this->assertSame($this->company->getKey(), $lead->company_id);

        $items = $lead->items;
        $this->assertCount(2, $items);
        $this->assertSame($panel->getKey(), $items[0]->product_id);
        $this->assertSame('Jinko 620W N-Type Panel', $items[0]->name, 'a product of ours is named by the product, not by the typed name');
        $this->assertSame('JKM620N', $items[0]->model);
        $this->assertSame('500 pcs', $items[0]->quantity);
        $this->assertNull($items[1]->product_id);
        $this->assertSame('10kW Hybrid Inverter', $items[1]->name);
        $this->assertSame('pcs', $items[1]->unit_note);
        $this->assertSame([0, 1], $items->pluck('sort_order')->all());
    }

    public function test_a_request_needs_only_a_name_and_a_phone(): void
    {
        $this->quote(['name' => 'Karim', 'phone' => '01812345678'])->assertCreated()->assertJsonPath('data.items_count', 0);

        $lead = Lead::query()->firstOrFail();
        $this->assertNull($lead->interest);
        $this->assertNull($lead->company_name);
        $this->assertCount(0, $lead->items);
    }

    public function test_bad_input_is_refused_and_nothing_is_saved(): void
    {
        $this->quote([])->assertStatus(422)->assertJsonValidationErrors(['name', 'phone']);
        $this->quote($this->payload(['email' => 'not-an-email']))->assertStatus(422)->assertJsonValidationErrors(['email']);
        $this->quote($this->payload(['items' => [['quantity' => '5']]]))->assertStatus(422)->assertJsonValidationErrors(['items.0.name']);
        $this->quote($this->payload(['items' => array_fill(0, 51, ['name' => 'Panel'])]))->assertStatus(422)->assertJsonValidationErrors(['items']);

        $this->assertSame(0, Lead::query()->count());
        $this->assertSame(0, LeadItem::query()->count());
    }

    public function test_a_line_whose_product_is_unknown_and_unnamed_is_left_out(): void
    {
        $this->quote($this->payload(['items' => [
            ['product_slug' => 'removed-product', 'quantity' => '3'],
            ['name' => 'Battery 5kWh', 'quantity' => '2'],
        ]]))->assertCreated()->assertJsonPath('data.items_count', 1);

        $this->assertSame(['Battery 5kWh'], LeadItem::query()->pluck('name')->all());
    }

    public function test_another_companys_product_is_never_matched(): void
    {
        [$other, $otherToken] = $this->makeCompany('Other Co', 'other-co');
        app(CompanyContext::class)->set($other);
        $this->product('Other Co Panel', 'OTH1', ['slug' => 'shared-slug']);
        app(CompanyContext::class)->set($this->company);

        $this->quote($this->payload(['items' => [['product_slug' => 'shared-slug', 'name' => 'Typed name']]]))->assertCreated();

        $item = LeadItem::query()->firstOrFail();
        $this->assertNull($item->product_id);
        $this->assertSame('Typed name', $item->name);
        $this->assertSame($this->company->getKey(), $item->company_id);
    }

    // ----------------------------------------------- numbering and repeats

    public function test_references_count_up_per_company_and_year(): void
    {
        $year = now()->format('Y');

        $this->quote($this->payload())->assertCreated()->assertJsonPath('data.reference', "Q-{$year}-000001");
        $this->quote($this->payload())->assertCreated()->assertJsonPath('data.reference', "Q-{$year}-000002");

        [$other, $otherToken] = $this->makeCompany('Other Co', 'other-co');
        $this->quote($this->payload(), $otherToken)->assertCreated()->assertJsonPath('data.reference', "Q-{$year}-000001");
        app(CompanyContext::class)->set($this->company);

        $this->assertSame(2, Lead::query()->count());
    }

    /**
     * Live, 2026-12-13: the Noor Solar website made a number from the time ("Q-2026-MIABC12X") when its counted
     * number was taken, and the import kept the numbers its buyers hold. The longest number was then read as
     * the highest, its serial as 0, every new request was given "...-000001" again, and the insert failed on the
     * unique number five times (a 500, which nginx turned into a 503): no Noor quote could be received.
     */
    public function test_an_imported_number_that_is_not_a_serial_does_not_block_new_requests(): void
    {
        $year = now()->format('Y');

        foreach (["Q-{$year}-000001", "Q-{$year}-000002", "Q-{$year}-MIABC12X", "Q-{$year}-000009"] as $reference) {
            Lead::query()->create(['name' => 'Imported', 'phone' => '01700000000', 'source' => 'website', 'reference' => $reference]);
        }

        $this->quote($this->payload())->assertCreated()->assertJsonPath('data.reference', "Q-{$year}-000010");
        $this->quote($this->payload())->assertCreated()->assertJsonPath('data.reference', "Q-{$year}-000011");
        $this->assertSame(6, Lead::query()->count());
    }

    public function test_closing_the_unfinished_form_failing_never_loses_the_request(): void
    {
        $this->mock(FormLeadService::class, function ($mock): void {
            $mock->shouldReceive('markConverted')->andThrow(new \RuntimeException('form capture table locked'));
        });
        Log::spy();

        $this->quote($this->payload(['capture_key' => 'tab-1']))->assertCreated();

        $this->assertSame(1, Lead::query()->count());
        Log::shouldHaveReceived('error')->withArgs(fn (string $message): bool => str_contains($message, 'unfinished-form'))->once();
    }

    public function test_a_lead_in_trash_still_holds_its_number(): void
    {
        $year = now()->format('Y');
        $this->quote($this->payload())->assertCreated();
        Lead::query()->firstOrFail()->delete();

        $this->quote($this->payload())->assertCreated()->assertJsonPath('data.reference', "Q-{$year}-000002");
    }

    public function test_sending_the_same_external_reference_again_returns_the_request_already_received(): void
    {
        $first = $this->quote($this->payload(['external_reference' => 'form-abc-123']))->assertCreated();
        $again = $this->quote($this->payload(['external_reference' => 'form-abc-123', 'name' => 'Someone else']))->assertOk();

        $this->assertSame($first->json('data.reference'), $again->json('data.reference'));
        $this->assertSame(1, Lead::query()->count());
        $this->assertSame('Rahim', Lead::query()->firstOrFail()->name);
    }

    // ------------------------------------------------------------ abuse

    public function test_one_visitor_cannot_flood_the_requests_but_others_still_can(): void
    {
        RateLimiter::clear('storefront-lead:'.sha1($this->apiToken).':203.0.113.9');

        foreach (range(1, 10) as $i) {
            $this->quote($this->payload(['client_ip' => '203.0.113.9']))->assertCreated();
        }

        $this->quote($this->payload(['client_ip' => '203.0.113.9']))->assertStatus(429);
        $this->quote($this->payload(['client_ip' => '198.51.100.4']))->assertCreated();
    }

    // ------------------------------------------------------------ a file

    public function test_a_file_sent_with_the_request_is_kept_privately_for_staff(): void
    {
        Storage::fake('local');

        $file = UploadedFile::fake()->createWithContent('../../my BOQ <final>.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n");

        $this->quoteWithFile($this->payload(), $file)->assertCreated()->assertJsonPath('data.attachments_count', 1);

        $attachment = LeadAttachment::query()->sole();
        $this->assertSame(Lead::query()->sole()->getKey(), $attachment->lead_id);
        $this->assertSame($this->company->getKey(), $attachment->company_id);
        $this->assertSame('application/pdf', $attachment->mime);
        $this->assertSame($file->getSize(), $attachment->size);
        $this->assertStringNotContainsString('/', $attachment->filename);
        $this->assertStringNotContainsString('<', $attachment->filename);
        $this->assertStringEndsWith('.pdf', $attachment->filename);

        // Stored under the company's private area with a random name, never the buyer's name.
        $this->assertStringContainsString('/private/', $attachment->path);
        $this->assertStringNotContainsString('BOQ', $attachment->path);
        Storage::disk('local')->assertExists($attachment->path);
    }

    public function test_every_allowed_type_is_accepted_when_its_first_bytes_match(): void
    {
        Storage::fake('local');

        $files = [
            'a.pdf' => "%PDF-1.7\n",
            'a.xlsx' => "PK\x03\x04rest",
            'a.xls' => "\xD0\xCF\x11\xE0rest",
            'a.csv' => "name,qty\nPanel,5\n",
            'a.jpg' => "\xFF\xD8\xFFrest",
            'a.png' => "\x89PNG\r\n\x1A\nrest",
            'a.webp' => 'RIFF1234WEBPrest',
        ];

        foreach ($files as $name => $content) {
            $this->quoteWithFile($this->payload(), UploadedFile::fake()->createWithContent($name, $content))
                ->assertCreated()->assertJsonPath('data.attachments_count', 1);
        }

        $this->assertSame(count($files), LeadAttachment::query()->count());
    }

    public function test_a_file_that_is_not_allowed_is_refused_and_the_request_is_not_saved(): void
    {
        Storage::fake('local');

        $cases = [
            'type_not_allowed' => UploadedFile::fake()->createWithContent('run.exe', "MZ\x90\x00"),
            'type_not_allowed ' => UploadedFile::fake()->createWithContent('page.html', '<script>alert(1)</script>'),
            'not_a_valid_file' => UploadedFile::fake()->createWithContent('fake.pdf', '<?php echo 1;'),
            'not_a_valid_file ' => UploadedFile::fake()->createWithContent('fake.png', "MZ\x90\x00"),
            'not_a_valid_file  ' => UploadedFile::fake()->createWithContent('binary.csv', "a,b\x00\x01\x02"),
            'too_large' => UploadedFile::fake()->create('huge.pdf', 10 * 1024 + 1, 'application/pdf'),
        ];

        foreach ($cases as $code => $file) {
            $this->quoteWithFile($this->payload(), $file)
                ->assertStatus(422)
                ->assertJsonValidationErrors(['attachment'])
                ->assertJsonPath('errors.attachment.0', trim($code));
        }

        $this->assertSame(0, Lead::query()->count());
        $this->assertSame(0, LeadAttachment::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_repeated_request_does_not_store_the_file_again(): void
    {
        Storage::fake('local');
        $file = fn (): UploadedFile => UploadedFile::fake()->createWithContent('boq.pdf', "%PDF-1.4\n");

        $this->quoteWithFile($this->payload(['external_reference' => 'dup-1']), $file())->assertCreated();
        $this->quoteWithFile($this->payload(['external_reference' => 'dup-1']), $file())->assertOk();

        $this->assertSame(1, LeadAttachment::query()->count());
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_a_failed_file_store_never_loses_the_request(): void
    {
        // The company storage cannot be reached: the request is still saved, without its file.
        $this->mock(CompanyStorageService::class)
            ->shouldReceive('putPrivate')->andThrow(new \RuntimeException('disk is full'));

        $this->quoteWithFile($this->payload(), UploadedFile::fake()->createWithContent('boq.pdf', "%PDF-1.4\n"))
            ->assertCreated()->assertJsonPath('data.attachments_count', 0);

        $this->assertSame(1, Lead::query()->count());
        $this->assertSame(0, LeadAttachment::query()->count());
    }

    public function test_removing_a_lead_for_good_removes_its_files(): void
    {
        Storage::fake('local');
        $this->quoteWithFile($this->payload(), UploadedFile::fake()->createWithContent('boq.pdf', "%PDF-1.4\n"))->assertCreated();
        $path = LeadAttachment::query()->sole()->path;
        Storage::disk('local')->assertExists($path);

        // In Trash the file stays: the lead can come back.
        Lead::query()->sole()->delete();
        Storage::disk('local')->assertExists($path);

        Lead::query()->withTrashed()->sole()->forceDelete();

        $this->assertSame(0, LeadAttachment::query()->count());
        Storage::disk('local')->assertMissing($path);
    }

    // ------------------------------------------------- a signed-in customer

    public function test_a_signed_in_customers_requests_are_listed_for_them_and_no_one_else(): void
    {
        Storage::fake('local');
        $mine = $this->customerToken('Rahim', '01711111111');
        $other = $this->customerToken('Karim', '01822222222');

        $this->quoteWithFile($this->payload(['items' => [['name' => 'Jinko Panel', 'quantity' => '500 pcs']], 'company' => 'Rahim Ltd', 'location' => 'Gazipur', 'message' => 'Urgent']), UploadedFile::fake()->createWithContent('boq.pdf', "%PDF-1.4\n"), customerToken: $mine)->assertCreated();
        $this->quote($this->payload(['name' => 'Karim']), customerToken: $other)->assertCreated();
        $this->quote($this->payload(['name' => 'A guest']))->assertCreated();

        $own = Lead::query()->where('name', 'Rahim')->sole();
        $this->assertNotNull($own->submitted_by_customer_id);
        $this->assertNull(Lead::query()->where('name', 'A guest')->sole()->submitted_by_customer_id);

        $list = $this->listRequests($mine)->assertOk();
        $list->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 1);
        $list->assertJsonPath('data.0.reference', $own->reference)
            ->assertJsonPath('data.0.status', 'new')
            ->assertJsonPath('data.0.company', 'Rahim Ltd')
            ->assertJsonPath('data.0.location', 'Gazipur')
            ->assertJsonPath('data.0.message', 'Urgent')
            ->assertJsonPath('data.0.items.0.name', 'Jinko Panel')
            ->assertJsonPath('data.0.items.0.quantity', '500 pcs')
            ->assertJsonPath('data.0.attachments.0.filename', 'boq.pdf');

        // What staff keep to themselves is not in the answer.
        $row = $list->json('data.0');
        foreach (['note', 'assigned_to', 'estimated_value', 'qualification', 'phone', 'email', 'id'] as $private) {
            $this->assertArrayNotHasKey($private, $row);
        }
        $this->assertArrayNotHasKey('path', $row['attachments'][0]);

        $this->listRequests($other)->assertJsonCount(1, 'data')->assertJsonPath('data.0.reference', Lead::query()->where('name', 'Karim')->sole()->reference);
    }

    public function test_the_list_needs_a_live_customer_login(): void
    {
        $this->listRequests(null)->assertStatus(401)->assertJsonPath('error', 'customer_unauthenticated');
        $this->listRequests('not-a-real-token')->assertStatus(401)->assertJsonPath('error', 'customer_unauthenticated');
    }

    public function test_a_wrong_or_old_login_still_lets_the_request_through_unlinked(): void
    {
        $this->quote($this->payload(), customerToken: 'not-a-real-token')->assertCreated();

        $this->assertNull(Lead::query()->sole()->submitted_by_customer_id);
    }

    public function test_a_request_in_trash_leaves_the_customers_list(): void
    {
        $token = $this->customerToken('Rahim', '01711111111');
        $this->quote($this->payload(), customerToken: $token)->assertCreated();
        $this->listRequests($token)->assertJsonCount(1, 'data');

        Lead::query()->sole()->delete();

        $this->listRequests($token)->assertJsonCount(0, 'data');
    }

    public function test_a_customer_in_another_company_sees_nothing_of_it(): void
    {
        $mine = $this->customerToken('Rahim', '01711111111');
        $this->quote($this->payload(), customerToken: $mine)->assertCreated();

        [$other, $otherKey] = $this->makeCompany('Other Co', 'other-co');
        $response = $this->postJson('/api/v1/storefront/account/register', [
            'name' => 'Stranger', 'phone' => '01933333333', 'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1',
        ], ['Authorization' => 'Bearer '.$otherKey])->assertCreated();
        app(CompanyContext::class)->set($this->company);

        $this->listRequests($response->json('data.token'), $otherKey)->assertOk()->assertJsonCount(0, 'data');
        // A token of one company is no login at all in another.
        $this->listRequests($mine, $otherKey)->assertStatus(401);
    }

    // ------------------------------------------------------------ helpers

    protected function quoteWithFile(array $data, UploadedFile $file, ?string $apiToken = null, ?string $customerToken = null): TestResponse
    {
        $headers = ['Authorization' => 'Bearer '.($apiToken ?? $this->apiToken), 'Accept' => 'application/json'];

        if ($customerToken !== null) {
            $headers['X-Customer-Token'] = $customerToken;
        }

        $response = $this->post('/api/v1/storefront/quote-requests', $data + ['attachment' => $file], $headers);
        app(CompanyContext::class)->set($this->company);

        return $response;
    }

    protected function customerToken(string $name, string $phone): string
    {
        $response = $this->postJson('/api/v1/storefront/account/register', [
            'name' => $name, 'phone' => $phone, 'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1',
        ], ['Authorization' => 'Bearer '.$this->apiToken])->assertCreated();
        app(CompanyContext::class)->set($this->company);

        return (string) $response->json('data.token');
    }

    protected function listRequests(?string $customerToken, ?string $apiToken = null): TestResponse
    {
        $headers = ['Authorization' => 'Bearer '.($apiToken ?? $this->apiToken)];

        if ($customerToken !== null) {
            $headers['X-Customer-Token'] = $customerToken;
        }

        $response = $this->getJson('/api/v1/storefront/account/quote-requests', $headers);
        app(CompanyContext::class)->set($this->company);

        return $response;
    }

    /** @param array<string, mixed> $overrides */
    protected function payload(array $overrides = []): array
    {
        return array_merge(['name' => 'Rahim', 'phone' => '01712345678'], $overrides);
    }

    protected function quote(array $data, ?string $apiToken = null, ?string $customerToken = null): TestResponse
    {
        $headers = ['Authorization' => 'Bearer '.($apiToken ?? $this->apiToken)];

        if ($customerToken !== null) {
            $headers['X-Customer-Token'] = $customerToken;
        }

        $response = $this->postJson('/api/v1/storefront/quote-requests', $data, $headers);

        // The API clears its company when the call ends; the test goes on as that company's admin.
        app(CompanyContext::class)->set($this->company);

        return $response;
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

    /** @return array{0: Company, 1: string} */
    protected function makeCompany(string $name, string $slug, bool $enabled = true): array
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
            'nextjs_site_enabled' => $enabled,
            'customer_accounts_enabled' => true,
        ]);

        [, $token] = CompanyApiKey::generate($company);

        return [$company->fresh(), $token];
    }
}
