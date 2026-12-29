<?php

namespace Tests\Feature;

use App\Filament\Resources\Quotations\Pages\EditQuotation;
use App\Models\Company;
use App\Models\Lead;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class QuotationsPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    private Lead $lead;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Quotation Pilot Co', 'slug' => 'quotation-pilot-co', 'invoice_prefix' => 'QPC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);

        $this->product = Product::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Quoted Product',
            'sku' => 'QP-PROD-001',
            'price' => 1000,
            'sale_price' => 1000,
            'stock' => 20,
            'reorder_level' => 1,
            'is_active' => true,
        ]);

        $this->lead = Lead::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Quotation Lead',
            'phone' => '01711112222',
            'source' => 'facebook',
        ]);
    }

    private function quotation(string $status, float $amount, ?string $validUntil = null): Quotation
    {
        $quotation = Quotation::query()->create([
            'company_id' => $this->company->getKey(),
            'lead_id' => $this->lead->getKey(),
            'status' => $status,
            'valid_until' => $validUntil,
            'total_amount' => $amount,
            'created_by' => $this->user->getKey(),
        ]);

        QuotationItem::query()->create([
            'company_id' => $this->company->getKey(),
            'quotation_id' => $quotation->getKey(),
            'product_id' => $this->product->getKey(),
            'quantity' => 1,
            'unit_price' => $amount,
        ]);

        return $quotation->fresh();
    }

    public function test_quotations_list_has_kpis_tabs_compact_rows_and_phone_cards(): void
    {
        $draft = $this->quotation('draft', 1000);
        $sent = $this->quotation('sent', 2000, now()->addDays(3)->toDateString());
        $this->quotation('accepted', 3000, now()->addDays(10)->toDateString());
        $this->quotation('rejected', 500);
        $this->quotation('expired', 500, now()->subDay()->toDateString());

        $html = $this->get('/admin/crm/quotations')
            ->assertOk()
            ->assertSee('Open quotations')
            ->assertSee('Expiring this week')
            ->assertSee('Converted this month')
            ->assertSee('Total value')
            ->assertSee('Draft')
            ->assertSee('Sent')
            ->assertSee('Accepted')
            ->assertSee('Rejected')
            ->assertSee('Expired')
            ->assertSee($draft->quotation_number)
            ->assertSee($sent->quotation_number)
            ->assertSee('zz-list-page')
            ->assertSee('zz-quotation-card', false)
            ->getContent();

        $this->assertStringContainsString('zz-ol-cards', $html);
    }

    public function test_create_and_edit_forms_use_the_same_cards_and_sticky_save_layout(): void
    {
        $quotation = $this->quotation('draft', 1000);

        $this->get('/admin/crm/quotations/create')
            ->assertOk()
            ->assertSee('Quotation')
            ->assertSee('Items')
            ->assertSee('Totals')
            ->assertSee('Add item')
            ->assertSee('zz-pv zz-pf-card', false)
            ->assertSee('Create');

        $this->get('/admin/crm/quotations/'.$quotation->getKey().'/edit')
            ->assertOk()
            ->assertSee('Save changes')
            ->assertSee('zz-pv zz-pf-card', false);
    }

    public function test_trash_uses_the_shared_list_design_and_phone_card(): void
    {
        $quotation = $this->quotation('draft', 1000);
        $quotation->delete();

        $this->get('/admin/crm/quotations/trash')
            ->assertOk()
            ->assertSee('zz-list-page')
            ->assertSee('zz-quotation-card', false)
            ->assertSee($quotation->quotation_number)
            ->assertSee('Restore');
    }

    public function test_form_shows_items_before_the_terms_and_delete_is_in_the_menu(): void
    {
        $quotation = $this->quotation('draft', 500);

        $html = $this->get('/admin/crm/quotations/create')->assertOk()->getContent();
        $this->assertNotFalse(strpos($html, 'form.referred_by'));
        $this->assertLessThan(strpos($html, 'form.referred_by'), strpos($html, 'form.items'));

        Livewire::test(EditQuotation::class, ['record' => $quotation->getKey()])
            ->assertActionExists('delete')
            ->assertSee('zz-header-more', false);
    }
}
