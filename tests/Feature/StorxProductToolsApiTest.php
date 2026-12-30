<?php

namespace Tests\Feature;

use App\Models\CompanyApiKey;
use App\Models\Customer;
use App\Models\ResellerProduct;
use App\Models\StorefrontCustomerToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsResellerTeam;
use Tests\TestCase;

/** The StorX panel's many-prices-at-once and photo download (docs/api/reseller-api.md "Products"). */
class StorxProductToolsApiTest extends TestCase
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

    public function test_many_prices_at_once_follow_the_suggested_price_and_never_go_below_cost(): void
    {
        $fan = $this->product('Fan', wholesale: 500, price: 900);
        $lamp = $this->product('Lamp', wholesale: 800, price: 900);
        $notMine = $this->product('Kettle', wholesale: 300, price: 600, resellers: [$this->member]);
        $token = $this->token($this->leader);

        $this->send('POST', 'products/prices', ['products' => [$fan->getKey(), $lamp->getKey(), $notMine->getKey()], 'percent' => -20], $token)
            ->assertOk()->assertJsonPath('data.updated', 2)->assertJsonPath('data.skipped', 1);

        // 900 - 20% = 720 for the fan; the lamp's 720 would be under its cost of 800, so it stays at 800.
        $this->assertEquals(720, $this->pick($this->leader, $fan)->price);
        $this->assertEquals(800, $this->pick($this->leader, $lamp)->price);
        // The member's own prices are not touched by the leader's call.
        $this->assertNull($this->pick($this->member, $fan)->price);
        $this->assertNull($this->pick($this->member, $notMine)->price);

        $this->send('POST', 'products/prices', ['products' => [$fan->getKey()], 'percent' => 5000], $token)->assertStatus(422)->assertJsonValidationErrors('percent');
    }

    public function test_photos_come_as_a_zip_for_products_the_reseller_can_offer_only(): void
    {
        Storage::fake('public');
        $fan = $this->product('Fan', wholesale: 500, price: 900);
        $path = "companies/{$this->company->storage_key}/public/products/fan.jpg";
        Storage::disk('public')->put($path, 'fan-bytes');
        $fan->update(['image' => $path, 'gallery_images' => []]);
        $hidden = $this->product('Hidden', wholesale: 500, price: 900);
        $hidden->update(['is_active' => false, 'image' => $path]);
        $token = $this->token($this->leader);

        $zip = $this->send('GET', 'products/'.$fan->getKey().'/photos', [], $token)->assertOk()->assertHeader('Content-Type', 'application/zip');
        $file = tempnam(sys_get_temp_dir(), 'storx-zip-');
        file_put_contents($file, $zip->getContent());
        $archive = new \ZipArchive;
        $this->assertTrue($archive->open($file) === true);
        $this->assertSame(1, $archive->numFiles);
        $archive->close();
        @unlink($file);

        $this->send('GET', 'products/'.$hidden->getKey().'/photos', [], $token)->assertNotFound();
        $this->send('GET', 'products/'.$this->product('No photo', wholesale: 500)->getKey().'/photos', [], $token)->assertNotFound();
    }

    protected function pick(Customer $reseller, $product): ResellerProduct
    {
        return ResellerProduct::query()->where('customer_id', $reseller->getKey())->where('product_id', $product->getKey())->sole();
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
