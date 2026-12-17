<?php

namespace Tests\Feature;

use App\Jobs\DispatchWebsiteWebhookJob;
use App\Models\Company;
use App\Models\ImportRecord;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Services\Crm\AttentionQueueService;
use App\Services\NoorImport\ExportFile;
use App\Services\NoorImport\ImportReport;
use App\Services\NoorImport\NoorImportService;
use App\Support\StorefrontApi\StorefrontWebsiteContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Step 6c, second half: the website's own settings (`site_config` and the other keys of its settings table) into the
 * Next.js site row, from the export folder (tests/fixtures/noor-export). Only what is empty is filled.
 */
class NoorImportSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const PARTS = ['setting'];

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

    public function test_the_texts_come_in_with_their_bangla_versions(): void
    {
        $this->import(dryRun: false);

        $setting = $this->setting();
        $this->assertSame('Direct Importer & Bulk B2B Supplier', $setting->tagline);
        $this->assertSame('সরাসরি আমদানিকারক', $setting->translationFor('tagline', 'bn'));
        $this->assertSame('Solar panels, batteries and inverters.', $setting->meta_description);
        $this->assertSame('সোলার প্যানেল, ব্যাটারি ও ইনভার্টার।', $setting->translationFor('meta_description', 'bn'));
        $this->assertSame('House 38, Uttara, Dhaka', $setting->contact_address);
        $this->assertSame('হাউস ৩৮, উত্তরা, ঢাকা', $setting->translationFor('contact_address', 'bn'));
        $this->assertSame('Sat - Thu: 9:00 AM - 7:00 PM', $setting->contact_hours);
        $this->assertSame('Solar Equipment. Imported Direct.', $setting->hero_heading);
        $this->assertSame('সরাসরি আমদানিকৃত সোলার ইকুইপমেন্ট', $setting->translationFor('hero_heading', 'bn'));
        $this->assertSame('Request Wholesale Quote', $setting->hero_cta_label);
        $this->assertSame('কোটেশন নিন', $setting->translationFor('hero_cta_label', 'bn'));
        $this->assertSame('Order in four simple steps', $setting->process_headline);
        $this->assertSame('একটি সহজ প্রক্রিয়া।', $setting->translationFor('process_subheadline', 'bn'));
        $this->assertSame('Ready to order?', $setting->closing_cta_headline);
        $this->assertSame('আপনার প্রজেক্ট পাঠান।', $setting->translationFor('closing_cta_subheadline', 'bn'));
        $this->assertSame('Engineering-grade solar equipment', $setting->about_headline);
        $this->assertSame('আমরা প্যানেল সরবরাহ করি।', $setting->translationFor('about_body', 'bn'));
    }

    public function test_a_bangla_text_that_is_empty_in_the_old_site_adds_no_bangla_version(): void
    {
        $this->import(dryRun: false);

        $setting = $this->setting();
        $this->assertSame('N-Type modules and inverters.', $setting->hero_subheading);
        $this->assertNull($setting->translationFor('hero_subheading', 'bn'));
    }

    public function test_the_phone_the_e_mail_and_the_google_links_come_in_and_the_printed_forms_do_not(): void
    {
        $this->import(dryRun: false);

        $setting = $this->setting();
        $this->assertSame('+8801728714614', $setting->phone_number);
        $this->assertSame('8801728714614', $setting->whatsapp_number);
        $this->assertSame('info@example.test', $setting->contact_email);
        $this->assertSame('https://maps.app.goo.gl/C1SCTbvtE7grSYG39', $setting->google_business_profile_url);
        $this->assertSame('https://g.page/r/review', $setting->google_review_url);
        $this->assertSame('https://maps.app.goo.gl/C1SCTbvtE7grSYG39', $setting->google_maps_url);
        $this->assertSame('ChIJy3hLBVfFVTcRHlJy5jX9AFY', $setting->google_place_id);
    }

    public function test_a_text_longer_than_its_column_is_cut_and_said(): void
    {
        $report = $this->import(dryRun: false);

        $this->assertSame(60, mb_strlen((string) $this->setting()->hero_secondary_cta_label));
        $this->assertStringContainsString('hero_secondary_cta_label is longer than the field takes (60 characters)', implode("\n", $report->notes()['setting']));
        $this->assertSame('স্টক দেখুন', $this->setting()->translationFor('hero_secondary_cta_label', 'bn'));
    }

    public function test_the_steps_keep_their_bangla_and_a_step_without_a_title_is_dropped(): void
    {
        $this->import(dryRun: false);

        $steps = $this->setting()->process_steps;
        $this->assertCount(2, $steps);
        $this->assertSame('Request a quote', $steps[0]['title']);
        $this->assertSame('Tell us what you need.', $steps[0]['description']);
        $this->assertSame('কোটেশনের অনুরোধ', $steps[0]['translations']['title']['bn']);
        $this->assertSame('কী লাগবে জানান।', $steps[0]['translations']['description']['bn']);
        $this->assertSame('Receive your quotation', $steps[1]['title']);
        $this->assertArrayNotHasKey('translations', $steps[1]);
    }

    public function test_no_more_steps_come_in_than_the_website_shows_and_the_rest_is_said(): void
    {
        $max = StorefrontWebsiteContent::MAX_PROCESS_STEPS;
        $path = $this->export(function (array &$document) use ($max): void {
            foreach ($document['tables']['SiteSetting'] as &$row) {
                if ($row['key'] === 'site_config') {
                    $config = json_decode($row['value'], true);
                    $config['processSteps'] = array_map(fn (int $number): array => ['title' => 'Step '.$number], range(1, $max + 3));
                    $row['value'] = json_encode($config, JSON_UNESCAPED_UNICODE);
                }
            }
        });

        $report = $this->import(dryRun: false, path: $path);

        $this->assertCount($max, $this->setting()->process_steps);
        $this->assertSame('Step '.$max, $this->setting()->process_steps[$max - 1]['title']);
        $this->assertStringContainsString('the last 3 of the old site\'s steps were left out', implode("\n", $report->notes()['setting']));
    }

    public function test_the_photos_are_copied_by_slot_and_a_missing_one_is_listed(): void
    {
        $report = $this->import(dryRun: false);

        $photos = $this->setting()->business_photos;
        Storage::disk('public')->assertExists($photos['warehouse']);
        $this->assertSame('logistics-pic', Storage::disk('public')->get($photos['warehouse']));
        $this->assertSame('delivery-pic', Storage::disk('public')->get($photos['delivery']));
        $this->assertSame('https://cdn.example.org/team.webp', $photos['team'], 'a web address stays one');
        $this->assertArrayNotHasKey('product_inspection', $photos);
        $this->assertStringContainsString('/photos/about-inspection.webp', implode("\n", $report->notes()['setting']));
        $this->assertSame(['warehouse', 'delivery', 'team'], array_keys($photos));
    }

    public function test_the_social_links_come_in_with_x_for_twitter_and_a_bad_one_is_noted(): void
    {
        $report = $this->import(dryRun: false);

        $links = collect($this->setting()->social_links)->pluck('url', 'platform')->all();
        $this->assertSame(['facebook' => 'https://facebook.com/noorsolar', 'x' => 'https://x.com/noorsolar'], $links);
        $this->assertStringContainsString('The youtube link "not a link" is not a web address', implode("\n", $report->notes()['setting']));
    }

    public function test_the_visitor_review_switch_is_only_ever_turned_on(): void
    {
        $this->import(dryRun: false);
        $this->assertTrue((bool) $this->setting()->guest_reviews_enabled);

        $path = $this->export(function (array &$document): void {
            foreach ($document['tables']['SiteSetting'] as &$row) {
                if ($row['key'] === 'reviews.publicEnabled') {
                    $row['value'] = 'false';
                }
            }
        });
        $this->setting()->forceFill(['guest_reviews_enabled' => true])->save();
        $this->import(dryRun: false, path: $path);

        $this->assertTrue((bool) $this->setting()->guest_reviews_enabled, 'an old "false" changes nothing');
    }

    public function test_a_switch_staff_turned_off_after_the_import_stays_off_on_a_re_run(): void
    {
        $this->import(dryRun: false);
        $this->setting()->forceFill(['guest_reviews_enabled' => false])->save();

        $this->import(dryRun: false);

        $this->assertFalse((bool) $this->setting()->guest_reviews_enabled);
    }

    public function test_sold_out_products_stay_on_the_site_as_on_request_like_the_old_website(): void
    {
        $this->import(dryRun: false);
        $this->assertTrue((bool) $this->setting()->stock_out_on_request);

        $this->setting()->forceFill(['stock_out_on_request' => false])->save();
        $this->import(dryRun: false);

        $this->assertFalse((bool) $this->setting()->stock_out_on_request, 'staff who turned it off are not overruled');
    }

    public function test_an_old_false_leaves_the_switch_off(): void
    {
        $path = $this->export(function (array &$document): void {
            foreach ($document['tables']['SiteSetting'] as &$row) {
                if ($row['key'] === 'reviews.publicEnabled') {
                    $row['value'] = 'false';
                }
            }
        });

        $this->import(dryRun: false, path: $path);

        $this->assertFalse((bool) $this->setting()->guest_reviews_enabled);
    }

    // ------------------------------------------------- nothing is overwritten

    public function test_what_staff_already_wrote_is_never_overwritten_but_a_missing_bangla_is_added(): void
    {
        $setting = $this->setting();
        $setting->tagline = 'Staff tagline';
        $setting->phone_number = '01999999999';
        $setting->process_steps = [['title' => 'Staff step', 'description' => null]];
        $setting->business_photos = ['warehouse' => 'storefront/design/own.webp'];
        $setting->social_links = [['platform' => 'facebook', 'url' => 'https://facebook.com/own']];
        $setting->guest_reviews_enabled = false;
        $setting->setTranslation('about_body', 'bn', 'স্টাফের নিজের লেখা');
        $setting->save();

        $report = $this->import(dryRun: false);

        $setting = $this->setting();
        $this->assertSame('Staff tagline', $setting->tagline);
        $this->assertSame('সরাসরি আমদানিকারক', $setting->translationFor('tagline', 'bn'), 'the Bangla text is added next to the staff English one');
        $this->assertSame('01999999999', $setting->phone_number);
        $this->assertCount(1, $setting->process_steps);
        $this->assertSame('storefront/design/own.webp', $setting->business_photos['warehouse']);
        $this->assertSame('delivery-pic', Storage::disk('public')->get($setting->business_photos['delivery']), 'an empty slot is still filled');
        $this->assertSame('https://facebook.com/own', collect($setting->social_links)->firstWhere('platform', 'facebook')['url']);
        $this->assertNotNull(collect($setting->social_links)->firstWhere('platform', 'x'));

        $this->assertSame('স্টাফের নিজের লেখা', $setting->translationFor('about_body', 'bn'), 'a Bangla text staff wrote is kept too');
        $this->assertSame('We supply modules.', $setting->about_body, 'its English text was empty, so it is filled');

        $kept = collect($report->notes()['setting'])->first(fn (string $note): bool => str_starts_with($note, 'Already filled here'));
        $this->assertNotNull($kept);
        foreach (['tagline.en', 'phone_number', 'process_steps', 'business_photos.warehouse', 'social_links.facebook', 'about_body.bn'] as $part) {
            $this->assertStringContainsString($part, $kept);
        }
        $this->assertSame(6, $report->total('setting', ImportReport::EXISTING), 'the kept parts are counted as already here');
    }

    public function test_a_field_staff_cleared_on_purpose_is_not_filled_again_by_a_re_run(): void
    {
        $this->import(dryRun: false);
        $this->setting()->forceFill(['tagline' => null, 'contact_email' => null])->save();

        $report = $this->import(dryRun: false);

        $this->assertNull($this->setting()->tagline);
        $this->assertNull($this->setting()->contact_email);
        $this->assertSame(0, $report->total('setting', ImportReport::CREATED));
    }

    public function test_running_it_again_makes_no_change(): void
    {
        $first = $this->import(dryRun: false);
        $before = $this->setting()->only(['tagline', 'hero_heading', 'process_steps', 'business_photos', 'social_links', 'translations']);
        $files = Storage::disk('public')->allFiles();

        $second = $this->import(dryRun: false);

        $this->assertSame(0, $second->total('setting', ImportReport::CREATED));
        $this->assertSame($first->total('setting', ImportReport::CREATED), $second->total('setting', ImportReport::EXISTING));
        $this->assertSame($before, $this->setting()->only(['tagline', 'hero_heading', 'process_steps', 'business_photos', 'social_links', 'translations']));
        $this->assertSame($files, Storage::disk('public')->allFiles());
    }

    // -------------------------------------------------------------- the notes

    public function test_the_notes_name_what_is_not_imported_and_where_to_put_it(): void
    {
        $report = $this->import(dryRun: false);

        $notes = implode("\n", $report->notes()['setting']);
        $this->assertStringContainsString('Phone lines', $notes, 'the phone lines were in the old code');
        $this->assertStringContainsString('The old reply target for a quotation was 4 hours', $notes);
        $this->assertStringContainsString('Affiliate keys are dropped', $notes);
        $this->assertStringContainsString('affiliate.commissionPercent', $notes);
        $this->assertStringContainsString('Other keys of the old settings table', $notes);
        $this->assertStringContainsString('something.else', $notes);
        $this->assertStringContainsString('futureFlag', $notes);
        foreach (['faq', 'companyName', 'phoneDisplay'] as $quiet) {
            $this->assertStringNotContainsString($quiet.',', $notes.',', 'a key that needs no import is not listed as unknown');
        }
    }

    public function test_the_phone_lines_note_is_left_out_when_the_erp_has_them(): void
    {
        $this->setting()->forceFill(['contact_lines' => [['label' => 'Sales desk', 'phone' => '01700000000']]])->save();

        $report = $this->import(dryRun: false);

        $this->assertStringNotContainsString('Phone lines', implode("\n", $report->notes()['setting']));
    }

    public function test_the_reply_target_of_the_erp_is_not_changed(): void
    {
        $before = app(AttentionQueueService::class)->responseTargetMinutes($this->company);

        $this->import(dryRun: false);

        $this->assertSame($before, app(AttentionQueueService::class)->responseTargetMinutes($this->company));
    }

    // --------------------------------------------------- what is not there

    public function test_a_company_without_a_nextjs_row_gets_a_note_and_nothing_is_created(): void
    {
        StorefrontSetting::query()->withoutGlobalScopes()->where('company_id', $this->company->getKey())->delete();

        $report = $this->import(dryRun: false);

        $this->assertSame(0, StorefrontSetting::query()->withoutGlobalScopes()->where('company_id', $this->company->getKey())->count());
        $this->assertStringContainsString('has no Next.js site row yet', implode("\n", $report->notes()['setting']));
        $this->assertSame([], $report->counts()['setting'] ?? []);
    }

    public function test_a_site_config_that_cannot_be_read_is_said_and_the_other_keys_still_count(): void
    {
        $path = $this->export(function (array &$document): void {
            $document['tables']['SiteSetting'][0]['value'] = '{"companyName": "cut off';
        });

        $report = $this->import(dryRun: false, path: $path);

        $this->assertNull($this->setting()->tagline);
        $this->assertStringContainsString('could not be read', implode("\n", $report->notes()['setting']));
        $this->assertTrue((bool) $this->setting()->guest_reviews_enabled);
    }

    public function test_an_export_without_settings_rows_does_nothing(): void
    {
        $path = $this->export(function (array &$document): void {
            $document['tables']['SiteSetting'] = [];
        });

        $report = $this->import(dryRun: false, path: $path);

        $this->assertSame([], $report->counts()['setting'] ?? []);
        $this->assertArrayNotHasKey('setting', $report->notes(), 'nothing to say when the export holds no settings');
        $this->assertNull($this->setting()->tagline);
    }

    public function test_a_save_that_fails_is_reported_and_leaves_nothing_half_written(): void
    {
        Event::listen('eloquent.saving: '.StorefrontSetting::class, function (): void {
            throw new \RuntimeException('disk is full');
        });

        $report = $this->import(dryRun: false);

        $this->assertSame(1, $report->total('setting', ImportReport::FAILED));
        $this->assertTrue($report->hasFailures());
        $this->assertStringContainsString('The settings were not imported: disk is full', implode("\n", $report->notes()['setting']));
        $this->assertSame(0, ImportRecord::query()->where('entity', 'setting')->count());
        $this->assertSame(0, $report->total('setting', ImportReport::CREATED));
    }

    // ----------------------------------------------- dry run and companies

    public function test_a_dry_run_writes_nothing_and_gives_the_numbers_of_the_real_run(): void
    {
        $dry = $this->import(dryRun: true);

        $this->assertNull($this->setting()->tagline);
        $this->assertNull($this->setting()->business_photos);
        $this->assertSame(0, ImportRecord::query()->where('entity', 'setting')->count());
        $this->assertSame([], Storage::disk('public')->allFiles());

        $real = $this->import(dryRun: false);

        $this->assertSame($dry->counts(), $real->counts());
        $this->assertSame($dry->filesCopied(), $real->filesCopied());
        $this->assertSame($dry->notes(), $real->notes());
    }

    public function test_the_real_run_tells_the_website_once_and_a_dry_run_never(): void
    {
        Queue::fake();
        $this->webhookOn();

        $this->import(dryRun: true);
        Queue::assertNotPushed(DispatchWebsiteWebhookJob::class);

        $this->import(dryRun: false);
        Queue::assertPushed(DispatchWebsiteWebhookJob::class, 1);
    }

    public function test_each_company_fills_its_own_row_only(): void
    {
        $other = $this->makeCompany('Retail Co', 'retail-co');

        $this->import(dryRun: false);
        $this->assertNull(StorefrontSetting::nextjsFor($other->getKey())->tagline);

        $this->import(dryRun: false, company: $other);

        $this->assertSame('Direct Importer & Bulk B2B Supplier', StorefrontSetting::nextjsFor($other->getKey())->tagline);
        $this->assertSame('Direct Importer & Bulk B2B Supplier', StorefrontSetting::nextjsFor($this->company->getKey())->tagline);
        $this->assertNotSame(
            StorefrontSetting::nextjsFor($other->getKey())->business_photos['warehouse'],
            StorefrontSetting::nextjsFor($this->company->getKey())->business_photos['warehouse'],
            'each company has its own copy of the picture',
        );
    }

    public function test_the_command_imports_the_settings(): void
    {
        $folder = $this->exportFolder();

        $this->artisan('noorsolar:import', ['path' => $folder, '--company' => 'noor-solar', '--only' => self::PARTS, '--apply' => true])
            ->expectsOutputToContain('setting')
            ->assertSuccessful();

        $this->assertSame('Direct Importer & Bulk B2B Supplier', $this->setting()->tagline);
    }

    // ---------------------------------------------------------------- helpers

    protected function setting(): StorefrontSetting
    {
        return StorefrontSetting::nextjsFor($this->company->getKey());
    }

    protected function import(bool $dryRun, ?string $path = null, ?Company $company = null): ImportReport
    {
        $report = app(NoorImportService::class)->run($company ?? $this->company, ExportFile::open($path ?? $this->fixture()), $dryRun, [], self::PARTS);
        app(CompanyContext::class)->set($company ?? $this->company);

        return $report;
    }

    protected function fixture(): string
    {
        return base_path('tests/fixtures/noor-export');
    }

    protected function exportFolder(): string
    {
        $folder = sys_get_temp_dir().'/noor-settings-test-'.uniqid();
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

    protected function webhookOn(): void
    {
        $setting = $this->setting();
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
