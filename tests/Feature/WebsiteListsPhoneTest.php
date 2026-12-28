<?php

namespace Tests\Feature;

use App\Filament\Resources\StorefrontBlogComments\Pages\ListStorefrontBlogComments;
use App\Filament\Resources\StorefrontBlogPosts\Pages\ListStorefrontBlogPosts;
use App\Filament\Resources\StorefrontBlogSubscribers\Pages\ListStorefrontBlogSubscribers;
use App\Filament\Resources\StorefrontCartRecords\Pages\ListStorefrontCartRecords;
use App\Filament\Resources\StorefrontCaseStudies\Pages\ListStorefrontCaseStudies;
use App\Filament\Resources\StorefrontCertifications\Pages\ListStorefrontCertifications;
use App\Filament\Resources\StorefrontCheckoutAttempts\Pages\ListStorefrontCheckoutAttempts;
use App\Filament\Resources\StorefrontComplaints\Pages\ListStorefrontComplaints;
use App\Filament\Resources\StorefrontFaqs\Pages\ListStorefrontFaqs;
use App\Filament\Resources\StorefrontPartners\Pages\ListStorefrontPartners;
use App\Filament\Resources\StorefrontPayments\Pages\ListStorefrontPayments;
use App\Filament\Resources\StorefrontPortalRequests\Pages\ListStorefrontPortalRequests;
use App\Filament\Resources\StorefrontProjects\Pages\ListStorefrontProjects;
use App\Filament\Resources\StorefrontRedirects\Pages\ListStorefrontRedirects;
use App\Filament\Resources\StorefrontStats\Pages\ListStorefrontStats;
use App\Filament\Resources\StorefrontTeamMembers\Pages\ListStorefrontTeamMembers;
use App\Filament\Resources\StorefrontTestimonials\Pages\ListStorefrontTestimonials;
use App\Livewire\MetaEventLogTable;
use App\Models\Company;
use App\Models\StorefrontBlogComment;
use App\Models\StorefrontBlogPost;
use App\Models\StorefrontBlogSubscriber;
use App\Models\StorefrontCartRecord;
use App\Models\StorefrontCaseStudy;
use App\Models\StorefrontCertification;
use App\Models\StorefrontCheckoutAttempt;
use App\Models\StorefrontComplaint;
use App\Models\StorefrontFaq;
use App\Models\StorefrontMetaEvent;
use App\Models\StorefrontPartner;
use App\Models\StorefrontPayment;
use App\Models\StorefrontPortalRequest;
use App\Models\StorefrontProject;
use App\Models\StorefrontRedirect;
use App\Models\StorefrontStat;
use App\Models\StorefrontTeamMember;
use App\Models\StorefrontTestimonial;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/** The website section's lists are cards on a phone, in the admin's language. */
class WebsiteListsPhoneTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-07-29 10:00:00');
        $this->company = Company::query()->create(['name' => 'Web Co', 'slug' => 'web-co', 'invoice_prefix' => 'WEB', 'currency' => 'BDT', 'timezone' => 'UTC', 'is_active' => true]);
        app(CompanyContext::class)->set($this->company);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function make(string $model, array $data): void
    {
        $record = new $model;
        $record->forceFill(['company_id' => $this->company->id] + $data)->save();
    }

    public function test_every_plain_content_list_draws_a_card(): void
    {
        $this->make(StorefrontBlogPost::class, ['slug' => 'post', 'title' => 'Panel care', 'content' => '<p>x</p>', 'is_published' => true, 'published_at' => now()]);
        $this->make(StorefrontProject::class, ['slug' => 'project', 'title' => 'Mosque solar', 'location' => 'Sylhet']);
        $this->make(StorefrontTestimonial::class, ['author_name' => 'Rahim', 'quote' => 'Good service.', 'rating' => 5]);
        $this->make(StorefrontFaq::class, ['question' => 'How long?', 'answer' => 'One year.']);
        $this->make(StorefrontStat::class, ['label' => 'Buyers', 'value' => 1200]);
        $this->make(StorefrontCertification::class, ['name' => 'ISO 9001']);
        $this->make(StorefrontPartner::class, ['name' => 'SunTech']);
        $this->make(StorefrontTeamMember::class, ['name' => 'Karim', 'role' => 'Managing director']);
        $this->make(StorefrontCaseStudy::class, ['slug' => 'story', 'name' => 'Salam']);
        $this->make(StorefrontBlogSubscriber::class, ['email' => 'reader@example.test']);
        $this->make(StorefrontRedirect::class, ['source' => '/old', 'destination' => '/new']);
        $this->make(StorefrontBlogComment::class, ['storefront_blog_post_id' => StorefrontBlogPost::query()->value('id'), 'author_name' => 'Nasir', 'content' => 'Useful.', 'status' => 'approved']);
        app()->setLocale('bn');

        foreach ([
            ListStorefrontBlogPosts::class => ['Panel care', '২৯ জুলাই ২০২৬'],
            ListStorefrontProjects::class => ['Mosque solar', 'Sylhet'],
            ListStorefrontTestimonials::class => ['Rahim', '★ ৫'],
            ListStorefrontFaqs::class => ['How long?', 'সাধারণ জিজ্ঞাসা'],
            ListStorefrontStats::class => ['Buyers', '১,২০০'],
            ListStorefrontCertifications::class => ['ISO 9001'],
            ListStorefrontPartners::class => ['SunTech'],
            ListStorefrontTeamMembers::class => ['Karim', 'Managing director'],
            ListStorefrontCaseStudies::class => ['Salam'],
            ListStorefrontBlogSubscribers::class => ['reader@example.test', '২৯ জুলাই ২০২৬'],
            ListStorefrontRedirects::class => ['/old', '→ /new'],
            ListStorefrontBlogComments::class => ['Nasir', 'Useful.'],
        ] as $page => $texts) {
            $list = Livewire::test($page)->assertSeeHtml('zz-rcard');

            foreach ($texts as $text) {
                $list->assertSee($text);
            }
        }
    }

    public function test_a_number_in_a_linked_card_is_not_a_second_link(): void
    {
        $this->make(StorefrontPortalRequest::class, ['service' => 'guest_post', 'name' => 'Guest writer', 'email' => 'guest@example.test', 'phone' => '01788888888', 'site_url' => 'https://example.test', 'message' => 'x']);
        $this->make(StorefrontCartRecord::class, ['session_id' => 'abc', 'customer_name' => 'Nasrin', 'phone' => '01511000004', 'items' => [['quantity' => 3]], 'subtotal' => 4500, 'status' => 'cart_active']);
        app()->setLocale('bn');

        foreach ([ListStorefrontPortalRequests::class => '01788888888', ListStorefrontCartRecords::class => '01511000004'] as $page => $phone) {
            Livewire::test($page)
                ->assertSee($phone)
                ->assertSeeHtml('class="zz-rcard-call"')
                ->assertDontSeeHtml('href="tel:');
        }

        Livewire::test(ListStorefrontCartRecords::class)
            ->assertSee('৩টি প্রোডাক্ট')
            ->assertSee('৳ ৪,৫০০');
    }

    public function test_stored_codes_read_as_words(): void
    {
        $this->make(StorefrontCheckoutAttempt::class, ['phone_mask' => '017******77', 'policy_mode' => 'block', 'outcome' => 'blocked', 'cart_total' => 2500, 'payment_method' => 'cod', 'violations' => []]);
        $this->make(StorefrontPayment::class, ['gateway' => 'zinipay', 'invoice_id' => 'INV-1', 'amount' => 500, 'status' => 'pending', 'purpose' => StorefrontPayment::PURPOSE_CHECKOUT_ADVANCE, 'checkout_data' => ['name' => 'Mahmud', 'phone' => '01611000005']]);
        $this->make(StorefrontComplaint::class, ['complaint_number' => 'CMP-1', 'order_reference' => 'INV-1001', 'issue_type' => 'damaged', 'details' => 'Broken.', 'customer_name' => 'Jasim', 'phone' => '01799999999']);
        $this->make(StorefrontMetaEvent::class, ['event_id' => 'ev-1', 'event_name' => 'Purchase', 'status' => 'failed']);
        app()->setLocale('bn');

        Livewire::test(ListStorefrontCheckoutAttempts::class)
            ->assertSee('আটকানো')
            ->assertSee('ক্যাশ অন ডেলিভারি')
            ->assertSee('৳ ২,৫০০');

        Livewire::test(ListStorefrontPayments::class)
            ->assertSee('Mahmud · 01611000005')
            ->assertSee('৳ ৫০০');

        Livewire::test(ListStorefrontComplaints::class)
            ->assertSee('২৯ জুলাই ২০২৬')
            ->assertSee(__('Telegram: :status', ['status' => __('Pending')]));

        Livewire::test(MetaEventLogTable::class)
            ->assertSeeHtml('zz-card-list-page')
            ->assertSee('Purchase')
            ->assertSee('ব্যর্থ');
    }
}
