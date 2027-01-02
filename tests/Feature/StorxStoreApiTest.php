<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\Customer;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ResellerProduct;
use App\Models\ResellerStaff;
use App\Models\StockMovement;
use App\Models\StorefrontCustomerToken;
use App\Models\StorefrontPayment;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Support\ResellerHeroSlides;
use App\Support\StorefrontApi\Signing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** /api/v1/reseller/store* (setting a store up) and /api/v1/stores/{label}/* (the store itself). */
class StorxStoreApiTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected Customer $reseller;

    protected string $key;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->company, $this->key] = $this->makeCompany('hidden-supplier');
        $this->reseller = $this->makeReseller('01711000001');
        Queue::fake();
    }

    // ------------------------------------------------------------------ setting up

    public function test_the_name_and_address_are_chosen_once(): void
    {
        $token = $this->token();
        $this->panel('GET', 'store', [], $token)->assertOk()->assertJsonPath('data.label', null)->assertJsonPath('data.missing', ['name', 'about', 'contact', 'address']);

        foreach (['ab', 'Rahim', 'a--b', '-rahim', 'bkash', 'app', 'zamzam'] as $bad) {
            $this->panel('GET', 'store/label?label='.$bad, [], $token)->assertOk()->assertJsonPath('data.free', false);
            $this->panel('POST', 'store/name', ['name' => 'Rahim Store', 'label' => $bad], $token)->assertStatus(422)->assertJsonValidationErrors('label');
        }

        $this->panel('POST', 'store/name', ['name' => 'Rahim Store', 'label' => 'rahim-store'], $token)->assertOk()->assertJsonPath('data.label', 'rahim-store')->assertJsonPath('data.name', 'Rahim Store');
        $this->panel('POST', 'store/name', ['name' => 'Other', 'label' => 'other'], $token)->assertStatus(409)->assertJsonPath('error', 'name_already_set');
        $this->panel('GET', 'me', [], $token)->assertJsonPath('data.store_label', 'rahim-store');
        $this->assertSame('Rahim Store', $this->reseller->fresh()->reseller_store_name);
    }

    public function test_an_address_is_unique_across_companies(): void
    {
        $this->open('rahim');
        [$other, $otherKey] = $this->makeCompany('second-co');
        $reseller = $this->makeReseller('01711000005', $other);

        $this->json('POST', '/api/v1/reseller/store/name', ['name' => 'Rahim', 'label' => 'rahim'], [
            'Authorization' => 'Bearer '.$otherKey, 'X-Customer-Token' => $this->token($reseller),
        ])->assertStatus(422)->assertJsonValidationErrors('label');
        $this->json('GET', '/api/v1/stores/rahim', [], ['Authorization' => 'Bearer '.$otherKey])->assertNotFound();
    }

    public function test_the_details_are_saved_and_only_the_owner_may(): void
    {
        $this->open();
        $token = $this->token();
        $this->panel('PATCH', 'store', ['brand' => '#0b8457', 'about' => ' Good things ', 'phone' => '01711000001', 'address' => 'Mirpur, Dhaka'], $token)->assertOk()
            ->assertJsonPath('data.brand', '#0B8457')->assertJsonPath('data.about', 'Good things')->assertJsonPath('data.missing', []);
        // What is not sent stays.
        $this->panel('PATCH', 'store', ['tagline' => 'Every day'], $token)->assertOk()->assertJsonPath('data.about', 'Good things');
        $this->panel('PATCH', 'store', ['brand' => 'red;}', 'facebook' => 'javascript:alert(1)'], $token)->assertStatus(422)->assertJsonValidationErrors(['brand', 'facebook']);

        $staff = $this->makeReseller('01711000009', status: null);
        (new ResellerStaff)->forceFill(['company_id' => $this->company->getKey(), 'reseller_customer_id' => $this->reseller->getKey(), 'customer_id' => $staff->getKey(), 'is_active' => true])->save();
        $this->panel('PATCH', 'store', ['about' => 'x'], $this->token($staff))->assertForbidden();
        $this->panel('GET', 'store', [], $this->token($staff))->assertForbidden();
    }

    public function test_a_logo_is_a_real_picture(): void
    {
        Storage::fake('public');
        $token = $this->token();
        $send = fn (UploadedFile $file): TestResponse => $this->post('/api/v1/reseller/store/logo', ['logo' => $file], ['Authorization' => 'Bearer '.$this->key, 'X-Customer-Token' => $token, 'Accept' => 'application/json']);

        $send(UploadedFile::fake()->createWithContent('logo.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'))->assertStatus(422);
        // A full address: the store is on another host than the ERP.
        $this->assertStringStartsWith('http', $send(UploadedFile::fake()->image('logo.png', 300, 100))->assertOk()->json('data.logo'));
        $this->assertStringEndsWith('.webp', $this->reseller->fresh()->reseller_logo);
        $this->panel('DELETE', 'store/logo', [], $token)->assertOk()->assertJsonPath('data.logo', null);
    }

    // ------------------------------------------------------------------ the store

    public function test_a_store_shows_only_its_own_products_at_its_own_prices_and_nothing_of_the_company(): void
    {
        $this->open();
        $ring = $this->pick('Ring', tier: 300, price: 450, own: 520);
        $this->product('Lamp', tier: 100, price: 200);
        $lipstick = $this->lipstick();

        $list = $this->store('GET', 'products')->assertOk()->assertJsonPath('total', 2);
        $rows = collect($list->json('data'))->keyBy('name');
        $this->assertEquals(520, $rows['Ring']['price']);
        $this->assertNull($rows['Ring']['old_price']);
        // The variation nobody set a price for is not sold at the wholesale rate; the others start at 120.
        $this->assertEquals(120, $rows['Lipstick']['price']);
        $detail = $this->store('GET', 'products/'.$lipstick->slug)->assertOk()->assertJsonCount(2, 'data.options')->assertJsonPath('data.related.0.name', 'Ring');

        $all = $list->getContent().$detail->getContent()
            .$this->store('GET', 'products/'.$ring->slug)->assertOk()->getContent()
            .$this->store('GET', '')->assertOk()->assertJsonPath('data.ready', false)->getContent()
            .$this->store('GET', 'pages/about')->assertOk()->getContent()
            .$this->store('GET', 'pages/privacy')->assertOk()->getContent();
        foreach (['hidden-supplier', 'Hidden', 'cost', 'tier', 'wholesale', 'base_price', 'profit', '310', '"stock"'] as $secret) {
            $this->assertStringNotContainsString($secret, $all, $secret);
        }

        $this->store('GET', 'products/lamp')->assertNotFound();
        $this->store('GET', 'pages/secret')->assertNotFound();
    }

    public function test_the_companys_own_offer_does_not_change_a_resellers_price(): void
    {
        $this->open();
        $ring = $this->pick('Ring', tier: 300, price: 450, own: 520);
        $offer = Offer::query()->create(['company_id' => $this->company->getKey(), 'title' => 'Flash', 'slug' => 'flash', 'type' => Offer::TYPE_COLLECTION, 'collection_kind' => Offer::KIND_FLASH_SALE, 'status' => Offer::STATUS_PUBLISHED, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);
        $offer->items()->create(['company_id' => $this->company->getKey(), 'product_id' => $ring->getKey(), 'deal_price' => 100]);
        $ring->forceFill(['show_price' => false, 'moq' => 10])->save();

        $this->store('POST', 'quote', ['items' => [['slug' => $ring->slug, 'quantity' => 1]]])->assertOk()
            ->assertJsonPath('data.issues', [])->assertJsonPath('data.lines.0.price', 520)->assertJsonPath('data.total', null);
    }

    public function test_a_store_is_closed_when_the_reseller_or_the_module_is_switched_off(): void
    {
        $this->open();
        $this->reseller->forceFill(['reseller_banner_image' => 'banners/a.webp'])->save();
        $this->assertStringStartsWith('http', $this->store('GET', '')->assertOk()->json('data.banner'));
        $this->json('GET', '/api/v1/stores/shop', [])->assertUnauthorized();
        $this->store('GET', '', label: 'nobody')->assertNotFound();

        $this->reseller->forceFill(['reseller_status' => 'rejected'])->save();
        $this->store('GET', '')->assertNotFound()->assertJsonPath('error', 'store_not_found');
        $this->reseller->forceFill(['reseller_status' => 'approved'])->save();
        $this->company->forceFill(['reseller_module_enabled' => false])->save();
        $this->store('GET', '')->assertNotFound();
    }

    // ------------------------------------------------------------------ checkout

    public function test_an_order_is_the_quoted_total_goes_to_the_reseller_and_is_made_once(): void
    {
        $this->open();
        $ring = $this->pick('Ring', tier: 300, price: 450, own: 520);
        $items = [['slug' => $ring->slug, 'quantity' => 2]];
        $quote = $this->store('POST', 'quote', ['items' => $items, 'address' => 'House 1, Mirpur, Dhaka'])->assertOk()->json('data');
        $this->assertEquals(['inside', 1040, 1040 + $quote['delivery']], [$quote['area'], $quote['subtotal'], $quote['total']]);

        $body = $this->checkoutBody($items, $quote['total']);
        $this->store('POST', 'checkout', $body)->assertStatus(422)->assertJsonPath('error', 'idempotency_key_required');
        $key = (string) Str::uuid();
        $placed = $this->store('POST', 'checkout', $body, $key)->assertCreated()->assertJsonPath('data.status', 'placed')->json('data');
        $this->store('POST', 'checkout', $body, $key)->assertOk()->assertJsonPath('data.number', $placed['number']);

        $this->assertSame(1, Order::query()->count());
        $order = Order::query()->with('items')->sole();
        $this->assertSame($this->reseller->getKey(), (int) $order->reseller_customer_id);
        $this->assertEquals([310, 520], [(float) $order->items[0]->reseller_base_price, (float) $order->items[0]->unit_price]);
        $this->assertEquals($quote['total'], (float) $order->total_amount);
        $this->assertEquals(420, (float) $order->resellerCommission->amount);

        $page = $this->store('GET', 'orders/'.$placed['number'].'?token='.$placed['token'])->assertOk();
        $this->assertEquals($quote['total'], $page->json('data.total'));
        $this->assertStringNotContainsString('310', $page->getContent());
        $this->store('GET', 'orders/'.$placed['number'].'?token=wrong')->assertNotFound();

        $this->makeReseller('01711000007')->forceFill(['storx_label' => 'other'])->save();
        $this->store('GET', 'orders/'.$placed['number'].'?token='.$placed['token'], label: 'other')->assertNotFound();
    }

    public function test_the_same_order_again_is_answered_with_the_first_one_in_this_store_only(): void
    {
        $this->open();
        $ring = $this->pick('Ring', tier: 300, price: 450);
        $body = $this->checkoutBody([['slug' => $ring->slug, 'quantity' => 1]], 520);
        $number = $this->store('POST', 'checkout', $body, (string) Str::uuid())->assertCreated()->assertJsonPath('data.repeated', false)->json('data.number');

        // A new Idempotency-Key: the page was opened again, not sent again.
        $again = $this->store('POST', 'checkout', $body, (string) Str::uuid())->assertOk()
            ->assertJsonPath('data.repeated', true)->assertJsonPath('data.number', $number)->json('data');
        $this->store('GET', 'orders/'.$number.'?token='.$again['token'])->assertOk();
        $this->assertSame(1, Order::query()->count());

        // The same basket in another reseller's store is that reseller's order.
        $other = $this->makeReseller('01711000007');
        $other->forceFill(['storx_label' => 'other'])->save();
        ResellerProduct::query()->create(['customer_id' => $other->getKey(), 'product_id' => $ring->getKey(), 'is_active' => true]);
        $urls = ['return_url' => 'https://other.storx.cc/order/payment', 'cancel_url' => 'https://other.storx.cc/checkout'];
        $this->store('POST', 'checkout', $urls + $body, (string) Str::uuid(), 'other')->assertCreated()->assertJsonPath('data.repeated', false);
        $this->assertSame(1, Order::query()->where('reseller_customer_id', $other->getKey())->count());
    }

    public function test_a_buyer_with_an_account_keeps_it_and_the_order_keeps_what_was_typed(): void
    {
        $this->open();
        $buyer = $this->makeReseller('01722000009', status: null);
        $buyer->forceFill(['name' => 'Account Owner', 'address' => 'Own house'])->save();
        $ring = $this->pick('Ring', tier: 300, price: 450);

        $this->store('POST', 'checkout', $this->checkoutBody([['slug' => $ring->slug, 'quantity' => 1]], 520), (string) Str::uuid())->assertCreated();

        $order = Order::query()->sole();
        $this->assertSame([$buyer->getKey(), 'Buyer', 'House 1, Mirpur, Dhaka'], [(int) $order->customer_id, $order->deliveryName(), $order->deliveryAddress()]);
        $this->assertSame(['Account Owner', 'Own house'], [$buyer->fresh()->name, $buyer->fresh()->address]);
    }

    public function test_a_changed_cart_or_total_is_shown_before_an_order_is_made(): void
    {
        $this->open();
        $ring = $this->pick('Ring', tier: 300, price: 450);
        $lamp = $this->product('Lamp', tier: 100, price: 200);
        $items = [['slug' => $ring->slug, 'quantity' => 1]];

        $this->store('POST', 'checkout', $this->checkoutBody($items, 1), (string) Str::uuid())->assertStatus(409)->assertJsonPath('error', 'price_changed')->assertJsonPath('quote.subtotal', 450);
        $this->store('POST', 'checkout', $this->checkoutBody([...$items, ['slug' => $lamp->slug, 'quantity' => 1]], 1), (string) Str::uuid())
            ->assertStatus(409)->assertJsonPath('error', 'cart_changed')->assertJsonPath('quote.issues.0.code', 'unavailable');
        $this->store('POST', 'quote', ['items' => [['slug' => $ring->slug, 'quantity' => 99]]])->assertJsonPath('data.issues.0.code', 'quantity_adjusted')->assertJsonPath('data.issues.0.quantity', 20);
        $lipstick = $this->lipstick();
        $unpriced = $lipstick->variants()->where('sku', 'LIP-3')->sole();
        $this->store('POST', 'quote', ['items' => [['slug' => $lipstick->slug, 'quantity' => 1, 'variant_id' => $unpriced->getKey()]]])->assertJsonPath('data.issues.0.code', 'unavailable');
        $this->assertSame(0, Order::query()->count());
    }

    public function test_the_payment_page_may_return_to_this_store_only(): void
    {
        $this->open();
        $ring = $this->pick('Ring', tier: 300, price: 450);
        $body = $this->checkoutBody([['slug' => $ring->slug, 'quantity' => 1]], 520);

        foreach (['https://evil.example/x', 'https://other.storx.cc/x', 'http://shop.storx.cc/x', 'https://shop.storx.cc.evil.example/x', 'https://shop.storx.cc@evil.example/x'] as $bad) {
            $this->store('POST', 'checkout', ['return_url' => $bad] + $body, (string) Str::uuid())->assertStatus(422)->assertJsonValidationErrors('return_url');
        }
        $this->store('POST', 'checkout', $body, (string) Str::uuid())->assertCreated();
    }

    public function test_a_refusal_does_not_give_the_companys_number(): void
    {
        $this->open();
        $ring = $this->pick('Ring', tier: 300, price: 450);
        $this->company->storefrontSetting->forceFill(['checkout_policy_mode' => StorefrontSetting::CHECKOUT_POLICY_ENFORCE, 'checkout_order_limit_enabled' => true, 'checkout_policy_contact_phone' => '01999999999'])->save();
        $body = $this->checkoutBody([['slug' => $ring->slug, 'quantity' => 1]], 520);
        $this->store('POST', 'checkout', $body, (string) Str::uuid())->assertCreated();

        // Another quantity: the very same order again is answered with the first one instead.
        $body = $this->checkoutBody([['slug' => $ring->slug, 'quantity' => 2]], 970);
        $answer = $this->store('POST', 'checkout', $body, (string) Str::uuid())->assertStatus(422)->assertJsonPath('error', 'order_refused');
        $this->assertStringNotContainsString('01999999999', $answer->getContent());
        $this->assertSame(1, Order::query()->count());
    }

    public function test_an_order_paid_online_is_made_after_the_payment_and_goes_to_the_reseller(): void
    {
        $this->open();
        $ring = $this->pick('Ring', tier: 300, price: 450);
        $this->company->storefrontSetting->forceFill([
            'online_payment_enabled' => true, 'online_payment_gateway' => 'paystation', 'payment_credentials' => ['paystation_merchant_id' => 'test-mid', 'paystation_password' => 'test-pass'],
            'new_customer_delivery_advance_enabled' => true, 'reseller_store_advance_enabled' => true,
        ])->save();
        Http::fake([
            'api.paystation.com.bd/grant-token' => Http::response(['status_code' => '200', 'status' => 'success', 'token' => 'tok-abc']),
            'api.paystation.com.bd/create-payment' => Http::response(['status_code' => 200, 'status' => 'success', 'payment_url' => 'https://pay.paystation.com.bd/checkout/x']),
            'api.paystation.com.bd/*transaction*' => Http::response(['status_code' => 200, 'status' => 'success', 'trx_status' => 'Success', 'payment_amount' => '70', 'trx_id' => 'PS-1', 'payment_method' => 'bkash']),
        ]);

        $this->store('POST', 'checkout', $this->checkoutBody([['slug' => $ring->slug, 'quantity' => 1]], 520), (string) Str::uuid())->assertOk()
            ->assertJsonPath('data.status', 'payment_required')->assertJsonPath('data.amount', 70);
        $this->assertSame(0, Order::query()->count());
        Http::assertSent(fn ($request): bool => ! str_contains($request->url(), '/create-payment') || str_starts_with((string) $request['callback_url'], 'https://shop.storx.cc/order/payment?payment='));

        $payment = StorefrontPayment::query()->sole();
        $path = 'payments/'.$payment->getKey().'/finalize';
        $ref = ['ref' => Signing::paymentRef($payment)];
        $this->makeReseller('01711000007')->forceFill(['storx_label' => 'other'])->save();
        $this->store('POST', $path, $ref, label: 'other')->assertNotFound();
        $this->store('POST', $path, ['ref' => 'wrong'])->assertNotFound();
        $number = $this->store('POST', $path, $ref)->assertOk()->json('data.number');
        $this->store('POST', $path, $ref)->assertOk()->assertJsonPath('data.number', $number);

        $order = Order::query()->with('items')->sole();
        $this->assertSame($this->reseller->getKey(), (int) $order->reseller_customer_id);
        $this->assertEquals([310, 70], [(float) $order->items[0]->reseller_base_price, (float) $order->paid_amount]);
    }

    public function test_a_banner_and_tracking_ids_are_set_but_never_code(): void
    {
        Storage::fake('public');
        $token = $this->token();
        $send = fn (UploadedFile $file): TestResponse => $this->post('/api/v1/reseller/store/banner', ['banner' => $file], ['Authorization' => 'Bearer '.$this->key, 'X-Customer-Token' => $token, 'Accept' => 'application/json']);
        $send(UploadedFile::fake()->createWithContent('b.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'))->assertStatus(422)->assertJsonValidationErrors('banner');
        $this->assertStringStartsWith('http', $send(UploadedFile::fake()->image('banner.png', 1200, 400))->assertOk()->json('data.banner'));

        foreach ([['ga' => '<script>alert(1)</script>'], ['ga' => 'UA-1234'], ['meta_pixel' => "1234567');alert(1);//"], ['meta_pixel' => 'abc']] as $bad) {
            $this->panel('PATCH', 'store', $bad, $token)->assertStatus(422)->assertJsonValidationErrors(array_keys($bad));
        }
        $this->panel('PATCH', 'store', ['ga' => 'g-abc123xyz', 'meta_pixel' => '123456789012345'], $token)->assertOk()
            ->assertJsonPath('data.ga', 'G-ABC123XYZ')->assertJsonPath('data.meta_pixel', '123456789012345');

        $this->open();
        $this->store('GET', '')->assertOk()->assertJsonPath('data.tracking', ['ga' => 'G-ABC123XYZ', 'meta' => '123456789012345', 'consent_required' => false])
            ->assertJsonPath('data.banner', fn ($url): bool => str_starts_with((string) $url, 'http'));

        // An id saved some other way that has not their shape is never handed to a store page.
        $this->reseller->forceFill(['reseller_meta_pixel_id' => '1"><script>'])->save();
        $this->store('GET', '')->assertJsonPath('data.tracking.meta', null);

        $this->panel('DELETE', 'store/banner', [], $token)->assertOk()->assertJsonPath('data.banner', null);
    }

    public function test_the_top_slides_are_the_resellers_own_pictures_in_their_order(): void
    {
        Storage::fake('public');
        $token = $this->token();
        $add = fn (UploadedFile $file, ?string $as = null): TestResponse => $this->post('/api/v1/reseller/store/slides', ['image' => $file], [
            'Authorization' => 'Bearer '.$this->key, 'X-Customer-Token' => $as ?? $token, 'Accept' => 'application/json',
        ]);

        // The older single banner is the first slide; it stays a slide when another is added.
        $this->reseller->forceFill(['reseller_banner_image' => 'banners/old.webp'])->save();
        $this->panel('GET', 'store', [], $token)->assertOk()->assertJsonCount(1, 'data.slides')->assertJsonPath('data.slides.0.id', 'banner');

        $add(UploadedFile::fake()->createWithContent('s.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'))->assertStatus(422)->assertJsonValidationErrors('image');
        $slides = $add(UploadedFile::fake()->image('one.png', 1600, 800))->assertOk()->json('data.slides');
        $this->assertSame('banner', $slides[0]['id']);
        $this->assertStringStartsWith('http', $slides[1]['image']);
        $this->assertNull($slides[1]['link']);
        $new = $slides[1]['id'];

        // A tap goes to all products or a category; nothing else is taken.
        foreach (['https://evil.test', 'javascript:alert(1)', 'category:', 'category:a b'] as $bad) {
            $this->panel('PATCH', 'store/slides/'.$new, ['link' => $bad], $token)->assertStatus(422)->assertJsonValidationErrors('link');
        }
        $this->panel('PATCH', 'store/slides/'.$new, ['link' => 'category:gift'], $token)->assertOk()->assertJsonPath('data.slides.1.link', 'category:gift');
        $this->panel('PATCH', 'store/slides/nope', ['link' => null], $token)->assertNotFound();

        $this->panel('POST', 'store/slides/order', ['ids' => [$new]], $token)->assertStatus(422)->assertJsonValidationErrors('ids');
        $this->panel('POST', 'store/slides/order', ['ids' => [$new, 'banner']], $token)->assertOk()->assertJsonPath('data.slides.0.id', $new)->assertJsonPath('data.slides.1.id', 'banner');

        // Five at most.
        foreach (range(1, 3) as $n) {
            $add(UploadedFile::fake()->image($n.'.png', 1600, 800))->assertOk();
        }
        $add(UploadedFile::fake()->image('6.png', 1600, 800))->assertStatus(422)->assertJsonValidationErrors('image');

        // The store shows the pictures in that order; a category the store does not show sends to all products.
        $this->open();
        $shown = $this->store('GET', '')->assertOk()->assertJsonCount(5, 'data.slides')->json('data.slides');
        $this->assertSame(['image', 'link'], array_keys($shown[0]));
        $this->assertNull($shown[0]['link']);

        // Removing the old banner's slide empties the banner too, so it never comes back.
        $this->panel('DELETE', 'store/slides/banner', [], $token)->assertOk()->assertJsonCount(4, 'data.slides');
        $this->assertNull($this->reseller->fresh()->reseller_banner_image);

        // Another reseller neither sees nor changes them.
        $other = $this->token($this->makeReseller('01711000009'));
        $this->panel('GET', 'store', [], $other)->assertOk()->assertJsonCount(0, 'data.slides');
        $this->panel('DELETE', 'store/slides/'.$new, [], $other)->assertNotFound();
        $this->assertCount(4, $this->reseller->fresh()->reseller_hero_slides);
    }

    public function test_a_banner_set_on_the_old_portal_stays_when_the_slides_change(): void
    {
        $token = $this->token();
        $this->reseller->forceFill(['reseller_hero_slides' => [
            ['id' => 'a1', 'image' => 'slides/a.webp', 'link' => null],
            ['id' => 'b2', 'image' => 'slides/b.webp', 'link' => null],
        ]])->save();
        // Set afterwards on the old portal's My Store page, which still writes the column.
        $this->reseller->forceFill(['reseller_banner_image' => 'banners/new.webp'])->save();

        $this->panel('PATCH', 'store/slides/a1', ['link' => 'category:fans'], $token)->assertOk();
        $this->panel('POST', 'store/slides/order', ['ids' => ['b2', 'a1']], $token)->assertOk();
        $this->panel('DELETE', 'store/slides/b2', [], $token)->assertOk()->assertJsonCount(1, 'data.slides');

        $this->assertSame('banners/new.webp', $this->reseller->fresh()->reseller_banner_image);
    }

    public function test_a_banner_saved_on_the_old_portal_in_the_same_instant_stays(): void
    {
        $this->reseller->forceFill(['reseller_hero_slides' => null, 'reseller_banner_image' => 'banners/old.webp'])->save();
        $loaded = $this->reseller->fresh();
        // The old portal saves a new banner after this request has read the reseller, before it writes.
        Customer::query()->whereKey($loaded->getKey())->update(['reseller_banner_image' => 'banners/new.webp']);

        ResellerHeroSlides::save($loaded, []);

        $this->assertSame('banners/new.webp', $this->reseller->fresh()->reseller_banner_image);
        $this->assertSame([], $this->reseller->fresh()->reseller_hero_slides);
    }

    public function test_a_slide_links_to_a_category_only_while_the_store_shows_it(): void
    {
        $this->open();
        $product = $this->pick('Fan', tier: 300, price: 400);
        $category = Category::query()->create(['company_id' => $this->company->getKey(), 'name' => 'Fans', 'slug' => 'fans', 'is_active' => true]);
        $product->forceFill(['category_id' => $category->getKey()])->save();
        $this->reseller->forceFill(['reseller_hero_slides' => [
            ['id' => 'a1', 'image' => 'slides/a.webp', 'link' => 'category:fans'],
            ['id' => 'b2', 'image' => 'slides/b.webp', 'link' => 'category:gone'],
        ]])->save();

        $this->store('GET', '')->assertOk()->assertJsonPath('data.slides.0.link', 'category:fans')->assertJsonPath('data.slides.1.link', null);
    }

    public function test_a_banner_is_kept_wide_enough_for_a_large_screen_and_a_logo_small(): void
    {
        Storage::fake('public');
        $token = $this->token();
        $width = function (string $field, string $column) use ($token): int {
            $this->post('/api/v1/reseller/store/'.$field, [$field => UploadedFile::fake()->image($field.'.png', 3000, 1000)], ['Authorization' => 'Bearer '.$this->key, 'X-Customer-Token' => $token, 'Accept' => 'application/json'])->assertOk();

            return getimagesizefromstring(Storage::disk('public')->get($this->reseller->fresh()->{$column}))[0];
        };

        $this->assertSame(1600, $width('banner', 'reseller_banner_image'));
        $this->assertSame(800, $width('logo', 'reseller_logo'));
    }

    public function test_own_pages_are_plain_text_and_only_the_resellers_own(): void
    {
        $this->open();
        $token = $this->token();
        $this->panel('POST', 'store/pages', ['title' => 'About', 'content' => 'x'], $token)->assertStatus(422)->assertJsonValidationErrors('title');
        $id = $this->panel('POST', 'store/pages', ['title' => 'Delivery information', 'content' => "<b>Fast</b> delivery.\n\nInside Dhaka in 2 days.", 'published' => true], $token)
            ->assertCreated()->assertJsonPath('data.slug', 'delivery-information')->json('data.id');
        $this->panel('POST', 'store/pages', ['title' => 'Other', 'slug' => 'delivery-information', 'content' => 'x'], $token)->assertStatus(422)->assertJsonValidationErrors('slug');
        $this->panel('POST', 'store/pages', ['title' => 'Draft', 'content' => 'Not yet'], $token)->assertCreated();

        // The store lists only published pages and sends the text as typed, to be shown as text (never HTML).
        $this->store('GET', '')->assertJsonPath('data.pages', [['title' => 'Delivery information', 'slug' => 'delivery-information']]);
        $this->store('GET', 'pages/delivery-information')->assertOk()->assertJsonPath('data.paragraphs', ['<b>Fast</b> delivery.', 'Inside Dhaka in 2 days.'])->assertJsonPath('data.own', true);
        $this->store('GET', 'pages/draft')->assertNotFound();
        $this->store('GET', 'sitemap')->assertOk()->assertJsonPath('data', [])->assertJsonCount(1, 'pages')->assertJsonPath('pages.0.slug', 'delivery-information');

        // Another reseller can neither see, change nor delete it, and their store does not show it.
        $other = $this->makeReseller('01711000005');
        $other->forceFill(['storx_label' => 'other'])->save();
        $this->store('GET', 'pages/delivery-information', label: 'other')->assertNotFound();
        $this->panel('GET', 'store/pages', [], $this->token($other))->assertOk()->assertJsonCount(0, 'data');
        $this->panel('PATCH', 'store/pages/'.$id, ['title' => 'Mine', 'content' => 'x'], $this->token($other))->assertNotFound();
        $this->panel('DELETE', 'store/pages/'.$id, [], $this->token($other))->assertNotFound();

        $this->panel('PATCH', 'store/pages/'.$id, ['title' => 'Delivery', 'slug' => 'delivery-information', 'content' => 'Changed', 'published' => false], $token)->assertOk()->assertJsonPath('data.published', false);
        $this->store('GET', 'pages/delivery-information')->assertNotFound();
        $this->panel('DELETE', 'store/pages/'.$id, [], $token)->assertOk();
        $this->panel('GET', 'store/pages', [], $token)->assertJsonCount(1, 'data');
    }

    public function test_a_corrected_address_leads_to_the_new_one_and_stays_taken(): void
    {
        $this->open('rahim-stor');
        $this->reseller->update(['storx_label' => 'rahim-store']);
        $this->assertSame('rahim-stor', $this->reseller->fresh()->storx_previous_label);

        $this->store('GET', '', label: 'rahim-stor')->assertNotFound()->assertJsonPath('error', 'store_moved')->assertJsonPath('label', 'rahim-store');
        $this->store('GET', 'products', label: 'rahim-stor')->assertNotFound()->assertJsonPath('label', 'rahim-store');
        $this->store('GET', '', label: 'rahim-store')->assertOk();

        // Nobody else can take the old address while it leads here.
        $other = $this->makeReseller('01711000005');
        $this->panel('POST', 'store/name', ['name' => 'Other', 'label' => 'rahim-stor'], $this->token($other))->assertStatus(422)->assertJsonValidationErrors('label');

        // Back to the first one: nothing is left to lead anywhere.
        $this->reseller->update(['storx_label' => 'rahim-stor']);
        $this->assertNull($this->reseller->fresh()->storx_previous_label);
        $this->store('GET', '', label: 'rahim-store')->assertNotFound()->assertJsonPath('error', 'store_not_found');

        // A store that is switched off does not send anyone on.
        $this->reseller->update(['storx_label' => 'rahim-shop']);
        $this->reseller->update(['is_active' => false]);
        $this->store('GET', '', label: 'rahim-stor')->assertNotFound()->assertJsonPath('error', 'store_not_found');
    }

    // ------------------------------------------------------------------ helpers

    /** @return array<string, mixed> */
    protected function checkoutBody(array $items, float $total): array
    {
        return ['items' => $items, 'name' => 'Buyer', 'phone' => '01722000009', 'address' => 'House 1, Mirpur, Dhaka', 'payment_method' => 'cod',
            'expected_total' => $total, 'return_url' => 'https://shop.storx.cc/order/payment', 'cancel_url' => 'https://shop.storx.cc/checkout', 'client_ip' => '203.0.113.5'];
    }

    protected function open(string $label = 'shop'): void
    {
        $this->reseller->forceFill(['storx_label' => $label, 'reseller_store_name' => 'Rahim Store'])->save();
    }

    protected function store(string $method, string $path, array $body = [], ?string $key = null, string $label = 'shop'): TestResponse
    {
        return $this->json($method, '/api/v1/stores/'.$label.($path === '' ? '' : '/'.$path), $body, array_filter(['Authorization' => 'Bearer '.$this->key, 'Idempotency-Key' => $key]));
    }

    protected function panel(string $method, string $path, array $body, string $token): TestResponse
    {
        return $this->json($method, '/api/v1/reseller/'.$path, $body, ['Authorization' => 'Bearer '.$this->key, 'X-Customer-Token' => $token]);
    }

    protected function token(?Customer $customer = null): string
    {
        return StorefrontCustomerToken::issue($customer ?? $this->reseller, false, null)[1];
    }

    /** @return array{0: Company, 1: string} */
    protected function makeCompany(string $slug): array
    {
        $company = Company::query()->create([
            'name' => 'Hidden '.$slug, 'slug' => $slug, 'domain' => $slug.'.example.test', 'domain_verified' => true, 'invoice_prefix' => strtoupper(substr($slug, 0, 3)),
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true, 'reseller_module_enabled' => true,
        ])->fresh();
        StorefrontSetting::query()->create([
            'company_id' => $company->getKey(), 'theme_color' => '#0F766E', 'is_published' => true, 'new_customer_delivery_advance_enabled' => false,
            'reseller_cost_per_unit' => 10, 'delivery_first_kg_inside' => 70, 'delivery_first_kg_outside' => 110, 'delivery_additional_per_kg' => 20,
        ]);
        app(CompanyContext::class)->set($company);

        return [$company, CompanyApiKey::generate($company, 'StorX', null, CompanyApiKey::SCOPE_RESELLER_PORTAL)[1]];
    }

    protected function makeReseller(string $phone, ?Company $company = null, ?string $status = 'approved'): Customer
    {
        $customer = new Customer(['name' => 'Person', 'phone' => $phone, 'is_active' => true] + ($status ? ['reseller_status' => $status, 'reseller_slug' => 'r-'.Str::random(6), 'business_name' => 'Shop'] : []));
        $customer->company_id = ($company ?? $this->company)->getKey();
        $customer->forceFill(['password' => Hash::make('secret-password')])->save();

        return $customer->fresh();
    }

    protected function product(string $name, float $tier, float $price): Product
    {
        $product = Product::query()->create([
            'company_id' => $this->company->getKey(), 'name' => $name, 'sku' => 'S-'.Str::random(6), 'price' => $price, 'sale_price' => $price, 'cost_price' => 200,
            'stock' => 0, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'tier_prices' => [['min_qty' => 1, 'price' => $tier]], 'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
        ])->fresh();
        StockMovement::query()->create(['product_id' => $product->getKey(), 'type' => 'opening', 'quantity' => 20]);

        return $product->fresh();
    }

    protected function pick(string $name, float $tier, float $price, ?float $own = null): Product
    {
        $product = $this->product($name, $tier, $price);
        ResellerProduct::query()->create(['customer_id' => $this->reseller->getKey(), 'product_id' => $product->getKey(), 'is_active' => true, 'price' => $own]);

        return $product;
    }

    /** Two variations with a suggested price and one without. */
    protected function lipstick(): Product
    {
        $product = $this->pick('Lipstick', tier: 80, price: 95);
        $product->forceFill(['has_variants' => true])->save();

        foreach ([1 => 120, 2 => 130, 3 => null] as $n => $suggested) {
            $variant = ProductVariant::query()->create(['company_id' => $this->company->getKey(), 'product_id' => $product->getKey(), 'sku' => 'LIP-'.$n, 'options' => ['Color' => 'C'.$n],
                'sale_price' => 90, 'reseller_suggested_price' => $suggested, 'reseller_wholesale_rate' => 80, 'cost_price' => 40, 'stock' => 0, 'is_active' => true]);
            StockMovement::query()->create(['product_id' => $product->getKey(), 'product_variant_id' => $variant->getKey(), 'type' => 'opening', 'quantity' => 5]);
        }

        return $product->fresh();
    }
}
