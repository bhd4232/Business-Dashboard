<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\MobileAppToken;
use App\Models\Product;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The website part of a product on the IMS app (owner 2026-12-12: product control from the app). */
class MobileAppOfficeWebsiteProductTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/app/office/websites/products/';

    private Company $company;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        $this->company = Company::query()->create(['name' => 'Noor', 'slug' => 'noor-'.uniqid(), 'currency' => 'BDT', 'is_active' => true]);
        $this->product = $this->inCompany(fn () => Product::query()->create(['name' => 'Inverter 5 kW', 'sku' => 'INV5', 'price' => 50000, 'sale_price' => 50000, 'stock' => 0, 'is_active' => true]));
    }

    public function test_the_website_fields_specs_and_bangla_are_read_and_saved(): void
    {
        $manager = $this->bearer($this->staffOf('manager'));
        $url = self::BASE.$this->company->id.'/'.$this->product->id;

        $this->getJson($url, $manager)
            ->assertOk()
            ->assertJsonPath('availability_mode', Product::AVAILABILITY_AUTO)
            ->assertJsonPath('show_price', true)
            ->assertJsonPath('can_update', true)
            ->assertJsonPath('specs', []);

        $this->patchJson($url, [
            'brand' => 'Growatt',
            'model_number' => 'SPF 5000',
            'availability_mode' => Product::AVAILABILITY_ON_REQUEST,
            'show_price' => false,
            'short_description' => 'Hybrid inverter',
            'short_description_bn' => 'হাইব্রিড ইনভার্টার',
            'lead_time' => '7 days',
            'meta_title' => 'Growatt 5 kW',
            'specs' => [
                ['label' => 'Power', 'label_bn' => 'ক্ষমতা', 'value' => '5 kW'],
                ['label' => 'Phase', 'value' => 'Single'],
            ],
        ], $manager)
            ->assertOk()
            ->assertJsonPath('model_number', 'SPF 5000')
            ->assertJsonPath('short_description_bn', 'হাইব্রিড ইনভার্টার')
            ->assertJsonPath('specs.0.label_bn', 'ক্ষমতা')
            ->assertJsonPath('specs.1.value', 'Single');

        $saved = $this->inCompany(fn () => Product::query()->with('specs')->find($this->product->id));
        $this->assertSame('Growatt', $saved->brand);
        $this->assertFalse($saved->showsPriceOnWebsite());
        $this->assertSame(Product::AVAILABILITY_ON_REQUEST, $saved->availability_mode);
        $this->assertSame(['Power', 'Phase'], $saved->specs->pluck('label')->all());
        $this->assertSame(50000.0, (float) $saved->price, 'the price is not touched');

        // The specs list is replaced as a whole; a field that is not sent stays.
        $this->patchJson($url, ['specs' => [['label' => 'Weight', 'value' => '12 kg']]], $manager)->assertOk();
        $saved = $this->inCompany(fn () => Product::query()->with('specs')->find($this->product->id));
        $this->assertSame(['Weight'], $saved->specs->pluck('label')->all());
        $this->assertSame('SPF 5000', $saved->model_number);

        $this->patchJson($url, ['availability_mode' => 'sometimes'], $manager)->assertStatus(422);
        $this->patchJson($url, ['specs' => [['label' => '', 'value' => 'x']]], $manager)->assertStatus(422);
    }

    public function test_gallery_pictures_are_added_and_removed_up_to_the_limit(): void
    {
        Storage::fake('public');
        $manager = $this->bearer($this->staffOf('manager')) + ['Accept' => 'application/json'];
        $url = self::BASE.$this->company->id.'/'.$this->product->id.'/gallery';

        $gallery = $this->post($url, ['picture' => UploadedFile::fake()->image('a.jpg', 800, 800)], $manager)
            ->assertOk()
            ->json('gallery');
        $this->assertCount(1, $gallery);
        $this->assertStringContainsString('products/gallery', $gallery[0]['path']);

        $this->post($url, ['remove' => $gallery[0]['path']], $manager)->assertOk()->assertJsonCount(0, 'gallery');

        $this->inCompany(fn () => Product::query()->whereKey($this->product->id)->update(['gallery_images' => json_encode(array_fill(0, 10, 'products/gallery/x.webp'))]));
        $this->post($url, ['picture' => UploadedFile::fake()->image('b.jpg')], $manager)->assertStatus(422);
    }

    public function test_a_role_without_inventory_update_can_read_but_not_change_and_another_company_is_closed(): void
    {
        $sales = $this->bearer($this->staffOf('website_sales'));
        $url = self::BASE.$this->company->id.'/'.$this->product->id;

        $this->getJson($url, $sales)->assertOk()->assertJsonPath('can_update', false);
        $this->patchJson($url, ['brand' => 'X'], $sales)->assertStatus(403);

        $other = Company::query()->create(['name' => 'Other', 'slug' => 'other-'.uniqid(), 'currency' => 'BDT', 'is_active' => true]);
        $this->getJson(self::BASE.$other->id.'/'.$this->product->id, $this->bearer($this->staffOf('manager')))->assertNotFound();
    }

    private function inCompany(callable $read): mixed
    {
        return app(CompanyContext::class)->within($this->company, $read);
    }

    /** @return array<string, string> */
    private function bearer(User $user): array
    {
        [, $plain] = MobileAppToken::issue($user, 'Test', '127.0.0.1');

        return ['Authorization' => 'Bearer '.$plain];
    }

    private function staffOf(string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->sync([$this->company->id => ['role' => $role, 'is_default' => true]]);

        return $user;
    }
}
