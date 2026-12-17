<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\Pages\CreateOrder;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\OrderSummaryCardService;
use App\Support\OrderItemGroups;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Several variations of one variable product go on an order in one step, and the invoice and the order summary card
 * show the product once with a row per variation (owner request 2026-12-12).
 */
class OrderVariationsTest extends TestCase
{
    use RefreshDatabase;

    private Product $shirt;

    /** @var array<string, \App\Models\ProductVariant> */
    private array $variants = [];

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::query()->create([
            'name' => 'Variation Co', 'slug' => 'variation-co', 'invoice_prefix' => 'VRC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]))
            ->withSession(['current_company_id' => $company->id]);

        $this->customer = Customer::query()->create(['name' => 'Var Buyer', 'phone' => '01755555555', 'opening_balance' => 0, 'is_active' => true]);
        $this->shirt = Product::query()->create([
            'name' => 'Rainbow Earmuff', 'sku' => 'VAR-EAR', 'price' => 300, 'sale_price' => 280, 'cost_price' => 100, 'stock' => 0,
            'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
            'has_variants' => true, 'variant_attributes' => ['Color' => ['Pink', 'Blue', 'Yellow']],
        ]);

        foreach (['Pink' => 20, 'Blue' => 20, 'Yellow' => 20] as $color => $stock) {
            $this->variants[$color] = $this->shirt->variants()->create(['options' => ['Color' => $color], 'stock' => $stock, 'is_active' => true]);
        }
    }

    private function addVariations(array $quantities)
    {
        return Livewire::test(CreateOrder::class)
            ->callAction(TestAction::make('addVariations')->schemaComponent('addVariations', schema: 'form'), data: [
                'product_id' => $this->shirt->id,
                'variations' => collect($quantities)->map(fn (?int $quantity, string $color): array => [
                    'variant_id' => $this->variants[$color]->id, 'label' => $color, 'quantity' => $quantity,
                ])->values()->all(),
            ]);
    }

    public function test_one_step_adds_a_line_for_each_variation_with_a_quantity(): void
    {
        $component = $this->addVariations(['Pink' => 3, 'Blue' => 2, 'Yellow' => null]);

        $items = collect($component->get('data.items'));

        $this->assertCount(2, $items, 'Yellow had no quantity, so it is not added');
        $this->assertEqualsCanonicalizing([3, 2], $items->pluck('quantity')->map(fn ($q): int => (int) $q)->all());
        $this->assertTrue($items->every(fn (array $item): bool => (int) $item['product_id'] === $this->shirt->id));
        $this->assertEqualsCanonicalizing(['Color: Pink', 'Color: Blue'], $items->pluck('variant_label')->all());
        $this->assertEquals(5 * 280, $component->get('data.subtotal'));
    }

    public function test_the_lines_are_saved_with_the_order(): void
    {
        $this->addVariations(['Pink' => 3, 'Blue' => 2])
            ->fillForm(['customer_id' => $this->customer->id])
            ->call('create')
            ->assertHasNoFormErrors();

        $order = Order::query()->latest('id')->firstOrFail();

        $this->assertSame(2, $order->items()->count());
        $this->assertSame(5, (int) $order->items()->sum('quantity'));
        $this->assertSame(2, $order->items()->whereNotNull('product_variant_id')->count());
    }

    public function test_a_variation_already_on_the_order_gets_the_quantity_added(): void
    {
        $component = $this->addVariations(['Pink' => 3]);
        $component->callAction(TestAction::make('addVariations')->schemaComponent('addVariations', schema: 'form'), data: [
            'product_id' => $this->shirt->id,
            'variations' => [['variant_id' => $this->variants['Pink']->id, 'label' => 'Pink', 'quantity' => 4]],
        ]);

        $items = collect($component->get('data.items'));

        $this->assertCount(1, $items);
        $this->assertSame(7, (int) $items->first()['quantity']);
    }

    private function orderWithVariations(): Order
    {
        $order = Order::query()->create(['customer_id' => $this->customer->id, 'order_date' => '2026-12-12', 'status' => 'draft']);

        foreach (['Pink' => 3, 'Blue' => 2] as $color => $quantity) {
            OrderItem::query()->create([
                'order_id' => $order->id, 'product_id' => $this->shirt->id, 'product_variant_id' => $this->variants[$color]->id,
                'variant_label' => 'Color: '.$color, 'quantity' => $quantity, 'unit_price' => 280,
            ]);
        }

        return $order->refresh();
    }

    public function test_two_variations_of_a_product_are_one_group_and_a_single_one_is_not(): void
    {
        $order = $this->orderWithVariations();
        $groups = OrderItemGroups::for($order->items);

        $this->assertCount(1, $groups);
        $this->assertSame('group', $groups[0]['kind']);
        $this->assertCount(2, $groups[0]['items']);

        $order->items()->where('variant_label', 'Color: Blue')->delete();
        $this->assertSame('single', OrderItemGroups::for($order->refresh()->items)[0]['kind']);
    }

    public function test_the_invoice_shows_the_product_name_once_and_a_row_per_variation(): void
    {
        $order = $this->orderWithVariations();

        $html = $this->get(route('orders.print', ['order' => $order]))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'Rainbow Earmuff'));
        $this->assertSame(2, substr_count($html, 'class="variation-row"'));
        $this->assertStringContainsString('Color: Pink', $html);
        $this->assertStringContainsString('Color: Blue', $html);
    }

    public function test_the_summary_card_lists_the_variations_under_one_product_row(): void
    {
        $card = app(OrderSummaryCardService::class)->build($this->orderWithVariations());

        $this->assertSame(['group', 'variation', 'variation'], array_column($card['items'], 'kind'));
        $this->assertSame('Rainbow Earmuff', $card['items'][0]['name']);
        $this->assertSame('Color: Pink', $card['items'][1]['name']);
        $this->assertSame(3, $card['items'][1]['quantity']);
        $this->assertStringContainsString('Color: Blue × 2', (string) $card['text']);
    }

    public function test_the_pdf_and_the_picture_of_the_card_draw_with_a_group_of_variations(): void
    {
        $order = $this->orderWithVariations();

        $pdf = app(\App\Services\OrderSummaryCardPdfService::class)->render($order);
        $this->assertNotNull($pdf);
        $this->assertStringStartsWith('%PDF-', $pdf);

        $png = app(\App\Services\OrderSummaryCardImageService::class)->render($order);
        $this->assertNotNull($png);
    }
}
