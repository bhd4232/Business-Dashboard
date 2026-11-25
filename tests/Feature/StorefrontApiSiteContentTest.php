<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use App\Support\StorefrontApi\PhoneDisplay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * GET /site → `content` and `contact` (Noor Solar move, step 2): the company-wide text, photos and links the old
 * backend kept in one `site_config` setting, each text in the visitor's language.
 */
class StorefrontApiSiteContentTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected StorefrontSetting $site;

    protected string $apiToken;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->company, $this->site, $this->apiToken] = $this->makeSite('Noor Solar Energy', 'noor-solar');
        app(CompanyContext::class)->set($this->company);
    }

    public function test_a_site_with_nothing_filled_in_sends_empty_values_and_keeps_its_old_keys(): void
    {
        $data = $this->site()->assertOk()->json('data');

        $this->assertNull($data['content']['tagline']);
        $this->assertNull($data['content']['about']['headline']);
        $this->assertSame([], $data['content']['process']['steps']);
        $this->assertSame([], $data['content']['photos']);
        $this->assertNull($data['content']['google']['maps_url']);
        $this->assertNull($data['content']['warranty']['claim']);
        $this->assertSame([], $data['contact']['lines']);
        $this->assertNull($data['contact']['address']);
        $this->assertNull($data['contact']['phone_display']);
        $this->assertNull($data['hero']['secondary_cta_label']);
        // The keys the website already reads are still there.
        $this->assertArrayHasKey('whatsapp_number', $data['contact']);
        $this->assertArrayHasKey('heading', $data['hero']);
    }

    public function test_the_features_say_whether_visitors_may_review_without_an_account(): void
    {
        $this->assertFalse($this->site()->assertOk()->json('data.features.guest_reviews_enabled'), 'off by default');

        $this->site->update(['guest_reviews_enabled' => true]);

        $this->assertTrue($this->site()->json('data.features.guest_reviews_enabled'));
        // The other features keep their keys.
        $this->assertArrayHasKey('customer_accounts_enabled', $this->site()->json('data.features'));
        $this->assertArrayHasKey('reseller_program_enabled', $this->site()->json('data.features'));
    }

    public function test_every_text_comes_in_the_visitors_language_with_the_english_as_fallback(): void
    {
        $this->site->update([
            'tagline' => 'Direct importer and bulk B2B supplier',
            'contact_address' => 'House 38, Uttara, Dhaka',
            'contact_hours' => 'Sat - Thu: 9 AM - 7 PM',
            'hero_secondary_cta_label' => 'View available stock',
            'about_headline' => 'Engineering-grade solar equipment',
            'about_body' => 'We import and supply solar equipment.',
            'closing_cta_headline' => 'Ready to order?',
            'process_headline' => 'Order in four steps',
            'warranty_claim_text' => 'Send the invoice and serial numbers.',
            'translations' => [
                'tagline' => ['bn' => 'সরাসরি আমদানিকারক'],
                'contact_address' => ['bn' => 'হাউস ৩৮, উত্তরা, ঢাকা'],
                'contact_hours' => ['bn' => 'শনি - বৃহস্পতি: সকাল ৯টা - সন্ধ্যা ৭টা'],
                'hero_secondary_cta_label' => ['bn' => 'রেডি স্টক দেখুন'],
                'about_headline' => ['bn' => 'ইঞ্জিনিয়ারিং-গ্রেড সোলার ইকুইপমেন্ট'],
                'process_headline' => ['bn' => 'চারটি ধাপে অর্ডার'],
            ],
        ]);

        $english = $this->site()->json('data');
        $this->assertSame('Direct importer and bulk B2B supplier', $english['content']['tagline']);
        $this->assertSame('House 38, Uttara, Dhaka', $english['contact']['address']);
        $this->assertSame('Sat - Thu: 9 AM - 7 PM', $english['contact']['hours']);
        $this->assertSame('View available stock', $english['hero']['secondary_cta_label']);
        $this->assertSame('Engineering-grade solar equipment', $english['content']['about']['headline']);
        $this->assertSame('We import and supply solar equipment.', $english['content']['about']['body']);

        $bangla = $this->site('?lang=bn')->json('data');
        $this->assertSame('সরাসরি আমদানিকারক', $bangla['content']['tagline']);
        $this->assertSame('হাউস ৩৮, উত্তরা, ঢাকা', $bangla['contact']['address']);
        $this->assertSame('শনি - বৃহস্পতি: সকাল ৯টা - সন্ধ্যা ৭টা', $bangla['contact']['hours']);
        $this->assertSame('রেডি স্টক দেখুন', $bangla['hero']['secondary_cta_label']);
        $this->assertSame('ইঞ্জিনিয়ারিং-গ্রেড সোলার ইকুইপমেন্ট', $bangla['content']['about']['headline']);
        $this->assertSame('চারটি ধাপে অর্ডার', $bangla['content']['process']['headline']);
        // No Bangla version was written: the English shows rather than a blank.
        $this->assertSame('We import and supply solar equipment.', $bangla['content']['about']['body']);
        $this->assertSame('Ready to order?', $bangla['content']['closing_cta']['headline']);
        $this->assertSame('Send the invoice and serial numbers.', $bangla['content']['warranty']['claim']);
    }

    public function test_the_process_steps_keep_their_order_and_their_own_bangla_text(): void
    {
        $this->site->update(['process_steps' => [
            ['title' => 'Request a quote', 'description' => 'Tell us what you need.', 'translations' => ['title' => ['bn' => 'কোটেশনের অনুরোধ করুন']]],
            ['title' => '', 'description' => 'A step with no title is dropped.'],
            ['title' => 'Confirm specifications', 'translations' => ['title' => ['bn' => 'স্পেসিফিকেশন যাচাই'], 'description' => ['bn' => 'ডেটাশিট যাচাই']]],
        ]]);

        $this->assertSame([
            ['title' => 'Request a quote', 'description' => 'Tell us what you need.'],
            ['title' => 'Confirm specifications', 'description' => 'ডেটাশিট যাচাই'],
        ], $this->site()->json('data.content.process.steps'));

        $this->assertSame(
            ['title' => 'কোটেশনের অনুরোধ করুন', 'description' => 'Tell us what you need.'],
            $this->site('?lang=bn')->json('data.content.process.steps.0'),
        );
    }

    public function test_contact_lines_work_for_a_call_and_for_whatsapp(): void
    {
        $this->site->update([
            'phone_number' => '01728714614',
            'whatsapp_number' => '+8801728714614',
            'contact_lines' => [
                ['label' => 'Sales desk', 'phone' => '+880 1728-714614', 'translations' => ['label' => ['bn' => 'সেলস ডেস্ক']]],
                ['label' => 'Owner', 'phone' => '01711110516', 'whatsapp' => '01911223344'],
                ['label' => 'No number', 'phone' => ''],
            ],
        ]);

        $contact = $this->site('?lang=bn')->json('data.contact');

        $this->assertSame('+880 1728-714614', $contact['phone_display']);
        $this->assertSame('+880 1728-714614', $contact['whatsapp_display']);
        $this->assertSame([
            ['label' => 'সেলস ডেস্ক', 'phone' => '+8801728714614', 'whatsapp' => '8801728714614', 'display' => '+880 1728-714614'],
            ['label' => 'Owner', 'phone' => '+8801711110516', 'whatsapp' => '8801911223344', 'display' => '+880 1711-110516'],
        ], $contact['lines']);
    }

    public function test_business_photos_are_links_to_this_companys_own_files_only(): void
    {
        $storage = app(CompanyStorageService::class);
        $own = $storage->publicDirectory($this->company, 'storefront/photos').'/warehouse.webp';
        $theirs = $storage->publicDirectory(Company::query()->create([
            'name' => 'Other Co',
            'slug' => 'other-co',
            'domain' => 'other.example.test',
            'invoice_prefix' => 'OTH',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]), 'storefront/photos').'/stolen.webp';
        app(CompanyContext::class)->set($this->company);

        $this->site->update(['business_photos' => [
            'warehouse' => $own,
            'delivery' => '',
            'team' => $theirs,
            'not_a_slot' => $own,
        ]]);

        $photos = $this->site()->json('data.content.photos');

        $this->assertSame(['warehouse'], array_keys($photos));
        $this->assertStringStartsWith('http', $photos['warehouse']);
        $this->assertStringContainsString('warehouse.webp', $photos['warehouse']);
    }

    public function test_the_google_links_are_sent_as_typed(): void
    {
        $this->site->update([
            'google_business_profile_url' => 'https://maps.app.goo.gl/profile',
            'google_review_url' => 'https://g.page/r/abc/review',
            'google_maps_url' => 'https://maps.app.goo.gl/map',
            'google_place_id' => 'ChIJy3hLBVfFVTcR',
        ]);

        $this->assertSame([
            'business_profile_url' => 'https://maps.app.goo.gl/profile',
            'review_url' => 'https://g.page/r/abc/review',
            'maps_url' => 'https://maps.app.goo.gl/map',
            'place_id' => 'ChIJy3hLBVfFVTcR',
        ], $this->site()->json('data.content.google'));
    }

    public function test_another_companys_content_never_shows(): void
    {
        $this->site->update(['tagline' => 'Mine']);
        [$other, $otherSite, $otherToken] = $this->makeSite('Other Co', 'other-co');
        $otherSite->update(['tagline' => 'Theirs', 'process_steps' => [['title' => 'Their step']]]);
        app(CompanyContext::class)->set($this->company);

        $this->assertSame('Mine', $this->site()->json('data.content.tagline'));
        $this->assertSame([], $this->site()->json('data.content.process.steps'));
        $this->assertSame('Theirs', $this->site('', $otherToken)->json('data.content.tagline'));
    }

    public function test_phone_numbers_are_printed_the_bangladesh_way(): void
    {
        $this->assertSame('+880 1728-714614', PhoneDisplay::format('01728714614'));
        $this->assertSame('+880 1728-714614', PhoneDisplay::format('8801728714614'));
        $this->assertSame('+880 1728-714614', PhoneDisplay::format('+880 1728-714614'));
        $this->assertSame('+8801728714614', PhoneDisplay::tel('01728714614'));
        $this->assertSame('8801728714614', PhoneDisplay::digits('+880 (1728) 714-614'));
        // Another country's number is only cleaned, never reshaped.
        $this->assertSame('+442071234567', PhoneDisplay::format('+44 20 7123 4567'));
        $this->assertNull(PhoneDisplay::format(''));
        $this->assertNull(PhoneDisplay::tel(null));
    }

    // ------------------------------------------------------------ helpers

    protected function site(string $query = '', ?string $token = null): TestResponse
    {
        $response = $this->getJson('/api/v1/storefront/site'.$query, ['Authorization' => 'Bearer '.($token ?? $this->apiToken)]);
        app(CompanyContext::class)->set($this->company);

        return $response;
    }

    /** @return array{0: Company, 1: StorefrontSetting, 2: string} */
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

        $site = StorefrontSetting::query()->create([
            'company_id' => $company->getKey(),
            'site_type' => StorefrontSetting::SITE_NEXTJS,
            'is_published' => true,
            'nextjs_site_enabled' => true,
        ]);

        [, $token] = CompanyApiKey::generate($company);

        return [$company->fresh(), $site, $token];
    }
}
