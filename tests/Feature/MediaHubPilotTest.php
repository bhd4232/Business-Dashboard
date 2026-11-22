<?php

namespace Tests\Feature;

use App\Filament\Resources\Media\MediaResource;
use App\Models\Company;
use App\Models\Media;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MediaHubPilotTest extends TestCase
{
    use RefreshDatabase;

    public function test_media_hub_uses_compact_gallery_cards(): void
    {
        $this->withoutVite();

        $company = Company::query()->create([
            'name' => 'Media Pilot Co',
            'slug' => 'media-pilot-co',
            'invoice_prefix' => 'MHC',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);

        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($admin)->withSession(['current_company_id' => $company->getKey()]);

        Media::query()->create([
            'company_id' => $company->getKey(),
            'path' => 'storefront/media/pilot-cover.webp',
            'original_filename' => 'pilot-cover.jpg',
            'mime_type' => 'image/webp',
            'size' => 2048,
        ]);

        $this->get(MediaResource::getUrl('index'))
            ->assertOk()
            ->assertSee(__('Media Hub'))
            ->assertSee('pilot-cover.jpg')
            ->assertSee('zz-media-card', false)
            ->assertSee(__('Upload Images'));
    }
}
