<?php

namespace Tests\Feature;

use App\Models\CompanyApiKey;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ProductReview;
use App\Models\StorefrontCartRecord;
use App\Models\StorefrontCustomerToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsResellerTeam;
use Tests\TestCase;

/**
 * The StorX panel's customers, unfinished orders, reviews and help links (docs/api/reseller-api.md "Customers"):
 * only the signed-in reseller's own, and an unfinished order becomes one order however often it is sent.
 */
class StorxCustomersApiTest extends TestCase
{
    use BuildsResellerTeam;
    use RefreshDatabase;

    protected string $key;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->buildTeam();
        [, $this->key] = CompanyApiKey::generate($this->company, 'StorX', null, CompanyApiKey::SCOPE_RESELLER_PORTAL);
    }

    public function test_customers_count_only_the_resellers_own_orders(): void
    {
        $fan = $this->product('Fan', wholesale: 500, price: 900);
        // One buyer, one phone: two orders through the leader, one through the member.
        $this->order($this->leader, $fan, phone: '01877886233');
        $this->deliver($this->order($this->leader, $fan, price: 950, phone: '01877886233'));
        $this->order($this->member, $fan, phone: '01877886233');

        $leader = $this->send('GET', 'customers', [], $this->token($this->leader))->assertOk()->assertJsonCount(1, 'data');
        $leader->assertJsonPath('data.0.phone', '01877886233')->assertJsonPath('data.0.orders', 2)->assertJsonPath('data.0.delivered', 1);
        $this->send('GET', 'customers', [], $this->token($this->member))->assertJsonPath('data.0.orders', 1);
        $this->send('GET', 'customers?q=0187788', [], $this->token($this->leader))->assertJsonCount(1, 'data');
        $this->send('GET', 'customers?q=nobody', [], $this->token($this->leader))->assertJsonCount(0, 'data');
    }

    public function test_unfinished_orders_are_the_resellers_own_and_one_tap_or_two_make_one_order(): void
    {
        $fan = $this->product('Fan', wholesale: 500, price: 900);
        $mine = $this->cart($this->leader, ['product_id' => $fan->getKey(), 'name' => 'Fan', 'quantity' => 2, 'price' => 900]);
        $theirs = $this->cart($this->member, ['product_id' => $fan->getKey(), 'name' => 'Fan', 'quantity' => 1, 'price' => 900]);
        $token = $this->token($this->leader);

        $this->send('GET', 'incomplete-orders', [], $token)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->getKey())->assertJsonPath('data.0.pieces', 2)->assertJsonPath('data.0.items.0.name', 'Fan');

        // Another reseller's record: not found, and left as it was.
        $this->send('POST', 'incomplete-orders/'.$theirs->getKey().'/contacted', ['contacted' => true], $token)->assertNotFound();
        $this->send('POST', 'incomplete-orders/'.$theirs->getKey().'/order', [], $token, (string) Str::uuid())->assertNotFound();
        $this->assertNull($theirs->fresh()->contacted_at);

        $this->send('POST', 'incomplete-orders/'.$mine->getKey().'/contacted', ['contacted' => true], $token)->assertOk();
        $this->assertNotNull($mine->fresh()->contacted_at);

        $key = (string) Str::uuid();
        $number = $this->send('POST', 'incomplete-orders/'.$mine->getKey().'/order', [], $token, $key)->assertCreated()->json('data.number');
        $this->send('POST', 'incomplete-orders/'.$mine->getKey().'/order', [], $token, $key)->assertOk()->assertJsonPath('data.number', $number);
        // A new key is refused by the service's own guard.
        $this->send('POST', 'incomplete-orders/'.$mine->getKey().'/order', [], $token, (string) Str::uuid())->assertStatus(422)->assertJsonValidationErrors('incomplete_order');

        $this->assertSame(1, Order::query()->where('reseller_customer_id', $this->leader->getKey())->count());
        $this->assertSame(StorefrontCartRecord::STATUS_CONVERTED, $mine->fresh()->status);
        $this->send('GET', 'incomplete-orders', [], $token)->assertJsonCount(0, 'data');
    }

    public function test_reviews_are_of_the_resellers_orders_only_and_rejected_ones_are_hidden(): void
    {
        $fan = $this->product('Fan', wholesale: 500, price: 900);
        $own = $this->order($this->leader, $fan);
        $other = $this->order($this->member, $fan, phone: '01877886299');
        foreach ([[$own, 'Great fan', ProductReview::STATUS_APPROVED], [$own, 'Bad words', ProductReview::STATUS_REJECTED], [$other, 'Member buyer', ProductReview::STATUS_APPROVED]] as [$order, $comment, $status]) {
            ProductReview::query()->create(['company_id' => $this->company->getKey(), 'product_id' => $fan->getKey(), 'order_id' => $order->getKey(), 'customer_name' => 'Buyer', 'rating' => 5, 'comment' => $comment, 'status' => $status]);
        }

        $reviews = $this->send('GET', 'reviews', [], $this->token($this->leader))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.comment', 'Great fan');
        $this->assertStringNotContainsString('Member buyer', $reviews->getContent());
    }

    public function test_help_gives_only_web_links(): void
    {
        $this->settings(['reseller_training_links' => [['title' => 'How to post', 'url' => 'https://example.test/video'], ['title' => 'Bad', 'url' => 'javascript:alert(1)']]]);

        $this->send('GET', 'help', [], $this->token($this->member))->assertOk()
            ->assertJsonCount(1, 'data.training')->assertJsonPath('data.training.0.url', 'https://example.test/video');
    }

    /** @param  array<string, mixed>  $item */
    protected function cart(Customer $reseller, array $item): StorefrontCartRecord
    {
        return StorefrontCartRecord::query()->create([
            'company_id' => $this->company->getKey(), 'reseller_customer_id' => $reseller->getKey(), 'session_id' => Str::random(20),
            'phone' => '01899000'.random_int(100, 999), 'customer_name' => 'Cart Buyer', 'address' => 'House 9, Mirpur 10, Dhaka',
            'items' => [$item], 'subtotal' => $item['price'] * $item['quantity'], 'status' => StorefrontCartRecord::STATUS_CHECKOUT_STARTED, 'last_activity_at' => now(),
        ]);
    }

    protected function token(Customer $customer): string
    {
        return StorefrontCustomerToken::issue($customer)[1];
    }

    protected function send(string $method, string $path, array $body = [], ?string $token = null, ?string $key = null): TestResponse
    {
        return $this->json($method, '/api/v1/reseller/'.$path, $body, array_filter([
            'Authorization' => 'Bearer '.$this->key, 'X-Customer-Token' => $token, 'Idempotency-Key' => $key, 'X-Locale' => 'en',
        ]));
    }
}
