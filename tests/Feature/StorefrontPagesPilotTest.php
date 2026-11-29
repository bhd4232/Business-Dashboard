<?php

namespace Tests\Feature;

use App\Filament\Resources\StorefrontPages\StorefrontPageResource;
use App\Models\Company;
use App\Models\StorefrontPage;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontPagesPilotTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->company = Company::query()->create([
            'name' => 'Storefront Page Co',
            'slug' => 'storefront-page-co',
            'invoice_prefix' => 'SPC',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        StorefrontSetting::query()->create([
            'company_id' => $this->company->getKey(),
            'theme_color' => '#0F766E',
            'is_published' => true,
        ]);

        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->admin)->withSession(['current_company_id' => $this->company->getKey()]);
    }

    public function test_storefront_pages_list_form_and_trash_use_the_compact_cards(): void
    {
        $page = StorefrontPage::query()->create([
            'company_id' => $this->company->getKey(),
            'title' => 'Privacy Policy',
            'slug' => 'privacy-policy',
            'excerpt' => 'How we protect your information.',
            'cover_image' => 'storefront/pages/privacy.jpg',
            'content' => '<p>Privacy details.</p>',
            'is_published' => true,
            'sort_order' => 1,
        ]);

        $this->get(StorefrontPageResource::getUrl('index'))
            ->assertOk()
            ->assertSee(__('Storefront Pages'))
            ->assertSee('Privacy Policy')
            ->assertSee('privacy-policy')
            ->assertSee('zz-list-page', false)
            ->assertSee('zz-page-card', false)
            ->assertSee('zz-page-cover', false)
            ->assertSee('privacy.jpg')
            ->assertSee(__('New page'));

        $this->get(StorefrontPageResource::getUrl('create'))
            ->assertOk()
            ->assertSee(__('New page'))
            ->assertSee('zz-pv zz-pf-card', false)
            ->assertSee(__('Page'));

        $this->get(StorefrontPageResource::getUrl('edit', ['record' => $page]))
            ->assertOk()
            ->assertSee(__('Save changes'))
            ->assertSee('zz-pv zz-pf-card', false);

        $page->delete();

        $this->get(StorefrontPageResource::getUrl('trash'))
            ->assertOk()
            ->assertSee('zz-list-page', false)
            ->assertSee('zz-page-card', false)
            ->assertSee(__('Restore'));
    }
}
