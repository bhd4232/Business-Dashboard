<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\StorefrontCertification;
use App\Models\StorefrontFaq;
use App\Models\StorefrontPartner;
use App\Models\StorefrontProject;
use App\Models\StorefrontSetting;
use App\Models\StorefrontStat;
use App\Models\StorefrontTestimonial;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * GET /testimonials, /faqs, /stats, /certifications, /partners and /projects (Noor Solar move, steps 5a and 5b): the
 * website's content lists, in the owner's order, only what is switched on, each text in the visitor's language.
 */
class StorefrontApiContentListsTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected string $apiToken;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->company, $this->apiToken] = $this->makeSite('Noor Solar Energy', 'noor-solar');
        app(CompanyContext::class)->set($this->company);
    }

    /** @return array<string, array{0: string}> */
    public static function lists(): array
    {
        return [
            'testimonials' => ['testimonials'],
            'faqs' => ['faqs'],
            'stats' => ['stats'],
            'certifications' => ['certifications'],
            'partners' => ['partners'],
            'projects' => ['projects'],
        ];
    }

    #[DataProvider('lists')]
    public function test_a_list_with_nothing_in_it_is_an_empty_list(string $list): void
    {
        $this->assertSame([], $this->api($list)->assertOk()->json('data'));
    }

    #[DataProvider('lists')]
    public function test_a_list_needs_the_company_key(string $list): void
    {
        $this->getJson('/api/v1/storefront/'.$list)->assertUnauthorized();
    }

    public function test_the_faq_is_listed_in_the_owners_order_without_what_is_switched_off_or_deleted(): void
    {
        StorefrontFaq::query()->create(['question' => 'Second', 'answer' => 'b', 'sort_order' => 2]);
        StorefrontFaq::query()->create(['question' => 'Hidden', 'answer' => 'x', 'sort_order' => 0, 'is_active' => false]);
        StorefrontFaq::query()->create(['question' => 'First', 'answer' => 'a', 'sort_order' => 1]);
        StorefrontFaq::query()->create(['question' => 'Deleted', 'answer' => 'x', 'sort_order' => 0])->delete();
        // The same sort order keeps the oldest first.
        StorefrontFaq::query()->create(['question' => 'Third A', 'answer' => 'c', 'sort_order' => 3]);
        StorefrontFaq::query()->create(['question' => 'Third B', 'answer' => 'd', 'sort_order' => 3]);

        $rows = $this->api('faqs')->json('data');

        $this->assertSame(['First', 'Second', 'Third A', 'Third B'], array_column($rows, 'question'));
        $this->assertSame(['id', 'question', 'answer'], array_keys($rows[0]));
    }

    #[DataProvider('lists')]
    public function test_every_list_asks_the_database_for_the_owners_order_instead_of_trusting_an_index(string $list): void
    {
        DB::enableQueryLog();
        DB::flushQueryLog();

        $this->api($list)->assertOk();

        $query = collect(DB::getQueryLog())->pluck('query')->first(fn (string $sql): bool => str_contains($sql, '"storefront_'.$list.'"'));

        $this->assertNotNull($query, 'the list reads its own table');
        $this->assertMatchesRegularExpression('/order by "storefront_'.$list.'"\."sort_order" asc, "storefront_'.$list.'"\."id" asc/', $query);
    }

    public function test_the_faq_comes_in_the_visitors_language_with_the_english_as_fallback(): void
    {
        StorefrontFaq::query()->create([
            'question' => 'Do you deliver outside Dhaka?',
            'answer' => 'Yes, to every district.',
            'translations' => ['question' => ['bn' => 'আপনারা কি ঢাকার বাইরে ডেলিভারি দেন?']],
        ]);

        $english = $this->api('faqs')->json('data.0');
        $this->assertSame('Do you deliver outside Dhaka?', $english['question']);

        $bangla = $this->api('faqs', '?lang=bn')->json('data.0');
        $this->assertSame('আপনারা কি ঢাকার বাইরে ডেলিভারি দেন?', $bangla['question']);
        // No Bangla answer was written: the English one shows rather than a blank.
        $this->assertSame('Yes, to every district.', $bangla['answer']);
    }

    public function test_testimonials_carry_the_author_and_a_link_to_the_photo(): void
    {
        $photo = app(CompanyStorageService::class)->publicDirectory($this->company, 'storefront/testimonials').'/rahim.webp';

        StorefrontTestimonial::query()->create([
            'quote' => 'The panels arrived on time.',
            'author_name' => 'Rahim Uddin',
            'author_role' => 'Project manager',
            'author_company' => 'Sunrise Textile',
            'photo' => $photo,
            'translations' => [
                'quote' => ['bn' => 'প্যানেল সময়মতো পৌঁছেছে।'],
                'author_name' => ['bn' => 'রহিম উদ্দিন'],
                'author_company' => ['bn' => 'সানরাইজ টেক্সটাইল'],
            ],
        ]);
        StorefrontTestimonial::query()->create(['quote' => 'Good service.', 'author_name' => 'Karim', 'sort_order' => 5]);

        $english = $this->api('testimonials')->json('data');
        $this->assertSame('Rahim Uddin', $english[0]['author_name']);
        $this->assertSame('Project manager', $english[0]['author_role']);
        $this->assertSame('Sunrise Textile', $english[0]['company']);
        $this->assertStringStartsWith('http', $english[0]['photo_url']);
        $this->assertStringContainsString('rahim.webp', $english[0]['photo_url']);
        $this->assertNull($english[1]['photo_url']);
        $this->assertNull($english[1]['author_role']);

        $bangla = $this->api('testimonials', '?lang=bn')->json('data');
        $this->assertSame('প্যানেল সময়মতো পৌঁছেছে।', $bangla[0]['quote']);
        $this->assertSame('রহিম উদ্দিন', $bangla[0]['author_name']);
        $this->assertSame('সানরাইজ টেক্সটাইল', $bangla[0]['company']);
        // The role has no Bangla version: the English shows.
        $this->assertSame('Project manager', $bangla[0]['author_role']);
        $this->assertSame('Karim', $bangla[1]['author_name']);
    }

    public function test_a_statistic_sends_its_number_as_a_number_with_its_symbols(): void
    {
        StorefrontStat::query()->create([
            'label' => 'Capacity supplied',
            'value' => 250,
            'suffix' => 'MW+',
            'description' => 'Across Bangladesh',
            'translations' => ['label' => ['bn' => 'সরবরাহকৃত ক্ষমতা']],
            'sort_order' => 1,
        ]);
        StorefrontStat::query()->create(['label' => 'Customer rating', 'value' => 4.75, 'prefix' => '★', 'sort_order' => 2]);

        $rows = $this->api('stats', '?lang=bn')->json('data');

        $this->assertSame(250, $rows[0]['value']);
        $this->assertSame('MW+', $rows[0]['suffix']);
        $this->assertNull($rows[0]['prefix']);
        $this->assertSame('সরবরাহকৃত ক্ষমতা', $rows[0]['label']);
        $this->assertSame('Across Bangladesh', $rows[0]['description']);
        $this->assertSame(4.75, $rows[1]['value']);
        $this->assertSame('★', $rows[1]['prefix']);
        $this->assertSame(['id', 'label', 'value', 'prefix', 'suffix', 'description'], array_keys($rows[0]));
    }

    public function test_a_certificate_has_its_issuer_and_a_picture_link(): void
    {
        $image = app(CompanyStorageService::class)->publicDirectory($this->company, 'storefront/certifications').'/iec.webp';

        StorefrontCertification::query()->create([
            'name' => 'IEC 61215',
            'issuer' => 'TUV Rheinland',
            'description' => 'Design qualification of solar panels.',
            'image' => $image,
            'translations' => ['issuer' => ['bn' => 'টিইউভি রাইনল্যান্ড']],
        ]);

        $row = $this->api('certifications', '?lang=bn')->json('data.0');

        $this->assertSame('IEC 61215', $row['name']);
        $this->assertSame('টিইউভি রাইনল্যান্ড', $row['issuer']);
        $this->assertSame('Design qualification of solar panels.', $row['description']);
        $this->assertStringContainsString('iec.webp', $row['image_url']);
    }

    public function test_partners_have_no_bangla_version_and_only_a_web_link_leaves_the_erp(): void
    {
        $logo = app(CompanyStorageService::class)->publicDirectory($this->company, 'storefront/partners').'/jinko.webp';

        StorefrontPartner::query()->create(['name' => 'Jinko', 'logo' => $logo, 'url' => 'https://www.jinkosolar.com', 'sort_order' => 1]);
        StorefrontPartner::query()->create(['name' => 'Odd link', 'url' => 'javascript:alert(1)', 'sort_order' => 2]);
        StorefrontPartner::query()->create(['name' => 'No link', 'sort_order' => 3]);

        $rows = $this->api('partners', '?lang=bn')->json('data');

        $this->assertSame(['Jinko', 'Odd link', 'No link'], array_column($rows, 'name'));
        $this->assertSame('https://www.jinkosolar.com', $rows[0]['url']);
        $this->assertStringContainsString('jinko.webp', $rows[0]['logo_url']);
        $this->assertNull($rows[1]['url'], 'a link that is not http(s) is dropped');
        $this->assertNull($rows[2]['url']);
        $this->assertNull($rows[2]['logo_url']);
    }

    public function test_a_project_comes_with_everything_the_website_shows_in_the_visitors_language(): void
    {
        $image = app(CompanyStorageService::class)->publicDirectory($this->company, 'storefront/projects').'/gazipur.webp';

        StorefrontProject::query()->create([
            'title' => '500 kWp rooftop plant',
            'slug' => 'gazipur-rooftop',
            'client_name' => 'Sunrise Textile',
            'location' => 'Gazipur, Bangladesh',
            'project_type' => 'Industrial rooftop',
            'products_supplied' => '620W N-Type TOPCon panels (810 pcs)',
            'capacity' => '500 kWp',
            'completion_date' => 'Q3 2024',
            'summary' => 'A rooftop plant for a garment factory.',
            'image' => $image,
            'translations' => [
                'title' => ['bn' => '৫০০ কিলোওয়াট ছাদ প্রকল্প'],
                'project_type' => ['bn' => 'শিল্প ছাদ প্রকল্প'],
                'summary' => ['bn' => 'একটি পোশাক কারখানার ছাদ প্রকল্প।'],
            ],
        ]);

        $english = $this->api('projects')->json('data.0');
        $this->assertSame(
            ['id', 'slug', 'title', 'client_name', 'location', 'project_type', 'products_supplied', 'capacity', 'completion_date', 'summary', 'image_url', 'media_type', 'video_url', 'thumbnail_url', 'category', 'updated_at'],
            array_keys($english),
        );
        $this->assertSame('500 kWp rooftop plant', $english['title']);
        $this->assertSame('gazipur-rooftop', $english['slug']);
        $this->assertSame('Q3 2024', $english['completion_date']);
        $this->assertStringContainsString('gazipur.webp', $english['image_url']);

        $bangla = $this->api('projects', '?lang=bn')->json('data.0');
        $this->assertSame('৫০০ কিলোওয়াট ছাদ প্রকল্প', $bangla['title']);
        $this->assertSame('শিল্প ছাদ প্রকল্প', $bangla['project_type']);
        $this->assertSame('একটি পোশাক কারখানার ছাদ প্রকল্প।', $bangla['summary']);
        // No Bangla version of these was written: the English shows rather than a blank.
        $this->assertSame('Sunrise Textile', $bangla['client_name']);
        $this->assertSame('500 kWp', $bangla['capacity']);
        $this->assertSame('620W N-Type TOPCon panels (810 pcs)', $bangla['products_supplied']);
    }

    public function test_projects_are_listed_in_the_owners_order_without_what_is_switched_off_or_deleted(): void
    {
        StorefrontProject::query()->create(['title' => 'Second', 'slug' => 'second', 'sort_order' => 2]);
        StorefrontProject::query()->create(['title' => 'Hidden', 'slug' => 'hidden', 'sort_order' => 0, 'is_active' => false]);
        StorefrontProject::query()->create(['title' => 'First', 'slug' => 'first', 'sort_order' => 1]);
        StorefrontProject::query()->create(['title' => 'Deleted', 'slug' => 'deleted', 'sort_order' => 0])->delete();

        $this->assertSame(['First', 'Second'], array_column($this->api('projects')->json('data'), 'title'));
    }

    public function test_a_project_opens_by_its_slug_in_the_visitors_language(): void
    {
        StorefrontProject::query()->create([
            'title' => 'Factory supply',
            'slug' => 'factory-supply',
            'summary' => 'Panels and inverters.',
            'translations' => ['title' => ['bn' => 'কারখানায় সরবরাহ']],
        ]);

        $english = $this->api('projects/factory-supply')->assertOk()->json('data');
        $this->assertSame('Factory supply', $english['title']);
        $this->assertNull($english['image_url']);

        $bangla = $this->api('projects/factory-supply', '?lang=bn')->json('data');
        $this->assertSame('কারখানায় সরবরাহ', $bangla['title']);
        $this->assertSame('Panels and inverters.', $bangla['summary']);
    }

    public function test_a_project_that_is_off_deleted_unknown_or_another_companys_is_not_found(): void
    {
        StorefrontProject::query()->create(['title' => 'Off', 'slug' => 'off', 'is_active' => false]);
        StorefrontProject::query()->create(['title' => 'Gone', 'slug' => 'gone'])->delete();

        [$other] = $this->makeSite('Other Co', 'other-co');
        app(CompanyContext::class)->set($other);
        StorefrontProject::query()->create(['title' => 'Theirs', 'slug' => 'theirs']);
        app(CompanyContext::class)->set($this->company);

        foreach (['off', 'gone', 'missing', 'theirs'] as $slug) {
            $this->api('projects/'.$slug)->assertNotFound()->assertJson(['ok' => false, 'error' => 'project_not_found']);
        }
    }

    public function test_a_project_needs_the_company_key(): void
    {
        StorefrontProject::query()->create(['title' => 'Mine', 'slug' => 'mine']);

        $this->getJson('/api/v1/storefront/projects/mine')->assertUnauthorized();
    }

    public function test_two_companies_can_use_the_same_project_address(): void
    {
        StorefrontProject::query()->create(['title' => 'Mine', 'slug' => 'rooftop']);

        [$other, $otherToken] = $this->makeSite('Other Co', 'other-co');
        app(CompanyContext::class)->set($other);
        StorefrontProject::query()->create(['title' => 'Theirs', 'slug' => 'rooftop']);
        app(CompanyContext::class)->set($this->company);

        $this->assertSame('Mine', $this->api('projects/rooftop')->json('data.title'));
        $this->assertSame('Theirs', $this->api('projects/rooftop', '', $otherToken)->json('data.title'));
    }

    public function test_another_companys_content_never_shows(): void
    {
        StorefrontFaq::query()->create(['question' => 'Mine', 'answer' => 'a']);
        StorefrontStat::query()->create(['label' => 'My stat', 'value' => 1]);
        StorefrontPartner::query()->create(['name' => 'My partner']);
        StorefrontProject::query()->create(['title' => 'My project', 'slug' => 'mine']);

        [$other, $otherToken] = $this->makeSite('Other Co', 'other-co');
        app(CompanyContext::class)->set($other);
        StorefrontFaq::query()->create(['question' => 'Theirs', 'answer' => 'b']);
        StorefrontTestimonial::query()->create(['quote' => 'Theirs', 'author_name' => 'Them']);
        StorefrontCertification::query()->create(['name' => 'Their certificate']);
        StorefrontPartner::query()->create(['name' => 'Their partner']);
        StorefrontProject::query()->create(['title' => 'Their project', 'slug' => 'theirs']);
        app(CompanyContext::class)->set($this->company);

        $this->assertSame(['Mine'], array_column($this->api('faqs')->json('data'), 'question'));
        $this->assertSame(['My stat'], array_column($this->api('stats')->json('data'), 'label'));
        $this->assertSame(['My partner'], array_column($this->api('partners')->json('data'), 'name'));
        $this->assertSame(['My project'], array_column($this->api('projects')->json('data'), 'title'));
        $this->assertSame([], $this->api('testimonials')->json('data'));
        $this->assertSame([], $this->api('certifications')->json('data'));

        $this->assertSame(['Theirs'], array_column($this->api('faqs', '', $otherToken)->json('data'), 'question'));
        $this->assertSame(['Their partner'], array_column($this->api('partners', '', $otherToken)->json('data'), 'name'));
        $this->assertSame(['Their project'], array_column($this->api('projects', '', $otherToken)->json('data'), 'title'));
    }

    // ------------------------------------------------------------ helpers

    protected function api(string $list, string $query = '', ?string $token = null): TestResponse
    {
        $response = $this->getJson('/api/v1/storefront/'.$list.$query, ['Authorization' => 'Bearer '.($token ?? $this->apiToken)]);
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
