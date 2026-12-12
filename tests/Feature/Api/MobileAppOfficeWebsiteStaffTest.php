<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\FormLead;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\MobileAppToken;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StorefrontBlogComment;
use App\Models\StorefrontBlogPost;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Website-admin move, step 3 part 1: the website staff's daily work on the app (/api/v1/app/office/websites/...). */
class MobileAppOfficeWebsiteStaffTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        $this->company = $this->company('Noor');
    }

    public function test_website_sales_lists_leads_with_the_webs_filters(): void
    {
        $fresh = $this->lead(['name' => 'Fresh', 'status' => 'new']);
        $this->lead(['name' => 'Reached', 'status' => 'contacted', 'last_contacted_at' => now()->subDay()]);
        $this->lead(['name' => 'Due', 'status' => 'contacted', 'last_contacted_at' => now()->subDay(), 'next_follow_up_at' => now()->subHour()]);
        $token = $this->tokenFor($this->staffOf($this->company, 'website_sales'));

        $this->getJson('/api/v1/app/office/websites/leads', $this->bearer($token))
            ->assertOk()
            ->assertJsonCount(3, 'items')
            ->assertJsonPath('items.0.company_id', $this->company->id);

        $this->getJson('/api/v1/app/office/websites/leads?filter=not_contacted', $this->bearer($token))
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $fresh->id);

        $this->getJson('/api/v1/app/office/websites/leads?filter=follow_up_due', $this->bearer($token))
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.name', 'Due')
            ->assertJsonPath('items.0.follow_up_due', true);
    }

    public function test_logging_a_reached_call_with_a_follow_up_goes_through_the_outreach_rules(): void
    {
        $lead = $this->lead(['status' => 'new', 'contact_attempts' => 2]);
        $user = $this->staffOf($this->company, 'website_sales');
        $url = '/api/v1/app/office/websites/leads/'.$this->company->id.'/'.$lead->id;

        $this->postJson($url.'/contact', ['channel' => 'call', 'outcome' => 'reached', 'note' => 'Wants 20 panels', 'follow_up_at' => now()->addDays(3)->toDateString()], $this->bearer($this->tokenFor($user)))
            ->assertOk()
            ->assertJsonPath('lead.status', 'contacted')
            ->assertJsonPath('lead.contact_attempts', 0);

        $lead->refresh();
        $this->assertSame($user->id, (int) $lead->last_contacted_by);
        $this->assertSame(now()->addDays(3)->toDateString(), $lead->next_follow_up_at->toDateString());
        $this->assertTrue(LeadActivity::query()->where('lead_id', $lead->id)->where('type', 'call')->where('outcome', 'reached')->exists());

        $this->getJson($url, $this->bearer($this->tokenFor($user)))
            ->assertOk()
            ->assertJsonPath('lead.can_manage', true)
            ->assertJsonPath('lead.activities.0.by', $user->name);

        $this->postJson($url.'/follow-up', ['follow_up_at' => null], $this->bearer($this->tokenFor($user)))
            ->assertOk()
            ->assertJsonPath('lead.next_follow_up_at', null);

        $this->postJson($url.'/status', ['status' => 'won'], $this->bearer($this->tokenFor($user)))
            ->assertOk()
            ->assertJsonPath('lead.status', 'won');

        $this->postJson($url.'/contact', ['channel' => 'fax', 'outcome' => 'reached'], $this->bearer($this->tokenFor($user)))
            ->assertStatus(422);
    }

    public function test_someone_without_crm_rights_cannot_open_or_change_leads(): void
    {
        $lead = $this->lead();
        $token = $this->tokenFor($this->staffOf($this->company, 'blog_writer'));

        $this->getJson('/api/v1/app/office/websites/leads', $this->bearer($token))->assertStatus(403);
        $this->postJson('/api/v1/app/office/websites/leads/'.$this->company->id.'/'.$lead->id.'/status', ['status' => 'won'], $this->bearer($token))->assertStatus(403);
        $this->assertSame('new', $lead->fresh()->status);
    }

    public function test_another_companys_lead_is_not_found(): void
    {
        $other = $this->company('Other');
        $lead = $this->lead([], $other);
        $token = $this->tokenFor($this->staffOf($this->company, 'website_sales'));

        $this->getJson('/api/v1/app/office/websites/leads/'.$other->id.'/'.$lead->id, $this->bearer($token))->assertStatus(404);
        // Its id under this company's address: the company scope hides it.
        $this->getJson('/api/v1/app/office/websites/leads/'.$this->company->id.'/'.$lead->id, $this->bearer($token))->assertStatus(404);
    }

    public function test_unfinished_forms_are_listed_set_and_converted(): void
    {
        $form = $this->form(['name' => 'Karim', 'phone' => '01711111111']);
        $this->form(['capture_key' => 'typing', 'status' => FormLead::STATUS_CAPTURED]);
        $user = $this->staffOf($this->company, 'website_sales');
        $token = $this->tokenFor($user);

        $this->getJson('/api/v1/app/office/websites/forms', $this->bearer($token))
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.name', 'Karim')
            ->assertJsonPath('items.0.can_convert', true);

        $this->postJson('/api/v1/app/office/websites/forms/'.$this->company->id.'/'.$form->id.'/status', ['status' => 'contacted', 'note' => 'Called'], $this->bearer($token))
            ->assertOk();
        $this->assertSame($user->id, (int) $form->fresh()->contacted_by);
        $this->assertSame('Called', $form->fresh()->note);

        $leadId = $this->postJson('/api/v1/app/office/websites/forms/'.$this->company->id.'/'.$form->id.'/convert', [], $this->bearer($token))
            ->assertOk()
            ->json('lead_id');

        $this->assertSame($leadId, (int) $form->fresh()->lead_id);
        $this->assertSame('Karim', app(CompanyContext::class)->within($this->company, fn () => Lead::query()->findOrFail($leadId))->name);

        $this->postJson('/api/v1/app/office/websites/forms/'.$this->company->id.'/'.$form->id.'/convert', [], $this->bearer($token))
            ->assertStatus(422);
        $this->postJson('/api/v1/app/office/websites/forms/'.$this->company->id.'/'.$form->id.'/status', ['status' => 'captured'], $this->bearer($token))
            ->assertStatus(422);
    }

    public function test_the_stock_desk_records_a_sale_and_refuses_what_the_role_may_not_do(): void
    {
        $product = $this->product(10);
        $token = $this->tokenFor($this->staffOf($this->company, 'website_sales'));

        $this->postJson('/api/v1/app/office/websites/stock/'.$this->company->id, ['product_id' => $product->id, 'kind' => 'sale', 'quantity' => 3, 'unit_price' => 15000, 'customer_name' => 'Rahim'], $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('stock', 7);

        $this->assertSame('Rahim', $this->inCompany(fn () => StockMovement::query()->where('type', 'sale')->sole())->customer_name);

        // Website sales may sell and take returns, not receive goods.
        $this->postJson('/api/v1/app/office/websites/stock/'.$this->company->id, ['product_id' => $product->id, 'kind' => 'in', 'quantity' => 5], $this->bearer($token))
            ->assertStatus(422);
        // Never below 0.
        $this->postJson('/api/v1/app/office/websites/stock/'.$this->company->id, ['product_id' => $product->id, 'kind' => 'sale', 'quantity' => 50], $this->bearer($token))
            ->assertStatus(422);
        $this->assertSame(7, (int) $this->inCompany(fn () => $product->fresh())->stock);

        $this->getJson('/api/v1/app/office/websites/stock', $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('companies.0.summary.today.units', 3)
            ->assertJsonPath('companies.0.ledger.0.type', 'sale')
            ->assertJsonPath('companies.0.can_record', ['sale', 'return']);
    }

    public function test_blog_comments_are_moderated_by_a_settings_manager_only(): void
    {
        $comment = $this->comment();
        $owner = $this->tokenFor($this->staffOf($this->company, 'super_admin'));
        $sales = $this->tokenFor($this->staffOf($this->company, 'website_sales'));

        $this->getJson('/api/v1/app/office/websites/comments', $this->bearer($sales))->assertStatus(403);
        $this->postJson('/api/v1/app/office/websites/comments/'.$this->company->id.'/'.$comment->id.'/status', ['status' => 'hidden'], $this->bearer($sales))->assertStatus(403);

        $this->getJson('/api/v1/app/office/websites/comments', $this->bearer($owner))
            ->assertOk()
            ->assertJsonPath('items.0.author_name', 'Karim')
            ->assertJsonPath('items.0.post_title', 'Solar safety');

        $this->postJson('/api/v1/app/office/websites/comments/'.$this->company->id.'/'.$comment->id.'/status', ['status' => 'hidden'], $this->bearer($owner))->assertOk();
        $this->assertSame(StorefrontBlogComment::STATUS_HIDDEN, $comment->fresh()->status);
    }

    // ---------------------------------------------------------------- helpers

    private function inCompany(callable $read): mixed
    {
        return app(CompanyContext::class)->within($this->company, $read);
    }

    private function lead(array $attributes = [], ?Company $company = null): Lead
    {
        $company ??= $this->company;

        return app(CompanyContext::class)->within($company, fn (): Lead => Lead::query()->create($attributes + [
            'company_id' => $company->id, 'name' => 'Buyer', 'phone' => '01700000001', 'source' => 'website', 'status' => 'new',
        ]));
    }

    private function form(array $attributes = []): FormLead
    {
        return app(CompanyContext::class)->within($this->company, fn (): FormLead => FormLead::query()->create($attributes + [
            'company_id' => $this->company->id, 'capture_key' => 'tab-'.uniqid(), 'form_id' => 'quote', 'status' => FormLead::STATUS_ABANDONED,
        ]));
    }

    private function product(int $stock): Product
    {
        return app(CompanyContext::class)->within($this->company, function () use ($stock): Product {
            $product = Product::query()->create(['company_id' => $this->company->id, 'name' => 'Jinko 620W', 'sku' => 'JK-'.uniqid(), 'price' => 15000, 'is_active' => true]);
            StockMovement::query()->create(['product_id' => $product->id, 'type' => 'opening', 'quantity' => $stock]);

            return $product->fresh();
        });
    }

    private function comment(): StorefrontBlogComment
    {
        return app(CompanyContext::class)->within($this->company, function (): StorefrontBlogComment {
            $post = StorefrontBlogPost::query()->create(['company_id' => $this->company->id, 'title' => 'Solar safety', 'slug' => 'solar-safety', 'content' => 'Text', 'is_active' => true]);

            return StorefrontBlogComment::query()->create(['company_id' => $this->company->id, 'storefront_blog_post_id' => $post->id, 'author_name' => 'Karim', 'content' => 'Useful', 'status' => 'approved']);
        });
    }

    private function company(string $name): Company
    {
        return Company::query()->create(['name' => $name, 'slug' => strtolower($name).'-'.uniqid(), 'currency' => 'BDT', 'is_active' => true]);
    }

    private function staffOf(Company $company, string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->sync([$company->id => ['role' => $role, 'is_default' => true]]);

        return $user;
    }

    private function tokenFor(User $user): string
    {
        [, $plain] = MobileAppToken::issue($user, 'Test', '127.0.0.1');

        return $plain;
    }

    /** @return array<string, string> */
    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }
}
