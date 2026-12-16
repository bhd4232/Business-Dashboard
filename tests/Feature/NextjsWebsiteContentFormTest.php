<?php

namespace Tests\Feature;

use App\Filament\Resources\StorefrontSettings\Pages\EditStorefrontSetting;
use App\Models\Company;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use App\Support\StorefrontApi\StorefrontWebsiteContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Storefront Settings → Website Content (Noor Solar move, step 2): the tab exists on the Next.js row only, every text
 * is written in English and Bangla on its own, and the lists and photos save.
 */
class NextjsWebsiteContentFormTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Noor Solar Energy',
            'slug' => 'noor-solar',
            'domain' => 'offer.noor.example.test',
            'domain_verified' => true,
            'invoice_prefix' => 'NSE',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ])->fresh();

        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        app(CompanyContext::class)->set($this->company);
    }

    public function test_the_tab_is_on_the_next_js_row_and_not_on_the_blade_row(): void
    {
        $nextjs = $this->nextjsSite();

        Livewire::test(EditStorefrontSetting::class, ['record' => $nextjs->getKey()])
            ->call('selectSection', 'nextjs_content')
            ->assertSet('activeSection', 'nextjs_content')
            ->assertSee(__('Company details'))
            ->assertSee(__('How it works'))
            ->assertSee(__('Business photos'))
            ->assertSee(__('Warranty and support statements'))
            // The last section of the tab: every section has its tab key (StorefrontSettingResource: $sectionKeys).
            ->assertSee(__('Guest-post portal'));

        $blade = StorefrontSetting::query()->create(['company_id' => $this->company->getKey(), 'site_type' => StorefrontSetting::SITE_BLADE]);

        Livewire::test(EditStorefrontSetting::class, ['record' => $blade->getKey()])
            ->call('selectSection', 'nextjs_content')
            ->assertSet('activeSection', 'publishing');
    }

    public function test_the_texts_are_saved_in_english_and_in_bangla_on_their_own(): void
    {
        $site = $this->nextjsSite();

        Livewire::test(EditStorefrontSetting::class, ['record' => $site->getKey()])
            ->call('selectSection', 'nextjs_content')
            ->fillForm([
                'tagline' => 'Direct importer and bulk B2B supplier',
                'contact_address' => 'House 38, Uttara, Dhaka',
                'about_headline' => 'Engineering-grade solar equipment',
                'about_body' => 'We import and supply solar equipment.',
                'closing_cta_headline' => 'Ready to order?',
                'warranty_claim_text' => 'Send the invoice and serial numbers.',
                'google_maps_url' => 'https://maps.app.goo.gl/map',
                'google_place_id' => 'ChIJy3hLBVfFVTcR',
                'translations' => [
                    'tagline' => ['bn' => 'সরাসরি আমদানিকারক'],
                    'about_headline' => ['bn' => 'ইঞ্জিনিয়ারিং-গ্রেড সোলার ইকুইপমেন্ট'],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $site->refresh();

        $this->assertSame('Direct importer and bulk B2B supplier', $site->tagline);
        $this->assertSame('সরাসরি আমদানিকারক', $site->translationFor('tagline', 'bn'));
        $this->assertSame('Engineering-grade solar equipment', $site->about_headline);
        $this->assertSame('ইঞ্জিনিয়ারিং-গ্রেড সোলার ইকুইপমেন্ট', $site->translationFor('about_headline', 'bn'));
        $this->assertNull($site->translationFor('about_body', 'bn'), 'a Bangla version nobody wrote stays empty');
        $this->assertSame('House 38, Uttara, Dhaka', $site->contact_address);
        $this->assertSame('https://maps.app.goo.gl/map', $site->google_maps_url);
        $this->assertSame('ChIJy3hLBVfFVTcR', $site->google_place_id);
        $this->assertSame('Send the invoice and serial numbers.', $site->warranty_claim_text);
    }

    public function test_phone_lines_and_process_steps_keep_a_bangla_text_inside_each_item(): void
    {
        $site = $this->nextjsSite();

        Livewire::test(EditStorefrontSetting::class, ['record' => $site->getKey()])
            ->call('selectSection', 'nextjs_content')
            ->set('data.contact_lines', [
                'a' => ['label' => 'Sales desk', 'phone' => '01728714614', 'whatsapp' => '', 'translations' => ['label' => ['bn' => 'সেলস ডেস্ক']]],
            ])
            ->set('data.process_steps', [
                'a' => ['title' => 'Request a quote', 'description' => 'Tell us what you need.', 'translations' => ['title' => ['bn' => 'কোটেশনের অনুরোধ করুন']]],
                'b' => ['title' => 'Confirm specifications', 'description' => ''],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $site->refresh();

        $this->assertSame('Sales desk', $site->contact_lines[0]['label']);
        $this->assertSame('সেলস ডেস্ক', $site->contact_lines[0]['translations']['label']['bn']);
        $this->assertSame(['Request a quote', 'Confirm specifications'], array_column($site->process_steps, 'title'));
        $this->assertSame('কোটেশনের অনুরোধ করুন', $site->process_steps[0]['translations']['title']['bn']);

        // What the website receives.
        $content = (new StorefrontWebsiteContent($site, $this->company))->content();
        $this->assertSame('Request a quote', $content['process']['steps'][0]['title']);
    }

    public function test_a_phone_line_needs_a_number_and_a_step_needs_a_title(): void
    {
        $site = $this->nextjsSite();

        Livewire::test(EditStorefrontSetting::class, ['record' => $site->getKey()])
            ->call('selectSection', 'nextjs_content')
            ->set('data.contact_lines', ['a' => ['label' => 'Sales desk', 'phone' => '']])
            ->set('data.process_steps', ['a' => ['title' => '', 'description' => 'No title']])
            ->call('save')
            ->assertHasFormErrors(['contact_lines.a.phone' => 'required', 'process_steps.a.title' => 'required']);

        $this->assertNull($site->fresh()->contact_lines);
    }

    public function test_a_link_that_is_not_a_web_address_is_refused(): void
    {
        $site = $this->nextjsSite();

        Livewire::test(EditStorefrontSetting::class, ['record' => $site->getKey()])
            ->call('selectSection', 'nextjs_content')
            ->fillForm(['google_review_url' => 'not a link'])
            ->call('save')
            ->assertHasFormErrors(['google_review_url']);
    }

    public function test_a_business_photo_is_stored_under_the_companys_own_public_folder(): void
    {
        Storage::fake('public');
        $site = $this->nextjsSite();

        Livewire::test(EditStorefrontSetting::class, ['record' => $site->getKey()])
            ->call('selectSection', 'nextjs_content')
            ->fillForm(['business_photos' => ['warehouse' => [UploadedFile::fake()->image('warehouse.jpg', 800, 600)]]])
            ->call('save')
            ->assertHasNoFormErrors();

        $path = $site->fresh()->business_photos['warehouse'] ?? null;

        $this->assertNotNull($path);
        $this->assertStringContainsString('storefront/photos', $path);
        $this->assertTrue(Storage::disk('public')->exists($path));
    }

    public function test_the_support_hours_have_a_bangla_version_on_the_next_js_row_only(): void
    {
        $site = $this->nextjsSite();

        Livewire::test(EditStorefrontSetting::class, ['record' => $site->getKey()])
            ->call('selectSection', 'publishing')
            ->fillForm([
                'contact_hours' => 'Sat - Thu: 9 AM - 7 PM',
                'translations' => ['contact_hours' => ['bn' => 'শনি - বৃহস্পতি: সকাল ৯টা - সন্ধ্যা ৭টা']],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $site->refresh();
        $this->assertSame('শনি - বৃহস্পতি: সকাল ৯টা - সন্ধ্যা ৭টা', $site->translationFor('contact_hours', 'bn'));
        $this->assertSame('শনি - বৃহস্পতি: সকাল ৯টা - সন্ধ্যা ৭টা', $site->translated('contact_hours', 'bn'));

        $blade = StorefrontSetting::query()->create(['company_id' => $this->company->getKey(), 'site_type' => StorefrontSetting::SITE_BLADE]);

        Livewire::test(EditStorefrontSetting::class, ['record' => $blade->getKey()])
            ->call('selectSection', 'publishing')
            ->assertFormFieldIsHidden('translations.contact_hours.bn')
            ->assertFormFieldIsVisible('contact_hours');
    }

    public function test_the_ai_icon_inside_a_process_step_fills_that_steps_bangla_title_on_click(): void
    {
        Http::fake(fn () => Http::response(['data' => ['translations' => [['translatedText' => 'কোটেশনের অনুরোধ করুন']]]]));
        $site = $this->nextjsSite(['translation_credentials' => ['api_key' => 'key-a']]);

        $page = Livewire::test(EditStorefrontSetting::class, ['record' => $site->getKey()])
            ->call('selectSection', 'nextjs_content')
            ->set('data.process_steps', ['a' => ['title' => 'Request a quote', 'description' => 'Tell us what you need.']])
            ->assertSet('data.process_steps.a.translations.title.bn', null);

        Http::assertNothingSent();

        $page->callFormComponentAction('process_steps.a.translations.title.bn', 'translateToBanglaTitle')
            ->assertSet('data.process_steps.a.translations.title.bn', 'কোটেশনের অনুরোধ করুন')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('কোটেশনের অনুরোধ করুন', $site->fresh()->process_steps[0]['translations']['title']['bn']);
    }

    /** @param  array<string, mixed>  $attributes */
    protected function nextjsSite(array $attributes = []): StorefrontSetting
    {
        return StorefrontSetting::query()->create($attributes + [
            'company_id' => $this->company->getKey(),
            'site_type' => StorefrontSetting::SITE_NEXTJS,
            'is_published' => true,
            'nextjs_site_enabled' => true,
            'nextjs_site_domain' => 'noor.example.test',
        ]);
    }
}
