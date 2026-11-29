<?php

namespace Tests\Feature;

use App\Filament\Resources\StorefrontSlides\StorefrontSlideResource;
use App\Models\Company;
use App\Models\StorefrontSetting;
use App\Models\StorefrontSlide;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontSlidesPilotTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->company = Company::query()->create([
            'name' => 'Hero Slide Co',
            'slug' => 'hero-slide-co',
            'invoice_prefix' => 'HSC',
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

    public function test_hero_slides_list_form_and_trash_use_the_compact_cards(): void
    {
        $slide = StorefrontSlide::query()->create([
            'company_id' => $this->company->getKey(),
            'image' => 'storefront/slides/hero.jpg',
            'heading' => 'Winter Layers',
            'subheading' => 'Warm essentials for the season',
            'cta_label' => 'Shop winter',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->get(StorefrontSlideResource::getUrl('index'))
            ->assertOk()
            ->assertSee(__('Hero Slides'))
            ->assertSee('Winter Layers')
            ->assertSee('zz-list-page', false)
            ->assertSee('zz-slide-card', false)
            ->assertSee('zz-slide-cover', false)
            ->assertSee('hero.jpg')
            ->assertSee(__('New hero slide'));

        $this->get(StorefrontSlideResource::getUrl('create'))
            ->assertOk()
            ->assertSee(__('New hero slide'))
            ->assertSee('zz-pv zz-pf-card', false)
            ->assertSee(__('Slide'));

        $this->get(StorefrontSlideResource::getUrl('edit', ['record' => $slide]))
            ->assertOk()
            ->assertSee(__('Save changes'))
            ->assertSee('zz-pv zz-pf-card', false);

        $slide->delete();

        $this->get(StorefrontSlideResource::getUrl('trash'))
            ->assertOk()
            ->assertSee('zz-list-page', false)
            ->assertSee('zz-slide-card', false)
            ->assertSee(__('Restore'));
    }
}
