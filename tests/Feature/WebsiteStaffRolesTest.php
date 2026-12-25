<?php

namespace Tests\Feature;

use App\Filament\Pages\EmailInbox;
use App\Filament\Pages\StockDesk;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\FormLeads\FormLeadResource;
use App\Filament\Resources\Leads\LeadResource;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\StaffSheets\StaffSheetResource;
use App\Filament\Resources\StorefrontBlogComments\StorefrontBlogCommentResource;
use App\Filament\Resources\StorefrontBlogPosts\StorefrontBlogPostResource;
use App\Filament\Resources\StorefrontTestimonials\StorefrontTestimonialResource;
use App\Models\Company;
use App\Models\StorefrontBlogPost;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The two staff roles of the Noor Solar website as ERP roles (step 1b part 2): "Website sales" opens leads, unfinished
 * forms, the e-mail inbox, the stock desk, customers and the staff sheets, and nothing of the money, the products' edit
 * screens or the website content; "Blog writer" opens the blog posts of the website and nothing else.
 */
class WebsiteStaffRolesTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();

        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->company = $admin->defaultCompany();
        app(CompanyContext::class)->set($this->company);
        $this->session(['current_company_id' => $this->company->getKey()]);
    }

    public function test_both_roles_are_seeded_with_their_permissions(): void
    {
        $sales = UserRole::query()->where('slug', 'website_sales')->sole();
        $writer = UserRole::query()->where('slug', 'blog_writer')->sole();

        $this->assertEqualsCanonicalizing(
            ['dashboard.view', 'crm.view', 'crm.manage', 'inventory.view', 'inventory.sell', 'sales.view', 'sheets.use'],
            $sales->permissions,
        );
        $this->assertSame(['website.blog'], $writer->permissions);
        $this->assertContains('sheets.use', UserRole::query()->where('slug', 'manager')->value('permissions') ?? User::ROLE_PERMISSIONS['manager']);

        foreach (['inventory.sell', 'website.blog', 'sheets.use'] as $permission) {
            $this->assertArrayHasKey($permission, User::CUSTOM_PERMISSION_OPTIONS);
        }
    }

    public function test_website_sales_sees_leads_email_stock_customers_and_sheets_only(): void
    {
        $this->actingAs($this->staff('website_sales'));

        foreach ([
            LeadResource::getUrl('index'),
            FormLeadResource::getUrl('index'),
            EmailInbox::getUrl(),
            StockDesk::getUrl(),
            CustomerResource::getUrl('index'),
            StaffSheetResource::getUrl('index'),
        ] as $url) {
            $this->get($url)->assertOk();
        }

        foreach ([
            ProductResource::getUrl('create'),
            StorefrontBlogPostResource::getUrl('index'),
            StorefrontBlogCommentResource::getUrl('index'),
            StorefrontTestimonialResource::getUrl('index'),
            '/admin/finance/accounts',
            '/admin/settings/users',
        ] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_the_blog_writer_sees_only_the_blog_posts(): void
    {
        $this->actingAs($this->staff('blog_writer'));

        $this->get(StorefrontBlogPostResource::getUrl('index'))->assertOk();
        $this->get(StorefrontBlogPostResource::getUrl('create'))->assertOk();
        $post = StorefrontBlogPost::query()->create(['title' => 'Inverter sizing', 'slug' => 'inverter-sizing', 'content' => 'Text', 'is_published' => true]);
        $this->get(StorefrontBlogPostResource::getUrl('edit', ['record' => $post]))->assertOk();
        $this->assertFalse(StorefrontBlogPostResource::canDelete($post));

        foreach ([
            LeadResource::getUrl('index'),
            EmailInbox::getUrl(),
            StockDesk::getUrl(),
            CustomerResource::getUrl('index'),
            StaffSheetResource::getUrl('index'),
            StorefrontBlogCommentResource::getUrl('index'),
            StorefrontTestimonialResource::getUrl('index'),
            ProductResource::getUrl('index'),
        ] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    protected function staff(string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->syncWithoutDetaching([$this->company->getKey() => ['role' => $role, 'is_default' => true]]);

        return $user;
    }
}
