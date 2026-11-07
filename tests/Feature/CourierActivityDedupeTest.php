<?php

namespace Tests\Feature;

use App\Jobs\ProcessCourierWebhook;
use App\Models\Company;
use App\Models\CourierWebhookLog;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\CourierStatusLog;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\CourierService;
use App\Services\OrderActivityFeedService;
use App\Services\SteadfastCourierClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Owner request 2026-11-07: the courier is asked for a parcel's status every 30 minutes (and sends webhooks), and the
 * order's Activity must show only what is new, like the courier's own tracking page, never the same status again.
 */
class CourierActivityDedupeTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Order $order;

    private CourierBooking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Track Co', 'slug' => 'track-co', 'invoice_prefix' => 'TRK',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        $customer = Customer::query()->create(['name' => 'Rahim', 'phone' => '01711234567', 'opening_balance' => 0, 'is_active' => true]);
        $this->order = Order::query()->create([
            'customer_id' => $customer->getKey(), 'customer_name' => 'Rahim', 'status' => Order::STATUS_DRAFT, 'source' => Order::SOURCE_ADMIN,
        ]);
        $this->order->forceFill(['status' => Order::STATUS_PROCESSING])->saveQuietly();

        $provider = CourierProvider::query()->create([
            'company_id' => $this->company->id, 'name' => 'Steadfast', 'slug' => 'steadfast', 'driver' => CourierProvider::DRIVER_STEADFAST,
            'credentials' => ['api_key' => 'k', 'secret_key' => 's'], 'settings' => ['base_url' => SteadfastCourierClient::DEFAULT_BASE_URL], 'is_active' => true,
        ]);
        // One stub for the whole test (a second Http::fake() would not replace the first); it answers with whatever the courier "says" now.
        Http::fake([
            SteadfastCourierClient::DEFAULT_BASE_URL.'/status_by_trackingcode/SFR1' => fn () => Http::response(['status' => 200, 'delivery_status' => $this->courierSays]),
        ]);
        $this->booking = CourierBooking::query()->create([
            'company_id' => $this->company->id, 'courier_provider_id' => $provider->id, 'order_id' => $this->order->id,
            'tracking_id' => 'SFR1', 'provider_reference' => '188960559', 'recipient_name' => 'Rahim', 'recipient_phone' => '01711234567',
            'recipient_address' => 'Dhaka', 'cod_amount' => 500, 'status' => CourierBooking::STATUS_BOOKED, 'booked_at' => now(),
        ]);
    }

    private string $courierSays = 'pending';

    private function check(string $courierStatus): void
    {
        $this->courierSays = $courierStatus;

        app(CourierService::class)->syncSteadfastStatus($this->booking->refresh());
    }

    private function logCount(): int
    {
        return CourierStatusLog::query()->where('courier_booking_id', $this->booking->id)->count();
    }

    public function test_asking_the_courier_again_with_the_same_answer_adds_nothing(): void
    {
        $this->check('pending');
        $this->assertSame(1, $this->logCount(), 'Booked to In Transit is a real change');
        $this->assertSame('pending', $this->booking->refresh()->provider_status);

        foreach (range(1, 5) as $ignored) {
            $this->check('pending');
        }

        $this->assertSame(1, $this->logCount(), 'five more 30-minute checks, no new lines');
        $this->assertNotNull($this->booking->refresh()->last_synced_at, 'but we still note when we last asked');
    }

    public function test_a_new_courier_word_or_a_new_status_is_recorded_once(): void
    {
        $this->check('pending');
        $this->check('hold');
        $this->check('hold');

        $this->assertSame(2, $this->logCount(), 'pending then hold: the same In Transit for us, but the courier said something new');
        $this->assertSame('hold', $this->booking->refresh()->provider_status);

        $this->check('delivered');
        $this->check('delivered');

        $this->assertSame(3, $this->logCount());
        $this->assertSame(CourierBooking::STATUS_DELIVERED, $this->booking->refresh()->status);
        $this->assertSame(CourierBooking::STATUS_DELIVERED, $this->order->refresh()->delivery_status);
    }

    public function test_a_booking_from_before_the_courier_word_was_stored_does_not_repeat_a_line(): void
    {
        $this->booking->forceFill(['status' => CourierBooking::STATUS_IN_TRANSIT, 'provider_status' => null])->save();

        $this->check('pending');

        $this->assertSame(0, $this->logCount(), 'same status and no stored word: remember the word, write nothing');
        $this->assertSame('pending', $this->booking->refresh()->provider_status);
    }

    public function test_the_same_webhook_again_adds_nothing(): void
    {
        $send = function (string $status): void {
            $log = CourierWebhookLog::query()->create([
                'company_id' => $this->company->id, 'courier_provider_id' => $this->booking->courier_provider_id, 'event' => 'status-update',
                'delivery_id' => 'whk-'.uniqid(), 'payload' => ['tracking_code' => 'SFR1', 'delivery_status' => $status], 'status' => 'queued', 'attempts' => 0,
            ]);
            app(CompanyContext::class)->clear();
            (new ProcessCourierWebhook($log->getKey()))->handle(app(\App\Services\CourierManager::class), app(CourierService::class), app(CompanyContext::class));
            app(CompanyContext::class)->set($this->company);
        };

        $send('pending');
        $send('pending');
        $send('pending');
        $this->assertSame(1, $this->logCount());

        $send('delivered');
        $send('delivered');
        $this->assertSame(2, $this->logCount());
        $this->assertSame('Courier webhook: delivered', CourierStatusLog::query()->latest('id')->value('note'));
    }

    public function test_what_staff_do_is_always_recorded(): void
    {
        $service = app(CourierService::class);
        $service->updateStatus($this->booking, CourierBooking::STATUS_IN_TRANSIT, 'Marked by staff.');
        $service->updateStatus($this->booking->refresh(), CourierBooking::STATUS_IN_TRANSIT, 'Marked again by staff.');

        $this->assertSame(2, $this->logCount());
    }

    public function test_the_feed_leaves_out_repeats_already_stored_for_old_orders(): void
    {
        $log = fn (?string $from, string $to, string $note, int $minute) => CourierStatusLog::query()->create([
            'company_id' => $this->company->id, 'courier_booking_id' => $this->booking->id, 'from_status' => $from, 'to_status' => $to, 'note' => $note,
        ])->forceFill(['created_at' => now()->subHours(5)->addMinutes($minute)])->saveQuietly();

        $log(null, 'booked', 'Steadfast consignment created.', 0);
        $log('booked', 'in_transit', 'Synced from Steadfast: pending', 10);
        foreach (range(1, 8) as $i) {
            $log('in_transit', 'in_transit', 'Synced from Steadfast: pending', 10 + $i * 30);
        }
        $log('in_transit', 'in_transit', 'Synced from Steadfast: hold', 300);
        $log('in_transit', 'in_transit', 'Updated by verified courier webhook.', 301);
        $log('in_transit', 'in_transit', 'Return requested: submitted to Steadfast.', 302);

        $texts = app(OrderActivityFeedService::class)->narrate($this->order->refresh()->load('latestCourierBooking'))->pluck('text')->all();
        $courier = array_values(array_filter($texts, fn (string $text): bool => str_contains($text, 'ourier') || str_contains($text, 'Steadfast')));

        $this->assertCount(4, $courier, implode(' | ', $courier));
        $this->assertStringContainsString('Booked to In Transit (Steadfast: pending)', implode(' ', $courier));
        $this->assertStringContainsString('Steadfast update: hold.', implode(' ', $courier));
        $this->assertStringContainsString('Return requested', implode(' ', $courier));
        $this->assertStringNotContainsString('In Transit to In Transit', implode(' ', $texts));
    }

    public function test_the_feed_entries_carry_a_kind_and_tone_for_the_timeline(): void
    {
        $this->check('delivered');

        $entry = app(OrderActivityFeedService::class)->narrate($this->order->refresh()->load('latestCourierBooking'))
            ->first(fn (array $entry): bool => $entry['kind'] === 'courier');

        $this->assertSame('ok', $entry['tone']);
        $this->assertStringContainsString('Delivered', $entry['text']);
    }
}
