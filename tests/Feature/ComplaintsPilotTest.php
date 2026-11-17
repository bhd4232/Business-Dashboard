<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\StorefrontComplaint;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ComplaintsPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Complaint Pilot Co', 'slug' => 'complaint-pilot-co', 'invoice_prefix' => 'CPC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);
    }

    private function complaint(string $status = StorefrontComplaint::STATUS_NEW): StorefrontComplaint
    {
        return StorefrontComplaint::query()->create([
            'company_id' => $this->company->getKey(),
            'order_reference' => '01711110000 / invoice',
            'customer_name' => 'Pilot Customer',
            'phone' => '01711110000',
            'issue_type' => 'damaged',
            'details' => 'Pilot complaint details',
            'status' => $status,
            'telegram_status' => 'sent',
        ]);
    }

    public function test_complaints_list_has_tabs_compact_rows_and_phone_cards(): void
    {
        $complaint = $this->complaint();

        $this->get('/admin/storefront/storefront-complaints')
            ->assertOk()
            ->assertSee($complaint->complaint_number)
            ->assertSee('Pilot Customer')
            ->assertSee('Damaged product')
            ->assertSee('Reviewing')
            ->assertSee('Resolved')
            ->assertSee('zz-list-page')
            ->assertSee('zz-complaint-card', false);
    }

    public function test_complaint_edit_page_uses_the_resolution_cards(): void
    {
        $complaint = $this->complaint();

        $this->get('/admin/storefront/storefront-complaints/'.$complaint->getKey().'/edit')
            ->assertOk()
            ->assertSee('Customer complaint')
            ->assertSee('Resolution')
            ->assertSee('Save changes')
            ->assertSee('zz-pv zz-pf-card', false);
    }
}
