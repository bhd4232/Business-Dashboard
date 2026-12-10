<?php

namespace Tests\Feature;

use App\Filament\Resources\ProductReviews\Pages\ListProductReviews;
use App\Filament\Resources\ProductReviews\ProductReviewResource;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProductReviewsPilotTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected User $admin;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->company = Company::query()->create([
            'name' => 'Review Moderation Co',
            'slug' => 'review-moderation-co',
            'invoice_prefix' => 'RMC',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->admin)->withSession(['current_company_id' => $this->company->getKey()]);

        $this->product = Product::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Review Pilot Product',
            'sku' => 'REVIEW-PILOT-1',
            'price' => 100,
            'sale_price' => 100,
            'cost_price' => 60,
            'stock' => 5,
            'reorder_level' => 1,
            'unit' => 'pcs',
            'is_active' => true,
            'status' => Product::STATUS_AVAILABLE,
        ]);
    }

    public function test_product_reviews_list_uses_compact_cards_and_keeps_approve_actions(): void
    {
        $pending = ProductReview::query()->create([
            'company_id' => $this->company->getKey(),
            'product_id' => $this->product->getKey(),
            'customer_name' => 'Pending Reviewer',
            'rating' => 5,
            'comment' => 'Great product and quick delivery.',
            'status' => ProductReview::STATUS_PENDING,
        ]);

        ProductReview::query()->create([
            'company_id' => $this->company->getKey(),
            'product_id' => $this->product->getKey(),
            'customer_name' => 'Approved Reviewer',
            'rating' => 4,
            'comment' => 'Good value for the price.',
            'status' => ProductReview::STATUS_APPROVED,
        ]);

        $this->get(ProductReviewResource::getUrl('index'))
            ->assertOk()
            ->assertSee(__('Product Reviews'))
            ->assertSee('Pending Reviewer')
            ->assertSee('Great product and quick delivery.')
            ->assertSee('zz-list-page', false)
            ->assertSee('zz-review-card', false)
            ->assertSee('zz-review-card-score', false)
            ->assertSee('zz-review-card-comment', false)
            ->assertSee('★★★★★', false)
            ->assertSee(__('Approve'));

        Livewire::actingAs($this->admin)
            ->test(ListProductReviews::class)
            ->callTableAction('approve', $pending)
            ->assertHasNoTableActionErrors();

        $this->assertSame(ProductReview::STATUS_APPROVED, $pending->fresh()->status);
    }

    public function test_product_reviews_trash_uses_restore_first_cards(): void
    {
        $review = ProductReview::query()->create([
            'company_id' => $this->company->getKey(),
            'product_id' => $this->product->getKey(),
            'customer_name' => 'Trashed Reviewer',
            'rating' => 3,
            'comment' => 'Moved to trash.',
            'status' => ProductReview::STATUS_APPROVED,
        ]);

        $review->delete();

        $this->get(ProductReviewResource::getUrl('trash'))
            ->assertOk()
            ->assertSee('zz-list-page', false)
            ->assertSee('zz-review-card', false)
            ->assertSee('Trashed Reviewer')
            ->assertSee(__('Restore'));
    }
}
