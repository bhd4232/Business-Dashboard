<?php

namespace Tests\Feature;

use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderSummaryCardImageService;
use App\Services\OrderSummaryCardPdfService;
use App\Services\OrderSummaryCardService;
use App\Support\CompanyMedia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Imagick;
use Tests\TestCase;
use Tests\Concerns\InDefaultCompany;

/**
 * Owner request 2026-11-01: the order summary card as a PDF. A highlighted button sits where the courier tracking
 * code used to be and opens the courier's tracking page; the code itself is not on the card; the card is as tall as
 * its products need. Owner request 2026-11-13: the PDF is a real one (text, shapes, one link over the whole button)
 * instead of the card picture on a PDF page.
 */
class OrderSummaryCardPdfTest extends TestCase
{
    use RefreshDatabase;
    use InDefaultCompany;

    private const TRACKING_CODE = 'SF-SECRET-CODE-7788';

    private int $orders = 0;

    private function orderWithProducts(int $products, ?string $trackingTemplate = 'https://track.example.test/t/{tracking_id}'): Order
    {
        $this->orders++;
        $customer = Customer::query()->create(['name' => 'Card Buyer', 'phone' => '01712345678', 'address' => 'House 5, Road 2, Dhaka']);
        $order = Order::query()->create(['customer_id' => $customer->id, 'order_date' => '2026-10-30', 'status' => 'draft']);

        foreach (range(1, $products) as $number) {
            $product = Product::query()->create(['name' => "Card Product {$number}", 'sku' => "CARD-{$this->orders}-{$number}", 'price' => 100, 'sale_price' => 100, 'stock' => 50]);
            OrderItem::query()->create(['order_id' => $order->id, 'product_id' => $product->id, 'quantity' => 1, 'unit_price' => 100]);
        }

        $provider = CourierProvider::query()->firstOrCreate(['name' => 'Card Courier'], [
            // A courier with no public tracking page of its own (E-Courier) and no saved template has no link; Steadfast, RedX and Pathao build theirs.
            'driver' => $trackingTemplate ? 'steadfast' : 'ecourier', 'is_active' => true,
            'settings' => array_filter(['tracking_url' => $trackingTemplate]),
        ]);
        CourierBooking::query()->create([
            'order_id' => $order->id, 'courier_provider_id' => $provider->id, 'status' => 'booked',
            'tracking_id' => self::TRACKING_CODE, 'recipient_name' => 'Card Buyer', 'cod_amount' => 100 * $products,
        ]);

        return $order->refresh();
    }

    private function blankPng(int $width, int $height): string
    {
        $image = new Imagick;
        $image->newImage($width, $height, 'white');
        $image->setImageFormat('png');

        return $image->getImageBlob();
    }

    public function test_the_pdf_card_has_a_tracking_button_and_no_tracking_code(): void
    {
        $order = $this->orderWithProducts(1);
        $cards = app(OrderSummaryCardService::class);

        // The ordinary card still shows the code ...
        $plain = collect($cards->build($order)['order_rows'])->firstWhere('key', 'tracking');
        $this->assertSame(self::TRACKING_CODE, $plain['value']);

        // ... the PDF card has a button in its place and the code is nowhere in the rows.
        $rows = collect($cards->buildForPdf($order)['order_rows']);
        $this->assertNull($rows->firstWhere('key', 'tracking'));
        $button = $rows->firstWhere('key', 'track_button');
        $this->assertSame('https://track.example.test/t/'.self::TRACKING_CODE, $button['value']);
        $this->assertSame(
            $rows->pluck('key')->search('track_button'),
            collect($cards->build($order)['order_rows'])->pluck('key')->search('tracking'),
            'The button sits where the tracking code sat.',
        );
        $this->assertStringNotContainsString(self::TRACKING_CODE, json_encode($rows->where('key', '!=', 'track_button')->values()));
    }

    public function test_without_a_tracking_page_the_pdf_card_shows_no_tracking_row_at_all(): void
    {
        $order = $this->orderWithProducts(1, trackingTemplate: null);

        $keys = collect(app(OrderSummaryCardService::class)->buildForPdf($order)['order_rows'])->pluck('key')->all();

        $this->assertNotContains('tracking', $keys);
        $this->assertNotContains('track_button', $keys);
    }

    public function test_a_cancelled_booking_gets_no_button(): void
    {
        $order = $this->orderWithProducts(1);
        $order->latestCourierBooking->forceFill(['status' => CourierBooking::STATUS_CANCELLED])->save();

        $this->assertNull(app(OrderSummaryCardService::class)->build($order->refresh())['tracking_url']);
    }

    /** Width and height of the first page, in points, read from the PDF text. */
    private function pageSize(string $pdf): array
    {
        $this->assertSame(1, preg_match('/\/MediaBox\s*\[\s*0\s+0\s+([\d.]+)\s+([\d.]+)\s*\]/', $pdf, $match), 'The PDF has a page size.');

        return [(float) $match[1], (float) $match[2]];
    }

    public function test_the_pdf_is_a_real_pdf_not_a_picture_of_the_card(): void
    {
        $pdf = app(OrderSummaryCardPdfService::class);
        $bytes = $pdf->render($this->orderWithProducts(2));

        $this->assertNotNull($bytes, (string) $pdf->problem());
        $this->assertStringStartsWith('%PDF-', $bytes);
        $this->assertSame(1, preg_match_all('/\/Type\s*\/Page\b(?!s)/', $bytes), 'One page.');
        // The words are text in an embedded font, the boxes are vector shapes: no picture of the card in it.
        $this->assertStringContainsString('AnekBangla', $bytes);
        $this->assertStringNotContainsString('/Subtype /Image', $bytes);
        $this->assertLessThan(150_000, strlen($bytes), 'A card that is text and shapes is a few tens of kilobytes.');
        [$width] = $this->pageSize($bytes);
        $this->assertSame(540.0, $width);
    }

    public function test_the_whole_tracking_button_is_one_link_to_the_couriers_tracking_page(): void
    {
        $order = $this->orderWithProducts(1, trackingTemplate: 'https://track.example.test/t/{tracking_id}?lang=bn&ref=a b');
        $bytes = app(OrderSummaryCardPdfService::class)->render($order);

        $this->assertNotNull($bytes);
        $this->assertSame(1, substr_count($bytes, '/Subtype /Link'), 'Exactly one link: the button.');
        // The address is kept as it is (& stays, the space is percent-encoded) and the placeholder is gone.
        $this->assertStringContainsString('/URI (https://track.example.test/t/'.self::TRACKING_CODE.'?lang=bn&ref=a%20b)', $bytes);
        $this->assertStringNotContainsString('track-button.invalid', $bytes);

        // The link box is the size of the button (207 x 31 pt), not just the words in it.
        $this->assertSame(1, preg_match('/\/Rect\s*\[\s*([\d.]+)\s+([\d.]+)\s+([\d.]+)\s+([\d.]+)\s*\]/', $bytes, $rect));
        $this->assertEqualsWithDelta(207.0, (float) $rect[3] - (float) $rect[1], 0.6);
        // mPDF writes the box as [left, top, right, bottom].
        $this->assertEqualsWithDelta(31.0, abs((float) $rect[4] - (float) $rect[2]), 0.6);
        [, $height] = $this->pageSize($bytes);
        $this->assertGreaterThan(0.0, min((float) $rect[2], (float) $rect[4]));
        $this->assertLessThan($height, max((float) $rect[2], (float) $rect[4]));
    }

    public function test_without_a_tracking_page_the_pdf_has_no_link_at_all(): void
    {
        $bytes = app(OrderSummaryCardPdfService::class)->render($this->orderWithProducts(1, trackingTemplate: null));

        $this->assertNotNull($bytes);
        $this->assertSame(0, substr_count($bytes, '/Subtype /Link'));
    }

    public function test_a_card_with_more_products_is_a_taller_page_and_keeps_its_button(): void
    {
        $service = app(OrderSummaryCardPdfService::class);
        $one = $service->render($this->orderWithProducts(1));
        $five = $service->render($this->orderWithProducts(5));

        $this->assertGreaterThan($this->pageSize($one)[1], $this->pageSize($five)[1]);
        $this->assertSame(1, substr_count($five, '/Subtype /Link'));
    }

    public function test_bangla_and_markup_in_the_order_come_out_as_text_not_as_html(): void
    {
        $order = $this->orderWithProducts(1);
        $order->forceFill(['customer_name' => '<b>রহিম</b> & <img src="https://evil.test/x.png">'])->saveQuietly();
        $order->customer->forceFill(['address' => 'বাসা ১২, রোড ৫, ধানমন্ডি <script>alert(1)</script>'])->save();
        $service = app(OrderSummaryCardPdfService::class);

        $bytes = $service->render($order->refresh());
        $this->assertNotNull($bytes);
        $this->assertSame(1, substr_count($bytes, '/Subtype /Link'), 'Only the button is a link; nothing typed in the order became one.');

        // The sections are escaped HTML: the customer's markup is shown, never interpreted.
        $card = app(OrderSummaryCardService::class)->buildForPdf($order);
        $html = view('orders.summary-card-pdf.details', [
            'card' => $card, 'columnPt' => 235, 'paddingPt' => 28, 'buttonPt' => 31, 'trackHref' => 'https://x.invalid/',
        ])->render();
        $this->assertStringContainsString('&lt;b&gt;', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<img src="https://evil.test', $html);
    }

    public function test_the_old_card_picture_still_keeps_its_button_box_for_the_image_service(): void
    {
        $images = app(OrderSummaryCardImageService::class);

        if (! $images->canRender()) {
            $this->markTestSkipped('This server cannot draw the card picture: '.$images->problem());
        }

        $cards = app(OrderSummaryCardService::class);
        $drawn = $images->renderCardWithLinks($cards->buildForPdf($this->orderWithProducts(1)));

        $this->assertSame(1080, $drawn['width']);
        $this->assertCount(1, $drawn['links']);
    }

    public function test_the_card_pdf_opens_from_the_order_and_links_to_the_tracking_page(): void
    {
        $order = $this->orderWithProducts(2);
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $response = $this->actingAs($admin)->get(route('orders.summary-card.pdf', $order));

        if (! app(OrderSummaryCardPdfService::class)->canRender()) {
            $response->assertStatus(503);

            return;
        }

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('inline; filename="order-', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('/URI (https://track.example.test/t/'.self::TRACKING_CODE.')', $response->getContent());
    }

    public function test_the_button_is_called_track_your_parcel(): void
    {
        $rows = collect(app(OrderSummaryCardService::class)->buildForPdf($this->orderWithProducts(1))['order_rows']);

        $this->assertSame('Track your Parcel', $rows->firstWhere('key', 'track_button')['label']);
    }

    public function test_the_card_and_the_pdf_keep_the_couriers_name_even_with_a_logo(): void
    {
        // Owner request 2026-11-07: a customer reading the card cannot tell what a logo means, so the card says the name.
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        $order = $this->orderWithProducts(1);
        $provider = $order->latestCourierBooking->provider;

        Storage::fake(CompanyMedia::publicDiskName());
        $path = CompanyMedia::publicDirectory('couriers', $provider).'/logo.png';
        Storage::disk(CompanyMedia::publicDiskName())->put($path, $this->blankPng(96, 96));
        $provider->forceFill(['settings' => array_merge((array) $provider->settings, ['logo' => $path])])->save();

        $card = app(OrderSummaryCardService::class)->buildForPdf($order->refresh());
        $this->assertSame('Card Courier', collect($card['order_rows'])->firstWhere('key', 'courier')['value']);
        $this->assertArrayNotHasKey('courier_logo', $card);

        $pdf = app(OrderSummaryCardPdfService::class);

        if (! $pdf->canRender()) {
            $this->markTestSkipped('This server cannot make the PDF: '.$pdf->problem());
        }

        $this->assertStringStartsWith('%PDF-', (string) $pdf->render($order));
    }
}
