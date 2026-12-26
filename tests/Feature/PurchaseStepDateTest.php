<?php

namespace Tests\Feature;

use App\Filament\Resources\Purchases\Pages\ViewPurchase;
use App\Filament\Resources\Purchases\Support\PurchaseViewData;
use App\Ims\Warehouse\ImportAlerts;
use App\Models\AuditLog;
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

    public function test_a_step_already_done_opens_with_its_day_and_saves_the_corrected_one(): void
    {
        $workflow = app(PurchaseWorkflowService::class);
        $workflow->transition($this->purchase, Purchase::STATUS_CHINA_PURCHASED);
        $workflow->transition($this->purchase, Purchase::STATUS_FACTORY_PICKUP, 'Loaded');
        $step = ['step' => Purchase::STATUS_CHINA_PURCHASED];

        Livewire::test(ViewPurchase::class, ['record' => $this->purchase->getKey()])
            ->assertSeeHtml("mountAction('editStep', { step: 'china_purchased' })")
            ->assertDontSeeHtml("mountAction('editStep', { step: 'china_port_shipped' })")
            ->mountAction('editStep', $step)
            ->assertActionDataSet(fn (array $data): bool => str_starts_with((string) $data['date'], '2026-12-26'))
            ->setActionData(['date' => '2026-12-19', 'note' => 'Bought at the fair'])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $purchase = $this->purchase->fresh();
        $this->assertSame('factory_pickup', $purchase->status, 'the purchase does not move');
        $this->assertSame('2026-12-19', $purchase->stepDate('china_purchased'));
        $this->assertSame('2026-12-26', $purchase->stepDate('factory_pickup'));
        $this->assertSame(2, $purchase->statusTransitions()->count());

        $view = PurchaseViewData::for($purchase);
        $this->assertSame(LocalTime::date(Carbon::parse('2026-12-19')), $view['flow'][0]['date']);
        $this->assertSame('Bought at the fair', $view['history'][0]['note']);

        $log = AuditLog::query()->where('action', 'purchase.step_date_changed')->sole();
        $this->assertSame('2026-12-26', $log->old_values['date']);
        $this->assertSame('2026-12-19', $log->new_values['date']);
    }

    public function test_only_a_finished_step_takes_a_day_up_to_today(): void
    {
        $workflow = app(PurchaseWorkflowService::class);
        $workflow->transition($this->purchase, Purchase::STATUS_CHINA_PURCHASED);

        Livewire::test(ViewPurchase::class, ['record' => $this->purchase->getKey()])
            ->callAction('editStep', ['date' => '2026-12-27'], ['step' => 'china_purchased'])
            ->assertHasActionErrors(['date']);

        foreach (['factory_pickup' => '2026-12-20', 'china_purchased' => '2026-12-27'] as $step => $day) {
            try {
                $workflow->correctStep($this->purchase, $step, $day);
                $this->fail("{$step} on {$day} must be refused.");
            } catch (ValidationException) {
                $this->assertSame('2026-12-26', $this->purchase->fresh()->stepDate('china_purchased'));
            }
        }

        $workflow->transition($this->purchase, Purchase::STATUS_CANCELLED);
        Livewire::test(ViewPurchase::class, ['record' => $this->purchase->getKey()])
            ->assertActionHidden('editStep')
            ->assertDontSeeHtml("mountAction('editStep'");
    }

    public function test_a_purchase_entered_as_bought_shows_its_purchase_date_and_can_be_corrected(): void
    {
        $bought = Purchase::query()->create(['supplier_id' => $this->purchase->supplier_id, 'status' => 'china_purchased', 'purchase_date' => '2026-12-10']);

        $this->assertSame('2026-12-10', $bought->stepDate('china_purchased'));
        $this->assertSame(0, $bought->statusTransitions()->count());

        app(PurchaseWorkflowService::class)->correctStep($bought, 'china_purchased', '2026-12-08');

        $this->assertSame('2026-12-08', $bought->fresh()->stepDate('china_purchased'));
        $this->assertSame(1, $bought->statusTransitions()->count());
        $this->assertSame('2026-12-10', $bought->fresh()->purchase_date->toDateString(), 'the purchase date is edited on the purchase itself');
    }

    public function test_the_shipment_day_follows_the_corrected_step_but_not_one_typed_by_hand(): void
    {
        $shipment = fn (string $tracking): Shipment => Shipment::query()->create([
            'company_id' => $this->purchase->company_id, 'purchase_id' => $this->purchase->id,
            'tracking_number' => $tracking, 'transport_mode' => 'sea', 'status' => 'booked',
        ]);
        $first = $shipment('TRK-1');
        $second = $shipment('TRK-2');
        $workflow = app(PurchaseWorkflowService::class);

        foreach (['china_purchased', 'factory_pickup', 'china_port_shipped'] as $status) {
            $workflow->transition($this->purchase, $status);
        }
        $second->update(['shipped_at' => '2026-12-11']);

        $workflow->correctStep($this->purchase, 'china_port_shipped', '2026-12-15');

        $this->assertSame('2026-12-15', $first->fresh()->shipped_at->toDateString());
        $this->assertSame('2026-12-11', $second->fresh()->shipped_at->toDateString());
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
