<?php

namespace Tests\Feature;

use App\Filament\Resources\CompanyFaqs\CompanyFaqResource;
use App\Models\Company;
use App\Models\CompanyFaq;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyFaqsPilotTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->company = Company::query()->create([
            'name' => 'FAQ Pilot Co',
            'slug' => 'faq-pilot-co',
            'invoice_prefix' => 'FAQ',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->admin)->withSession(['current_company_id' => $this->company->getKey()]);
    }

    public function test_company_faqs_list_form_and_trash_use_the_compact_cards(): void
    {
        $faq = CompanyFaq::query()->create([
            'company_id' => $this->company->getKey(),
            'question' => 'How long does delivery take?',
            'answer' => 'Orders inside Dhaka arrive in 1–2 working days.',
            'keywords' => 'delivery, ডেলিভারি, কত দিন',
            'is_active' => true,
        ]);

        $this->get(CompanyFaqResource::getUrl('index'))
            ->assertOk()
            ->assertSee(__('FAQs'))
            ->assertSee('How long does delivery take?')
            ->assertSee('zz-list-page', false)
            ->assertSee('zz-faq-card', false)
            ->assertSee(__('New FAQ'));

        $this->get(CompanyFaqResource::getUrl('create'))
            ->assertOk()
            ->assertSee(__('New FAQ'))
            ->assertSee('zz-pv zz-pf-card', false)
            ->assertSee(__('Matching'));

        $this->get(CompanyFaqResource::getUrl('edit', ['record' => $faq]))
            ->assertOk()
            ->assertSee(__('Save changes'))
            ->assertSee('zz-pv zz-pf-card', false);

        $faq->delete();

        $this->get(CompanyFaqResource::getUrl('trash'))
            ->assertOk()
            ->assertSee('zz-list-page', false)
            ->assertSee('zz-faq-card', false)
            ->assertSee(__('Restore'));
    }
}
