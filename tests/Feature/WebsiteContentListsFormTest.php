<?php

namespace Tests\Feature;

use App\Filament\Clusters\Storefront;
use App\Filament\Resources\StorefrontCertifications\Pages\CreateStorefrontCertification;
use App\Filament\Resources\StorefrontCertifications\Pages\EditStorefrontCertification;
use App\Filament\Resources\StorefrontCertifications\StorefrontCertificationResource;
use App\Filament\Resources\StorefrontFaqs\Pages\CreateStorefrontFaq;
use App\Filament\Resources\StorefrontFaqs\Pages\EditStorefrontFaq;
use App\Filament\Resources\StorefrontFaqs\Pages\ListStorefrontFaqs;
use App\Filament\Resources\StorefrontFaqs\StorefrontFaqResource;
use App\Filament\Resources\StorefrontPartners\Pages\CreateStorefrontPartner;
use App\Filament\Resources\StorefrontPartners\StorefrontPartnerResource;
use App\Filament\Resources\StorefrontProjects\Pages\CreateStorefrontProject;
use App\Filament\Resources\StorefrontProjects\Pages\EditStorefrontProject;
use App\Filament\Resources\StorefrontProjects\Pages\ListStorefrontProjects;
use App\Filament\Resources\StorefrontProjects\StorefrontProjectResource;
use App\Filament\Resources\StorefrontStats\Pages\CreateStorefrontStat;
use App\Filament\Resources\StorefrontStats\Pages\EditStorefrontStat;
use App\Filament\Resources\StorefrontStats\StorefrontStatResource;
use App\Filament\Resources\StorefrontTestimonials\Pages\CreateStorefrontTestimonial;
use App\Filament\Resources\StorefrontTestimonials\Pages\EditStorefrontTestimonial;
use App\Filament\Resources\StorefrontTestimonials\StorefrontTestimonialResource;
use App\Jobs\DispatchWebsiteWebhookJob;
use App\Models\Company;
use App\Models\StorefrontCertification;
use App\Models\StorefrontFaq;
use App\Models\StorefrontPartner;
use App\Models\StorefrontProject;
use App\Models\StorefrontSetting;
use App\Models\StorefrontStat;
use App\Models\StorefrontTestimonial;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use Filament\Navigation\NavigationItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The screens of the website's content lists (Noor Solar move, steps 5a and 5b): projects, testimonials, FAQ,
 * statistics, certificates and partners. Each text is written in English and in Bangla on its own; who may open,
 * change and delete them is the same as for the other Site screens.
 */
class WebsiteContentListsFormTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Noor Solar Energy',
            'slug' => 'noor-solar',
            'domain' => 'noor.example.test',
            'domain_verified' => true,
            'invoice_prefix' => 'NSE',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ])->fresh();

        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->admin);
        app(CompanyContext::class)->set($this->company);
    }

    public function test_a_question_is_saved_with_its_bangla_version_and_belongs_to_the_company(): void
    {
        Livewire::test(CreateStorefrontFaq::class)
            ->assertSet('data.is_active', true)
            ->assertSet('data.sort_order', 0)
            ->fillForm([
                'question' => 'Do you give a warranty?',
                'answer' => 'Yes, on every panel.',
                'translations' => ['question' => ['bn' => 'আপনারা কি ওয়ারেন্টি দেন?'], 'answer' => ['bn' => 'হ্যাঁ, প্রতিটি প্যানেলে।']],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $faq = StorefrontFaq::query()->firstOrFail();

        $this->assertSame($this->company->getKey(), $faq->company_id);
        $this->assertSame('Do you give a warranty?', $faq->question);
        $this->assertSame('আপনারা কি ওয়ারেন্টি দেন?', $faq->translationFor('question', 'bn'));
        $this->assertSame('হ্যাঁ, প্রতিটি প্যানেলে।', $faq->translationFor('answer', 'bn'));
        $this->assertTrue($faq->is_active);
    }

    public function test_a_question_and_its_answer_are_both_required_and_a_bangla_version_is_not(): void
    {
        Livewire::test(CreateStorefrontFaq::class)
            ->fillForm(['question' => '', 'answer' => ''])
            ->call('create')
            ->assertHasFormErrors(['question' => 'required', 'answer' => 'required']);

        Livewire::test(CreateStorefrontFaq::class)
            ->fillForm(['question' => 'Why solar?', 'answer' => 'It saves money.'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertNull(StorefrontFaq::query()->firstOrFail()->translationFor('question', 'bn'));
    }

    public function test_the_ai_icon_fills_a_bangla_version_only_when_it_is_clicked(): void
    {
        Http::fake(fn () => Http::response(['data' => ['translations' => [['translatedText' => 'আপনারা কি ওয়ারেন্টি দেন?']]]]));
        StorefrontSetting::query()->create([
            'company_id' => $this->company->getKey(),
            'site_type' => StorefrontSetting::SITE_NEXTJS,
            'is_published' => true,
            'nextjs_site_enabled' => true,
            'nextjs_site_domain' => 'noor.example.test',
            'translation_credentials' => ['api_key' => 'key-a'],
        ]);

        $page = Livewire::test(CreateStorefrontFaq::class)
            ->fillForm(['question' => 'Do you give a warranty?', 'answer' => 'Yes.'])
            ->assertSet('data.translations.question.bn', null);

        Http::assertNothingSent();

        $page->callFormComponentAction('translations.question.bn', 'translateToBanglaQuestion')
            ->assertSet('data.translations.question.bn', 'আপনারা কি ওয়ারেন্টি দেন?')
            ->assertSet('data.translations.answer.bn', null);
    }

    public function test_a_testimonial_is_saved_with_its_photo_on_the_companys_public_disk(): void
    {
        Storage::fake('public');

        Livewire::test(CreateStorefrontTestimonial::class)
            ->fillForm([
                'quote' => 'The panels arrived on time.',
                'author_name' => 'Rahim Uddin',
                'author_role' => 'Project manager',
                'author_company' => 'Sunrise Textile',
                'photo' => [UploadedFile::fake()->image('rahim.jpg', 400, 400)],
                'translations' => ['quote' => ['bn' => 'প্যানেল সময়মতো পৌঁছেছে।'], 'author_name' => ['bn' => 'রহিম উদ্দিন']],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $row = StorefrontTestimonial::query()->firstOrFail();

        $this->assertSame('Rahim Uddin', $row->author_name);
        $this->assertSame('রহিম উদ্দিন', $row->translationFor('author_name', 'bn'));
        $this->assertStringContainsString('storefront/testimonials', $row->photo);
        $this->assertTrue(Storage::disk('public')->exists($row->photo));
    }

    public function test_a_testimonial_needs_a_quote_and_a_name(): void
    {
        Livewire::test(CreateStorefrontTestimonial::class)
            ->fillForm(['quote' => '', 'author_name' => ''])
            ->call('create')
            ->assertHasFormErrors(['quote' => 'required', 'author_name' => 'required']);

        $this->assertSame(0, StorefrontTestimonial::query()->count());
    }

    public function test_a_statistic_keeps_its_number_symbols_and_bangla_caption(): void
    {
        Livewire::test(CreateStorefrontStat::class)
            ->fillForm([
                'label' => 'Capacity supplied',
                'value' => '250',
                'suffix' => 'MW+',
                'translations' => ['label' => ['bn' => 'সরবরাহকৃত ক্ষমতা']],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $row = StorefrontStat::query()->firstOrFail();

        $this->assertSame('250.00', $row->value);
        $this->assertSame('MW+', $row->suffix);
        $this->assertSame('সরবরাহকৃত ক্ষমতা', $row->translationFor('label', 'bn'));
    }

    public function test_a_statistic_needs_a_caption_and_a_number_that_is_not_negative(): void
    {
        Livewire::test(CreateStorefrontStat::class)
            ->fillForm(['label' => '', 'value' => 'many'])
            ->call('create')
            ->assertHasFormErrors(['label' => 'required', 'value']);

        Livewire::test(CreateStorefrontStat::class)
            ->fillForm(['label' => 'Debt', 'value' => '-5'])
            ->call('create')
            ->assertHasFormErrors(['value']);

        $this->assertSame(0, StorefrontStat::query()->count());
    }

    public function test_a_certificate_is_saved_with_a_picture_and_a_bangla_issuer(): void
    {
        Storage::fake('public');

        Livewire::test(CreateStorefrontCertification::class)
            ->fillForm([
                'name' => 'IEC 61215',
                'issuer' => 'TUV Rheinland',
                'image' => [UploadedFile::fake()->image('iec.jpg', 800, 600)],
                'translations' => ['issuer' => ['bn' => 'টিইউভি রাইনল্যান্ড']],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $row = StorefrontCertification::query()->firstOrFail();

        $this->assertSame('টিইউভি রাইনল্যান্ড', $row->translationFor('issuer', 'bn'));
        $this->assertStringContainsString('storefront/certifications', $row->image);
        $this->assertTrue(Storage::disk('public')->exists($row->image));
    }

    public function test_a_partner_has_a_name_a_logo_and_a_web_link_but_no_bangla_field(): void
    {
        Storage::fake('public');

        $page = Livewire::test(CreateStorefrontPartner::class)
            ->assertDontSee(__('Translate all to Bangla'))
            ->fillForm([
                'name' => 'Jinko',
                'url' => 'https://www.jinkosolar.com',
                'logo' => [UploadedFile::fake()->image('jinko.png', 300, 100)],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $row = StorefrontPartner::query()->firstOrFail();

        $this->assertSame('Jinko', $row->name);
        $this->assertSame('https://www.jinkosolar.com', $row->url);
        $this->assertStringContainsString('storefront/partners', $row->logo);

        $page->assertOk();
    }

    public function test_a_partner_link_must_be_a_web_address(): void
    {
        Livewire::test(CreateStorefrontPartner::class)
            ->fillForm(['name' => 'Odd', 'url' => 'javascript:alert(1)'])
            ->call('create')
            ->assertHasFormErrors(['url']);

        $this->assertSame(0, StorefrontPartner::query()->count());
    }

    public function test_a_project_is_saved_with_its_bangla_version_its_photo_and_an_address_made_from_the_title(): void
    {
        Storage::fake('public');

        Livewire::test(CreateStorefrontProject::class)
            ->assertSet('data.is_active', true)
            ->fillForm(['title' => 'Gazipur Factory Rooftop'])
            ->assertSet('data.slug', 'gazipur-factory-rooftop')
            ->fillForm([
                'client_name' => 'Sunrise Textile',
                'location' => 'Gazipur, Bangladesh',
                'project_type' => 'Industrial rooftop',
                'capacity' => '500 kWp',
                'completion_date' => 'Q3 2024',
                'products_supplied' => '620W N-Type TOPCon panels (810 pcs)',
                'summary' => 'A rooftop plant for a garment factory.',
                'image' => [UploadedFile::fake()->image('plant.jpg', 1200, 800)],
                'translations' => ['title' => ['bn' => 'গাজীপুর কারখানার ছাদ'], 'project_type' => ['bn' => 'শিল্প ছাদ প্রকল্প']],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $row = StorefrontProject::query()->firstOrFail();

        $this->assertSame($this->company->getKey(), $row->company_id);
        $this->assertSame('gazipur-factory-rooftop', $row->slug);
        $this->assertSame('Q3 2024', $row->completion_date);
        $this->assertSame('গাজীপুর কারখানার ছাদ', $row->translationFor('title', 'bn'));
        $this->assertSame('শিল্প ছাদ প্রকল্প', $row->translationFor('project_type', 'bn'));
        $this->assertNull($row->translationFor('summary', 'bn'));
        $this->assertStringContainsString('storefront/projects', $row->image);
        $this->assertTrue(Storage::disk('public')->exists($row->image));
    }

    public function test_an_address_typed_by_hand_is_kept_when_the_title_is_filled_in(): void
    {
        Livewire::test(CreateStorefrontProject::class)
            ->fillForm(['slug' => 'my-own-address'])
            ->fillForm(['title' => 'Something else'])
            ->assertSet('data.slug', 'my-own-address');
    }

    public function test_a_project_needs_a_title_and_an_address_of_english_letters_numbers_and_hyphens(): void
    {
        Livewire::test(CreateStorefrontProject::class)
            ->fillForm(['title' => '', 'slug' => ''])
            ->call('create')
            ->assertHasFormErrors(['title' => 'required', 'slug' => 'required']);

        foreach (['has space', 'পাতা', 'a/b', 'a.b'] as $slug) {
            Livewire::test(CreateStorefrontProject::class)
                ->fillForm(['title' => 'Plant', 'slug' => $slug])
                ->call('create')
                ->assertHasFormErrors(['slug' => 'regex']);
        }

        $this->assertSame(0, StorefrontProject::query()->count());
    }

    public function test_a_project_address_is_used_once_per_company_and_a_project_in_trash_still_holds_it(): void
    {
        $first = StorefrontProject::query()->create(['title' => 'First', 'slug' => 'rooftop']);

        Livewire::test(CreateStorefrontProject::class)
            ->fillForm(['title' => 'Second', 'slug' => 'rooftop'])
            ->call('create')
            ->assertHasFormErrors(['slug' => 'unique']);

        $first->delete();

        Livewire::test(CreateStorefrontProject::class)
            ->fillForm(['title' => 'Second', 'slug' => 'rooftop'])
            ->call('create')
            ->assertHasFormErrors(['slug' => 'unique']);

        $this->assertSame(0, StorefrontProject::query()->count());
    }

    public function test_editing_a_project_keeps_its_own_address_and_its_bangla_version(): void
    {
        $row = StorefrontProject::query()->create([
            'title' => 'Old title',
            'slug' => 'old-title',
            'translations' => ['title' => ['bn' => 'পুরনো শিরোনাম']],
        ]);

        Livewire::test(EditStorefrontProject::class, ['record' => $row->getRouteKey()])
            ->assertSet('data.slug', 'old-title')
            ->assertSet('data.translations.title.bn', 'পুরনো শিরোনাম')
            ->fillForm(['summary' => 'Now with a summary.', 'is_active' => false, 'sort_order' => 3])
            ->call('save')
            ->assertHasNoFormErrors();

        $row->refresh();

        $this->assertSame('old-title', $row->slug);
        $this->assertSame('Now with a summary.', $row->summary);
        $this->assertFalse($row->is_active);
        $this->assertSame('পুরনো শিরোনাম', $row->translationFor('title', 'bn'));
    }

    public function test_an_address_with_capital_letters_is_saved_in_lower_case(): void
    {
        $row = StorefrontProject::query()->create(['title' => 'Plant', 'slug' => 'Gazipur_Plant']);

        $this->assertSame('gazipur-plant', $row->slug);
        $this->assertSame('project', StorefrontProject::normalizeSlug(''));
        $this->assertSame('plant-title', StorefrontProject::query()->create(['title' => 'Plant Title', 'slug' => ''])->slug);
    }

    public function test_the_ai_icon_translates_one_project_field_only_when_it_is_clicked(): void
    {
        Http::fake(fn () => Http::response(['data' => ['translations' => [['translatedText' => 'গাজীপুর ছাদ প্রকল্প']]]]));
        StorefrontSetting::query()->create([
            'company_id' => $this->company->getKey(),
            'site_type' => StorefrontSetting::SITE_NEXTJS,
            'is_published' => true,
            'nextjs_site_enabled' => true,
            'nextjs_site_domain' => 'noor.example.test',
            'translation_credentials' => ['api_key' => 'key-a'],
        ]);

        $page = Livewire::test(CreateStorefrontProject::class)
            ->fillForm(['title' => 'Gazipur rooftop plant', 'summary' => 'A rooftop plant.'])
            ->assertSet('data.translations.title.bn', null);

        Http::assertNothingSent();

        $page->callFormComponentAction('translations.title.bn', 'translateToBanglaTitle')
            ->assertSet('data.translations.title.bn', 'গাজীপুর ছাদ প্রকল্প')
            ->assertSet('data.translations.summary.bn', null);
    }

    public function test_the_project_list_page_opens_and_lists_the_projects(): void
    {
        StorefrontProject::query()->create(['title' => 'Gazipur rooftop plant', 'slug' => 'gazipur']);

        Livewire::test(ListStorefrontProjects::class)
            ->assertSuccessful()
            ->assertSee('Gazipur rooftop plant');
    }

    public function test_editing_a_record_keeps_its_bangla_version_and_changes_what_was_typed(): void
    {
        $faq = StorefrontFaq::query()->create([
            'question' => 'Old question',
            'answer' => 'Old answer',
            'translations' => ['question' => ['bn' => 'পুরনো প্রশ্ন']],
        ]);

        Livewire::test(EditStorefrontFaq::class, ['record' => $faq->getRouteKey()])
            ->assertSet('data.translations.question.bn', 'পুরনো প্রশ্ন')
            ->fillForm(['answer' => 'New answer', 'is_active' => false, 'sort_order' => 4])
            ->call('save')
            ->assertHasNoFormErrors();

        $faq->refresh();

        $this->assertSame('New answer', $faq->answer);
        $this->assertFalse($faq->is_active);
        $this->assertSame(4, $faq->sort_order);
        $this->assertSame('পুরনো প্রশ্ন', $faq->translationFor('question', 'bn'));
    }

    public function test_a_bangla_version_that_is_cleared_is_dropped_and_the_english_shows_again(): void
    {
        $row = StorefrontStat::query()->create([
            'label' => 'Projects', 'value' => 10,
            'translations' => ['label' => ['bn' => 'প্রকল্প']],
        ]);

        Livewire::test(EditStorefrontStat::class, ['record' => $row->getRouteKey()])
            ->fillForm(['translations' => ['label' => ['bn' => '']]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($row->fresh()->translationFor('label', 'bn'));
    }

    /** @return array<string, array{0: class-string, 1: class-string}> */
    public static function editPages(): array
    {
        return [
            'testimonial' => [EditStorefrontTestimonial::class, StorefrontTestimonial::class],
            'certificate' => [EditStorefrontCertification::class, StorefrontCertification::class],
            'project' => [EditStorefrontProject::class, StorefrontProject::class],
        ];
    }

    #[DataProvider('editPages')]
    public function test_the_delete_button_asks_for_the_name_and_the_record_goes_to_trash(string $page, string $model): void
    {
        [$row, $name] = match ($model) {
            StorefrontTestimonial::class => [StorefrontTestimonial::query()->create(['quote' => 'Great', 'author_name' => 'Rahim']), 'Rahim'],
            StorefrontProject::class => [StorefrontProject::query()->create(['title' => 'Gazipur plant', 'slug' => 'gazipur-plant']), 'Gazipur plant'],
            default => [StorefrontCertification::query()->create(['name' => 'IEC 61215']), 'IEC 61215'],
        };

        Livewire::test($page, ['record' => $row->getRouteKey()])
            ->callAction('delete', data: ['confirmation' => 'wrong name'])
            ->assertHasActionErrors(['confirmation']);

        $this->assertNotSoftDeleted($row);

        Livewire::test($page, ['record' => $row->getRouteKey()])
            ->callAction('delete', data: ['confirmation' => $name])
            ->assertHasNoActionErrors();

        $this->assertSoftDeleted($row);
        $this->assertSame(1, $model::query()->onlyTrashed()->count());
    }

    /** @return array<string, array{0: class-string}> */
    public static function resources(): array
    {
        return [
            'projects' => [StorefrontProjectResource::class],
            'testimonials' => [StorefrontTestimonialResource::class],
            'faq' => [StorefrontFaqResource::class],
            'statistics' => [StorefrontStatResource::class],
            'certificates' => [StorefrontCertificationResource::class],
            'partners' => [StorefrontPartnerResource::class],
        ];
    }

    #[DataProvider('resources')]
    public function test_a_settings_manager_edits_but_only_a_super_admin_deletes(string $resource): void
    {
        $this->actingAs(User::factory()->create(['role' => 'sales_staff', 'is_active' => true]));
        $this->assertFalse($resource::canViewAny(), 'staff without the settings permission see nothing');
        $this->assertFalse($resource::canCreate());

        UserRole::query()->create(['name' => 'Ops', 'slug' => 'ops_manager', 'permissions' => ['settings.manage'], 'is_active' => true]);
        $manager = User::factory()->create(['role' => 'ops_manager', 'is_active' => true]);
        $manager->companies()->attach($this->company, ['role' => 'ops_manager', 'is_default' => true]);

        $this->actingAs($manager);
        $this->assertTrue($resource::canViewAny());
        $this->assertTrue($resource::canCreate());
        $this->assertFalse($resource::canDeleteAny());
        $this->assertFalse($resource::canRestoreAny());
        $this->assertFalse($resource::canForceDeleteAny());

        $this->actingAs($this->admin);
        $this->assertTrue($resource::canDeleteAny());
        $this->assertTrue($resource::canRestoreAny());
    }

    #[DataProvider('resources')]
    public function test_the_screens_sit_under_one_website_content_group_of_the_site_menu(string $resource): void
    {
        $this->assertSame(Storefront::class, $resource::getCluster());
        $this->assertSame(__('Website Content'), $resource::clusterSubmenu());
        $this->assertTrue($resource::hasPage('trash'));
    }

    public function test_the_site_menu_has_one_website_content_row_followed_by_the_seven_screens(): void
    {
        $labels = array_map(
            fn (NavigationItem $item): string => $item->getLabel(),
            array_values(Storefront::getNavigationItems()[0]->getChildItems()),
        );

        $this->assertSame(1, count(array_keys($labels, __('Website Content'), true)), 'one group row, not one row per list');

        $row = array_search(__('Website Content'), $labels, true);

        $this->assertSame(
            [__('Blog posts'), __('Projects'), __('Testimonials'), __('FAQ'), __('Statistics'), __('Certificates'), __('Partners')],
            array_slice($labels, $row + 1, 7),
        );
    }

    public function test_the_faq_list_page_opens_and_lists_the_questions(): void
    {
        StorefrontFaq::query()->create(['question' => 'Do you deliver everywhere?', 'answer' => 'Yes.']);

        Livewire::test(ListStorefrontFaqs::class)
            ->assertSuccessful()
            ->assertSee('Do you deliver everywhere?');
    }

    public function test_saving_a_list_item_tells_the_website_to_refresh(): void
    {
        Queue::fake();
        StorefrontSetting::query()->create([
            'company_id' => $this->company->getKey(),
            'site_type' => StorefrontSetting::SITE_NEXTJS,
            'is_published' => true,
            'nextjs_site_enabled' => true,
            'website_api_credentials' => ['webhook_url' => 'https://site.example.test/api/erp/webhook', 'webhook_secret' => 'secret', 'is_enabled' => true],
        ]);
        Cache::flush();

        StorefrontFaq::query()->create(['question' => 'Q', 'answer' => 'A']);

        Queue::assertPushed(DispatchWebsiteWebhookJob::class, fn (DispatchWebsiteWebhookJob $job): bool => $job->event === 'storefront.updated');
    }
}
