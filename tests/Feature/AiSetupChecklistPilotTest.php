<?php

namespace Tests\Feature;

use App\Filament\Pages\AiSetupChecklist;
use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/** Setup checklist pilot: compact progress/checklist rows and InfoTip hints. */
class AiSetupChecklistPilotTest extends TestCase
{
    use RefreshDatabase;

    private function company(): Company
    {
        $company = Company::query()->create([
            'name' => 'Setup Pilot Co',
            'slug' => 'setup-pilot-co',
            'invoice_prefix' => 'SPT',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);

        return $company;
    }

    public function test_setup_checklist_uses_compact_progress_and_rows(): void
    {
        $this->company();
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        Product::query()->create([
            'name' => 'Pilot product',
            'sku' => 'SETUP-1',
            'price' => 100,
            'sale_price' => 100,
            'cost_price' => 50,
            'stock' => 2,
            'unit' => 'pcs',
            'is_active' => true,
            'status' => 'available',
            'image' => 'products/pilot.jpg',
        ]);

        Livewire::test(AiSetupChecklist::class)
            ->assertOk()
            ->assertSee(__(':done of :total steps done', ['done' => 1, 'total' => 9]))
            ->assertSee(__('Connect a chat channel'))
            ->assertSeeHtml('zz-setup-page')
            ->assertSeeHtml('zz-setup-progress')
            ->assertSeeHtml('zz-setup-bar')
            ->assertSeeHtml('zz-setup-step')
            ->assertSeeHtml('zz-setup-check')
            ->assertSeeHtml('zz-setup-step-action')
            ->assertSeeHtml('fi-info-tip');
    }

    public function test_setup_checklist_labels_work_in_bangla(): void
    {
        $this->company();
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        $this->app->setLocale('bn');

        Livewire::test(AiSetupChecklist::class)
            ->assertOk()
            ->assertSee(__('Setup checklist'))
            ->assertSee(__('Setup progress'))
            ->assertSee(__('Steps'))
            ->assertSee(__('Connect a chat channel'));

        $this->app->setLocale('en');
    }

    public function test_setup_checklist_layout_is_scoped_to_the_page(): void
    {
        $view = File::get(resource_path('views/filament/pages/ai-setup-checklist.blade.php'));
        $theme = File::get(resource_path('css/filament/admin/theme.css'));

        $this->assertStringContainsString('class="zz-setup-page"', $view);
        $this->assertStringContainsString('<x-info-tip :text="$step[\'hint\']" />', $view);
        $this->assertStringNotContainsString('text-gray-500 dark:text-gray-400">{{ $step[\'hint\'] }}', $view);
        $this->assertStringContainsString('.zz-setup-step {', $theme);
        $this->assertStringContainsString('.zz-setup-step-action .fi-btn {', $theme);
    }
}
