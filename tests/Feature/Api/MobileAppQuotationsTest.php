<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\Customer;
use App\Models\MobileAppToken;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use App\Services\Crm\LeadConversionService;
use App\Support\NumberToWords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Noor Solar quotations on the app's Staff portal (owner 2026-12-26,
 * docs/mobile-app/NOOR-SOLAR-PORTAL-PLAN.md §4): quotations.access / quotations.manage,
 * only in a company with the Quotation portal switched on, another company → 404,
 * customer registration by phone, retail / wholesale prices, the PDF.
 */
class MobileAppQuotationsTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'a-strong-password-1';

    private static int $prefix = 8100;

    private Company $noor;

    private Company $other;

    private User $staff;

    /** @var array<string, string> */
    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config(['login_protection.enabled' => false, 'security.staff_two_factor_required' => false]);

        $this->noor = $this->company('Noor Solar', portal: true);
        $this->other = $this->company('ZamZam International', portal: true);
        $this->staff = $this->user([$this->noor], ['quotations.access', 'quotations.manage'], 'noor_quotes');
        $this->headers = $this->bearer($this->staff);
    }

    public function test_sign_in_lists_the_persons_own_companies_for_quotations(): void
    {
        $this->postJson('/api/v1/app/auth/login', ['login' => $this->staff->email, 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('user.portal', 'staff')
            ->assertJsonPath('user.quotation_companies', [['id' => $this->noor->id, 'name' => 'Noor Solar']]);

        // Owner 2026-12-27, rule-based access: every company the person has (Noor Solar first), no switch;
        // the web's crm.view opens the same list. No quotation permission: no company.
        $off = $this->company('Gadget', portal: false);
        $both = $this->user([$off, $this->noor], ['quotations.access'], 'quotes_view');
        $this->postJson('/api/v1/app/auth/login', ['login' => $both->email, 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('user.quotation_companies', [['id' => $this->noor->id, 'name' => 'Noor Solar'], ['id' => $off->id, 'name' => 'Gadget']]);
        $crm = $this->user([$off], ['crm.view'], 'crm_viewer');
        $this->postJson('/api/v1/app/auth/login', ['login' => $crm->email, 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('user.quotation_companies', [['id' => $off->id, 'name' => 'Gadget']]);
        $none = $this->user([$off], ['sales.view'], 'no_quotes');
        $this->postJson('/api/v1/app/auth/login', ['login' => $none->email, 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('user.quotation_companies', []);
    }

    public function test_permissions_and_companies_are_checked(): void
    {
        $noor = $this->noor->id;

        // Without quotations.access: 403 everywhere.
        $sales = $this->user([$this->noor], ['sales.view'], 'sales_only');
        $this->getJson('/api/v1/app/office/quotation-portal?company='.$noor, $this->bearer($sales))->assertStatus(403)->assertJsonPath('error', 'no_permission');

        // Another company (switched on, but not the person's) → 404.
        $this->getJson('/api/v1/app/office/quotation-portal?company='.$this->other->id, $this->headers)->assertNotFound();
        $this->postJson('/api/v1/app/office/quotation-portal/'.$this->other->id, $this->body(), $this->headers)->assertNotFound();

        // A quotation of another company is not found through Noor Solar.
        $foreign = $this->in($this->other, fn () => Quotation::query()->create(['company_id' => $this->other->id, 'status' => 'draft']));
        $this->getJson("/api/v1/app/office/quotation-portal/{$noor}/{$foreign->id}", $this->headers)->assertNotFound();

        // View only: may list and read, may not write.
        $viewer = $this->user([$this->noor], ['quotations.access'], 'quotes_viewer');
        $this->getJson('/api/v1/app/office/quotation-portal', $this->bearer($viewer))->assertOk()->assertJsonPath('can_manage', false);
        $this->postJson('/api/v1/app/office/quotation-portal/'.$noor, $this->body(), $this->bearer($viewer))->assertStatus(403);

        // A quotation-only person reaches no other office endpoint.
        $this->getJson('/api/v1/app/office/orders', $this->headers)->assertStatus(403);
        $this->getJson('/api/v1/app/office/products', $this->headers)->assertStatus(403);
    }

    public function test_create_registers_the_customer_and_prices_retail_or_wholesale(): void
    {
        $noor = $this->noor->id;
        $panel = $this->in($this->noor, fn () => Product::query()->create([
            'name' => 'Solar panel 550W', 'sku' => 'SP-550', 'model_number' => 'LR5-72', 'unit' => 'pcs',
            'price' => 15000, 'sale_price' => 14500, 'is_active' => true,
            'tier_prices' => [['min_qty' => 10, 'price' => 13000], ['min_qty' => 50, 'price' => 12000]],
        ]));

        // The price endpoint: retail = selling price; wholesale = the tier for the quantity.
        $this->getJson("/api/v1/app/office/quotation-portal/price?product={$panel->id}&quantity=20&price_type=retail", $this->headers)->assertOk()->assertJsonPath('unit_price', '14500.00');
        $this->getJson("/api/v1/app/office/quotation-portal/price?product={$panel->id}&quantity=20&price_type=wholesale", $this->headers)->assertOk()->assertJsonPath('unit_price', '13000.00');
        $this->getJson("/api/v1/app/office/quotation-portal/price?product={$panel->id}&quantity=60&price_type=wholesale", $this->headers)->assertOk()->assertJsonPath('unit_price', '12000.00');

        $response = $this->postJson('/api/v1/app/office/quotation-portal/'.$noor, $this->body([
            'price_type' => 'wholesale',
            'referred_by' => 'Karim (installer)',
            'customer_source' => 'referral',
            'payment_terms' => '50% advance, balance on delivery',
            'discount_amount' => 1000,
            'items' => [
                ['product_id' => $panel->id, 'quantity' => 20],
                ['name' => 'Mounting structure', 'model' => 'MS-1', 'unit' => 'set', 'quantity' => 2, 'unit_price' => 5000],
            ],
        ]), $this->headers)->assertCreated();

        $response->assertJsonPath('quotation.price_type', 'wholesale')
            ->assertJsonPath('quotation.customer_name', 'Rahim Uddin')
            ->assertJsonPath('quotation.customer_phone', '01711000111')
            ->assertJsonPath('quotation.referred_by', 'Karim (installer)')
            ->assertJsonPath('quotation.items.0.unit_price', '13000.00')
            ->assertJsonPath('quotation.items.0.model', 'LR5-72')
            ->assertJsonPath('quotation.items.1.name', 'Mounting structure')
            ->assertJsonPath('quotation.items.1.unit', 'set')
            ->assertJsonPath('quotation.subtotal', '270000.00')
            ->assertJsonPath('quotation.total_amount', '269000.00')
            ->assertJsonPath('quotation.total_in_words', 'Two Lakh Sixty Nine Thousand Taka Only')
            ->assertJsonPath('quotation.status', 'draft');

        $id = $response->json('quotation.id');
        $customer = $this->in($this->noor, fn () => Customer::query()->where('phone', '01711000111')->first());
        $this->assertNotNull($customer);
        $this->assertSame('wholesale', $customer->customer_type);
        $this->assertSame('referral', $customer->customer_source);
        $this->assertSame((int) $customer->id, $response->json('quotation.customer_id'));

        // The same phone again reuses the customer (no second row).
        $this->postJson('/api/v1/app/office/quotation-portal/'.$noor, $this->body(), $this->headers)->assertCreated()->assertJsonPath('quotation.customer_id', (int) $customer->id);
        $this->assertSame(1, $this->in($this->noor, fn () => Customer::query()->where('phone', '01711000111')->count()));

        // List, search and filter.
        $this->getJson('/api/v1/app/office/quotation-portal?q=Karim', $this->headers)->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $id);
        $this->getJson('/api/v1/app/office/quotation-portal?price_type=retail', $this->headers)->assertOk()->assertJsonCount(1, 'items');
        $this->getJson('/api/v1/app/office/quotation-portal', $this->headers)->assertOk()->assertJsonPath('counts.all', 2)->assertJsonPath('counts.draft', 2);
    }

    public function test_update_status_and_pdf(): void
    {
        $noor = $this->noor->id;
        $id = $this->postJson('/api/v1/app/office/quotation-portal/'.$noor, $this->body(), $this->headers)->assertCreated()->json('quotation.id');

        $this->putJson("/api/v1/app/office/quotation-portal/{$noor}/{$id}", $this->body(['notes' => 'Roof top, 5 kW', 'status' => 'sent']), $this->headers)
            ->assertOk()
            ->assertJsonPath('quotation.notes', 'Roof top, 5 kW')
            ->assertJsonPath('quotation.status', 'sent');
        $this->assertNotNull($this->in($this->noor, fn () => Quotation::query()->find($id)->sent_at));

        $this->postJson("/api/v1/app/office/quotation-portal/{$noor}/{$id}/status", ['status' => 'accepted'], $this->headers)->assertOk()->assertJsonPath('quotation.status', 'accepted');
        $this->postJson("/api/v1/app/office/quotation-portal/{$noor}/{$id}/status", ['status' => 'expired'], $this->headers)->assertUnprocessable();

        // Accepted cannot be changed by the form any more.
        $this->putJson("/api/v1/app/office/quotation-portal/{$noor}/{$id}", $this->body(), $this->headers)->assertUnprocessable();

        // A hand-typed line cannot become an order line.
        $this->expectExceptionMessage('Every line needs a product from the catalogue');
        $this->in($this->noor, fn () => app(LeadConversionService::class)->convertQuotationToOrder(Quotation::query()->find($id)));
    }

    public function test_pdf_and_options(): void
    {
        $noor = $this->noor->id;
        $id = $this->postJson('/api/v1/app/office/quotation-portal/'.$noor, $this->body(), $this->headers)->assertCreated()->json('quotation.id');

        $pdf = $this->get("/api/v1/app/office/quotation-portal/{$noor}/{$id}/pdf", $this->headers)->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $this->getJson('/api/v1/app/office/quotation-portal/options', $this->headers)
            ->assertOk()
            ->assertJsonPath('valid_days', 15)
            ->assertJsonPath('price_types.1.value', 'wholesale')
            ->assertJsonPath('units.0', 'pcs');

        $this->getJson('/api/v1/app/office/quotation-portal/customers?q=0171100', $this->headers)->assertOk()->assertJsonPath('items.0.name', 'Rahim Uddin');
    }

    public function test_one_list_for_crm_and_quotation_people_and_make_it_a_sale(): void
    {
        $noor = $this->noor->id;
        $id = $this->postJson('/api/v1/app/office/quotation-portal/'.$noor, $this->body(), $this->headers)->assertCreated()->json('quotation.id');

        // The web's crm.view opens the same list and page (owner 2026-12-27: one list), but cannot write.
        $crm = $this->user([$this->noor], ['crm.view'], 'crm_view_only');
        $this->getJson('/api/v1/app/office/quotation-portal', $this->bearer($crm))
            ->assertOk()->assertJsonPath('can_manage', false)->assertJsonPath('items.0.id', $id);
        $this->postJson('/api/v1/app/office/quotation-portal/'.$noor, $this->body(), $this->bearer($crm))->assertForbidden();

        // The page lists each line's scanned codes and offers "make it a sale" only to whoever may also sell.
        $this->getJson("/api/v1/app/office/quotation-portal/{$noor}/{$id}", $this->headers)
            ->assertOk()
            ->assertJsonPath('quotation.items.0.serial_numbers', [])
            ->assertJsonPath('quotation.can_convert', false)
            ->assertJsonPath('quotation.pdf_path', "/api/v1/app/office/quotation-portal/{$noor}/{$id}/pdf");
        $seller = $this->user([$this->noor], ['quotations.access', 'quotations.manage', 'sales.create'], 'quotes_seller');
        $this->getJson("/api/v1/app/office/quotation-portal/{$noor}/{$id}", $this->bearer($seller))
            ->assertOk()->assertJsonPath('quotation.can_convert', true);

        // "Make it a sale" (OfficeQuotationsController::convert) takes quotations.manage as well as crm.manage:
        // past the permission, a hand-typed line is refused with the ERP's own reason.
        $this->postJson("/api/v1/app/office/quotations/{$noor}/{$id}/convert", [], $this->headers)->assertForbidden();
        $this->postJson("/api/v1/app/office/quotations/{$noor}/{$id}/convert", [], $this->bearer($seller))
            ->assertUnprocessable()->assertJsonPath('error', 'refused');
    }

    public function test_the_one_form_keeps_battery_qr_codes(): void
    {
        $noor = $this->noor->id;
        $battery = $this->in($this->noor, fn () => Product::query()->create([
            'name' => 'LiFePO4 battery 100Ah', 'sku' => 'LFP-100', 'unit' => 'pcs', 'price' => 32000, 'sale_price' => 32000, 'is_active' => true,
        ]));
        $this->in($this->noor, fn () => Product::query()->create([
            'name' => 'Solar panel 550W', 'sku' => 'SP-550B', 'unit' => 'pcs', 'price' => 14500, 'sale_price' => 14500, 'is_active' => true,
        ]));

        // The form learns which products are lithium batteries (a scan per unit).
        $products = collect($this->getJson('/api/v1/app/office/quotation-portal/options', $this->headers)->assertOk()->json('products'));
        $this->assertTrue($products->firstWhere('name', 'LiFePO4 battery 100Ah')['needs_serial']);
        $this->assertFalse($products->firstWhere('name', 'Solar panel 550W')['needs_serial']);

        // One code per unit is kept on the line; a hand-typed line keeps none.
        $id = $this->postJson('/api/v1/app/office/quotation-portal/'.$noor, $this->body(['items' => [
            ['product_id' => $battery->id, 'quantity' => 2, 'serial_numbers' => ['LFP-A1', ' ', 'LFP-A2']],
            ['name' => 'Installation', 'quantity' => 1, 'unit_price' => 5000, 'serial_numbers' => ['IGNORED']],
        ]]), $this->headers)->assertCreated()->json('quotation.id');
        $this->getJson("/api/v1/app/office/quotation-portal/{$noor}/{$id}", $this->headers)
            ->assertOk()
            ->assertJsonPath('quotation.items.0.serial_numbers', ['LFP-A1', 'LFP-A2'])
            ->assertJsonPath('quotation.items.1.serial_numbers', []);

        // More codes than units, or one code twice, is refused.
        $this->postJson('/api/v1/app/office/quotation-portal/'.$noor, $this->body(['items' => [
            ['product_id' => $battery->id, 'quantity' => 1, 'serial_numbers' => ['LFP-B1', 'LFP-B2']],
        ]]), $this->headers)->assertUnprocessable();
        $this->postJson('/api/v1/app/office/quotation-portal/'.$noor, $this->body(['items' => [
            ['product_id' => $battery->id, 'quantity' => 1, 'serial_numbers' => ['LFP-C1']],
            ['product_id' => $battery->id, 'quantity' => 1, 'serial_numbers' => ['LFP-C1']],
        ]]), $this->headers)->assertUnprocessable();
    }

    public function test_validation_and_taka_in_words(): void
    {
        $this->postJson('/api/v1/app/office/quotation-portal/'.$this->noor->id, ['price_type' => 'retail', 'items' => []], $this->headers)->assertUnprocessable();
        $this->postJson('/api/v1/app/office/quotation-portal/'.$this->noor->id, $this->body(['items' => [['quantity' => 1]]]), $this->headers)->assertUnprocessable();

        $this->assertSame('One Crore Two Lakh Three Thousand Four Hundred Five Taka Only', NumberToWords::takaInWords(10203405));
        $this->assertSame('Zero Taka Only', NumberToWords::takaInWords(0));
        $this->assertSame('Ninety Nine Taka And Fifty Paisa Only', NumberToWords::takaInWords(99.5));
    }

    /** @param  array<string, mixed>  $overrides */
    private function body(array $overrides = []): array
    {
        return array_merge([
            'customer' => ['name' => 'Rahim Uddin', 'phone' => '01711000111', 'address' => 'Uttara, Dhaka'],
            'price_type' => 'retail',
            'items' => [['name' => 'Inverter 5kW', 'quantity' => 1, 'unit_price' => 85000]],
        ], $overrides);
    }

    private function in(Company $company, callable $work): mixed
    {
        return app(CompanyContext::class)->within($company, $work);
    }

    /**
     * @param  list<Company>  $companies
     * @param  list<string>  $permissions
     */
    private function user(array $companies, array $permissions, string $slug): User
    {
        UserRole::query()->firstOrCreate(['slug' => $slug], ['name' => 'Role '.$slug, 'permissions' => $permissions, 'is_active' => true]);
        $user = User::factory()->create(['role' => $slug, 'is_active' => true, 'password' => self::PASSWORD]);
        $sync = [];

        foreach ($companies as $i => $company) {
            $sync[$company->getKey()] = ['role' => $slug, 'is_default' => $i === 0];
        }

        $user->companies()->sync($sync);

        return $user->fresh();
    }

    private function company(string $name, bool $portal): Company
    {
        return Company::query()->create([
            'name' => $name,
            'slug' => 'co-'.uniqid(),
            'invoice_prefix' => 'QP'.(++self::$prefix),
            'currency' => 'BDT',
            'is_active' => true,
            'quotation_portal_enabled' => $portal,
        ]);
    }

    /** @return array<string, string> */
    private function bearer(User $user): array
    {
        return ['Authorization' => 'Bearer '.MobileAppToken::issue($user, 'test phone')[1]];
    }
}
