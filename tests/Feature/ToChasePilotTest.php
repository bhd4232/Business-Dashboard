<?php

namespace Tests\Feature;

use App\Filament\Pages\ToChase;
use App\Models\Company;
use App\Models\Lead;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/** To chase pilot: compact filter/follow-up rows and phone cards on the same derived queue. */
class ToChasePilotTest extends TestCase
{
    use RefreshDatabase;

    private function company(): Company
    {
        $company = Company::query()->create([
            'name' => 'Chase Pilot Co',
            'slug' => 'chase-pilot-co',
            'invoice_prefix' => 'CPT',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);

        return $company;
    }

    public function test_to_chase_uses_compact_rows_and_phone_cards(): void
    {
        $this->company();
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        Lead::query()->create([
            'name' => 'Pilot Buyer',
            'phone' => '01711000001',
            'status' => 'new',
            'source' => 'website',
            'interest' => 'Wholesale lamps',
        ]);

        Livewire::test(ToChase::class)
            ->assertOk()
            ->assertSee('Pilot Buyer')
            ->assertSee('8801711000001')
            ->assertSeeHtml('zz-chase-page')
            ->assertSeeHtml('zz-chase-filter-card')
            ->assertSeeHtml('zz-chase-list-card')
            ->assertSeeHtml('zz-chase-row')
            ->assertSeeHtml('zz-chase-avatar')
            ->assertSeeHtml('zz-chase-source')
            ->assertSeeHtml('zz-chase-actions')
            ->assertSeeHtml('zz-chase-contact-action');
    }

    public function test_to_chase_labels_work_in_bangla(): void
    {
        $this->company();
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        Lead::query()->create([
            'name' => 'Pilot Buyer',
            'phone' => '01711000002',
            'status' => 'new',
            'source' => 'website',
            'interest' => 'Wholesale lamps',
        ]);

        $this->app->setLocale('bn');

        Livewire::test(ToChase::class)
            ->assertOk()
            ->assertSee(__('To chase'))
            ->assertSee(__('Filters'))
            ->assertSee(__('Looking back'))
            ->assertSee(__('Mark contacted'))
            ->assertSee(__(':count to chase', ['count' => 1]));

        $this->app->setLocale('en');
    }

    public function test_to_chase_layout_is_scoped_to_the_page(): void
    {
        $view = File::get(resource_path('views/filament/pages/to-chase.blade.php'));
        $theme = File::get(resource_path('css/filament/admin/theme.css'));

        $this->assertStringContainsString('class="zz-chase-page"', $view);
        $this->assertStringContainsString('class="zz-chase-row"', $view);
        $this->assertStringContainsString('class="zz-chase-contact-action"', $view);
        $this->assertStringContainsString('.zz-chase-filter-grid {', $theme);
        $this->assertStringContainsString("'person actions'", $theme);
        $this->assertStringContainsString('.zz-chase-contact-action .fi-btn {', $theme);
    }
}
