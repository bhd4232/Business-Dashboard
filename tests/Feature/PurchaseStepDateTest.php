<?php

namespace Tests\Feature;

use App\Filament\Resources\Purchases\Pages\ViewPurchase;
use App\Filament\Resources\Purchases\Support\PurchaseViewData;
use App\Ims\Warehouse\ImportAlerts;
use App\Models\Company;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Shipment;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\PurchaseWorkflowService;
use App\Support\LocalTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Owner request 2026-12-26: each step of the purchase journey takes the day it really happened. */
class PurchaseStepDateTest extends TestCase
{
    use RefreshDatabase;

    private Purchase $purchase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-26 15:00:00', 'Asia/Dhaka'));

        $company = Company::query()->create(['name' => 'Date Co', 'slug' => 'date-co', 'invoice_prefix' => 'DTC', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true]);
        app(CompanyContext::class)->set($company);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]))
            ->withSession(['current_company_id' => $company->id]);

        $supplier = Supplier::query()->create(['name' => 'Ningbo Co', 'phone' => '+86 755 1111 2222']);
        $product = Product::query()->create(['name' => 'Date Product', 'sku' => 'DT-001', 'price' => 900, 'sale_price' => 900, 'stock' => 0]);
        $this->purchase = Purchase::query()->create(['supplier_id' => $supplier->id, 'status' => 'draft']);
        PurchaseItem::query()->create(['purchase_id' => $this->purchase->id, 'product_id' => $product->id, 'quantity' => 5, 'unit_cost' => 100]);
        $this->purchase->refresh();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_popup_starts_at_today_and_saves_the_picked_day(): void
    {
        Livewire::test(ViewPurchase::class, ['record' => $this->purchase->getKey()])
            ->mountAction('advanceStatus')
            ->assertActionDataSet(fn (array $data): bool => str_starts_with((string) $data['date'], '2026-12-26'))
            ->setActionData(['date' => '2026-12-20'])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $step = $this->purchase->fresh()->statusTransitions()->sole();
        $this->assertSame('china_purchased', $step->to_status);
        $this->assertSame('2026-12-20', $step->happened_on->toDateString());

        $when = PurchaseViewData::for($this->purchase->fresh())['history'][0]['when'];
        $this->assertSame(LocalTime::date(Carbon::parse('2026-12-20')), $when, 'a back-dated step shows its day, with no time');
    }

    public function test_the_popup_is_accepted_when_the_date_is_left_as_it_is(): void
    {
        Livewire::test(ViewPurchase::class, ['record' => $this->purchase->getKey()])
            ->callAction('advanceStatus')
            ->assertHasNoActionErrors();

        $this->assertSame('china_purchased', $this->purchase->fresh()->status);
        $this->assertSame('2026-12-26', $this->purchase->fresh()->statusTransitions()->sole()->happened_on->toDateString());
    }

    public function test_a_step_with_no_day_given_is_today_and_keeps_its_time(): void
    {
        app(PurchaseWorkflowService::class)->transition($this->purchase, Purchase::STATUS_CHINA_PURCHASED);

        $step = $this->purchase->fresh()->statusTransitions()->sole();
        $this->assertSame('2026-12-26', $step->happened_on->toDateString());
        $this->assertStringContainsString('03:00 PM', PurchaseViewData::for($this->purchase->fresh())['history'][0]['when']);
    }

    public function test_a_day_after_today_is_refused(): void
    {
        Livewire::test(ViewPurchase::class, ['record' => $this->purchase->getKey()])
            ->callAction('advanceStatus', ['date' => '2026-12-27'])
            ->assertHasActionErrors(['date']);

        try {
            app(PurchaseWorkflowService::class)->transition($this->purchase, Purchase::STATUS_CHINA_PURCHASED, null, '2026-12-27');
            $this->fail('A future day must be refused.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('date', $exception->errors());
        }

        $this->assertSame('draft', $this->purchase->fresh()->status);
    }

    public function test_the_shipment_and_the_port_days_use_the_picked_day(): void
    {
        $shipment = Shipment::query()->create([
            'company_id' => $this->purchase->company_id, 'purchase_id' => $this->purchase->id,
            'tracking_number' => 'TRK-1', 'transport_mode' => 'sea', 'status' => 'booked',
        ]);
        $workflow = app(PurchaseWorkflowService::class);

        foreach (['china_purchased' => '2026-12-01', 'factory_pickup' => '2026-12-03', 'china_port_shipped' => '2026-12-05', 'chittagong_arrived' => '2026-12-18'] as $status => $day) {
            $workflow->transition($this->purchase, $status, null, $day);
        }

        $this->assertSame('2026-12-05', $shipment->fresh()->shipped_at->toDateString());

        $alerts = ImportAlerts::for($this->purchase->fresh());
        $this->assertSame('2026-12-18', $alerts['at_port_since']);
        $this->assertSame(8, $alerts['days_at_port']);
    }
}
