<?php

namespace Tests\Feature;

use App\Models\CompanyApiKey;
use App\Models\Customer;
use App\Models\Order;
use App\Models\StorefrontCustomerToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsResellerTeam;
use Tests\TestCase;

/** Orders from a CSV file in the StorX panel (docs/api/reseller-api.md "Placing an order"): the portal's import rules. */
class StorxOrderImportApiTest extends TestCase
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

    public function test_the_template_is_the_column_names_only(): void
    {
        $file = $this->send('GET', 'orders/import/template', [], $this->token($this->leader))->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertSame("\xEF\xBB\xBFname,phone,address,sku,quantity,price,note\n", $file->getContent());
    }

    public function test_a_file_makes_its_orders_once_and_a_wrong_row_makes_none(): void
    {
        $fan = $this->product('Fan', wholesale: 500, price: 900);
        $kettle = $this->product('Kettle', wholesale: 400, price: 800);
        $lamp = $this->product('Lamp', wholesale: 300, price: 600, resellers: [$this->member]);
        $token = $this->token($this->leader);

        $wrong = "name,phone,address,sku,quantity,price,note\nRina,01811000001,\"House 1, Mirpur, Dhaka\",{$fan->sku},1,,\nSumi,01811000002,\"House 2, Mirpur, Dhaka\",{$lamp->sku},1,,\n";
        $this->upload($wrong, $token)->assertStatus(422)->assertJsonValidationErrors('file');
        $this->assertSame(0, Order::query()->count());

        $good = "name,phone,address,sku,quantity,price,note\nRina,01811000001,\"House 1, Mirpur, Dhaka\",{$fan->sku},1,,\nRina,01811000001,\"House 1, Mirpur, Dhaka\",{$kettle->sku},1,850,\nSumi,01811000002,\"House 2, Mirpur, Dhaka\",{$fan->sku},2,,\n";
        $key = (string) Str::uuid();
        $this->upload($good, $token, $key)->assertCreated()->assertJsonPath('data.orders', 2);
        // A second tap with the same key gets the first answer; the same file with a new key is refused.
        $this->upload($good, $token, $key)->assertOk()->assertJsonPath('data.orders', 2);
        $this->upload($good, $token)->assertStatus(422)->assertJsonValidationErrors('file');

        $this->assertSame(2, Order::query()->where('reseller_customer_id', $this->leader->getKey())->count());
        $this->assertSame(0, Order::query()->where('reseller_customer_id', $this->member->getKey())->count());
    }

    protected function upload(string $contents, string $token, ?string $key = null): TestResponse
    {
        return $this->withHeaders(array_filter(['Authorization' => 'Bearer '.$this->key, 'X-Customer-Token' => $token, 'Idempotency-Key' => $key ?? (string) Str::uuid(), 'X-Locale' => 'en', 'Accept' => 'application/json']))
            ->post('/api/v1/reseller/orders/import', ['file' => UploadedFile::fake()->createWithContent('orders.csv', $contents)]);
    }

    protected function token(Customer $customer): string
    {
        return StorefrontCustomerToken::issue($customer)[1];
    }

    protected function send(string $method, string $path, array $body = [], ?string $token = null): TestResponse
    {
        return $this->json($method, '/api/v1/reseller/'.$path, $body, array_filter(['Authorization' => 'Bearer '.$this->key, 'X-Customer-Token' => $token, 'X-Locale' => 'en']));
    }
}
