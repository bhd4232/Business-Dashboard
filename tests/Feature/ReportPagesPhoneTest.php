<?php

namespace Tests\Feature;

use App\Filament\Pages\SmsDashboard;
use App\Filament\Pages\SupplierReport;
use App\Models\ConversationModeEvent;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The report screens on a phone: only choices that can be used, and no rows that say nothing. */
class ReportPagesPhoneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        app(CompanyContext::class)->set($admin->defaultCompany());
        $this->actingAs($admin);
    }

    public function test_the_supplier_report_asks_for_a_supplier_before_anything_else(): void
    {
        $supplier = Supplier::query()->create(['name' => 'Phone Supplier', 'opening_balance' => 0, 'is_active' => true]);

        Livewire::test(SupplierReport::class)
            ->assertSee('Select a supplier to see the report.')
            ->assertDontSee('Purchased from')
            ->set('supplierId', (string) $supplier->getKey())
            ->assertSee('Purchased from')
            ->assertSee('Purchased to')
            ->set('dateFrom', '2026-12-01 00:00:00')
            ->assertSeeHtml('date_from=2026-12-01"')
            ->set('supplierId', null)
            ->assertDontSee('Purchased from');
    }

    public function test_the_sms_dashboard_has_no_row_for_a_day_without_sms(): void
    {
        Livewire::test(SmsDashboard::class)
            ->assertSee('Day by day')
            ->assertSee('No SMS in this period.')
            ->assertDontSeeHtml('w-28 shrink-0');
    }

    public function test_the_apps_own_handover_notes_are_translated_and_other_notes_are_not(): void
    {
        app()->setLocale('bn');

        $this->assertSame('কাস্টমার বুকিং চেয়েছেন।', ConversationModeEvent::noteForScreen('Customer asked for a booking.'));
        $this->assertSame('AI তার উত্তরে মাত্র ৪২% নিশ্চিত ছিল।', ConversationModeEvent::noteForScreen('AI confidence 0.42 below threshold.'));
        $this->assertSame('Asked about delivery to Sylhet', ConversationModeEvent::noteForScreen('Asked about delivery to Sylhet'));
        $this->assertNull(ConversationModeEvent::noteForScreen(null));
    }
}
