<?php

namespace Tests\Feature\Storefront;

use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductCarousel;
use App\Models\ProductReview;
use App\Models\StorefrontSetting;
use App\Models\StorefrontSlide;
use App\Services\CompanyContext;
use App\Support\StorefrontThemeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The Market Hub company home page (docs/storefront-redesign, PLAN.md P1). */
class MarketHubHomeTest extends TestCase
{
    use RefreshDatabase;

    /** Markers of every home section; none may show without its data. */
    protected const SECTION_MARKERS = [
        'data-mh-categories',
        'data-mh-hero',
        'data-mh-promos',
        'data-mh-deals',
        'data-mh-countdown',
        'data-mh-popular-searches',
        'data-mh-wide-banner',
        'data-mh-rail="best-sellers"',
        'data-mh-tab-grid="suggested"',
        'data-mh-featured-band',
        'data-mh-rail="new-arrivals"',
        'data-mh-product-card',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        StorefrontThemeRegistry::flushViewCache();
    }

    public function test_every_section_renders_in_order_with_its_data(): void
    {
        [$company, $setting] = $this->store('home-full.example.test');
        $setting->forceFill(['offer_title' => 'Eid Flash Sale', 'offer_ends_at' => now()->addDays(2)->addHours(3)])->save();

        $audio = $this->category($company, 'Audio Gear');
        $phones = $this->category($company, 'Smart Phones');
        $speaker = $this->product($company, 'Deal Speaker', ['category_id' => $audio->getKey(), 'price' => 1000, 'sale_price' => 850]);
        $phone = $this->product($company, 'Best Phone', ['category_id' => $phones->getKey()]);
        $buds = $this->product($company, 'Best Buds', ['category_id' => $audio->getKey()]);
        $lamp = $this->product($company, 'Suggested Lamp');
        $fan = $this->product($company, 'Suggested Fan');
        $hero = $this->product($company, 'Featured Hero Speaker', ['category_id' => $audio->getKey(), 'price' => 2000, 'sale_price' => 1590]);
        $side = $this->product($company, 'Featured Side Speaker');

        ProductReview::query()->create(['company_id' => $company->getKey(), 'product_id' => $speaker->getKey(), 'customer_name' => 'Rafi', 'rating' => 4, 'status' => ProductReview::STATUS_APPROVED]);
        ProductReview::query()->create(['company_id' => $company->getKey(), 'product_id' => $speaker->getKey(), 'customer_name' => 'Mina', 'rating' => 1, 'status' => ProductReview::STATUS_PENDING]);

        $this->carousel($company, 'Weekly Deals Row', [$speaker], 1);
        $this->carousel($company, 'Top Sellers Row', [$phone, $buds], 2);
        $this->carousel($company, 'Lamp Picks', [$lamp], 3);
        $this->carousel($company, 'Fan Picks', [$fan], 4);
        $this->carousel($company, 'Speaker Showcase', [$hero, $side], 5);

        foreach (range(1, 6) as $position) {
            StorefrontSlide::query()->create([
                'company_id' => $company->getKey(), 'theme' => StorefrontThemeRegistry::MARKET_HUB, 'template' => StorefrontThemeRegistry::MARKET_HUB_HOME,
                'heading' => 'Slide Heading '.$position, 'image' => 'slides/slide-'.$position.'.png', 'sort_order' => $position, 'is_active' => true,
            ]);
        }

        $response = $this->get('http://home-full.example.test/')->assertOk();

        foreach (self::SECTION_MARKERS as $marker) {
            $response->assertSee($marker, false);
        }

        $response
            ->assertSeeInOrder([
                'data-mh-categories', 'data-mh-hero', 'data-mh-promos', 'data-mh-deals', 'data-mh-popular-searches',
                'data-mh-wide-banner', 'data-mh-rail="best-sellers"', 'data-mh-tab-grid="suggested"', 'data-mh-featured-band',
                'data-mh-rail="new-arrivals"',
            ], false)
            // Deals: the first carousel, the store's offer countdown and the catalog button with the real count.
            ->assertSee('Weekly Deals Row')
            ->assertSee('Eid Flash Sale ends in')
            ->assertSee('See all products (7)')
            ->assertSee('Slide Heading 1')
            ->assertSee('Slide Heading 6')
            // Best sellers: the second carousel with "All" plus one chip per category.
            ->assertSee('Top Sellers Row')
            ->assertSeeInOrder(['data-mh-rail="best-sellers"', 'data-mh-rail-tab', 'All', 'Audio Gear', 'Smart Phones'], false)
            // Suggested today: one pill tab per carousel between the second and the last.
            ->assertSee('Suggested today')
            ->assertSeeInOrder(['data-mh-tab-grid="suggested"', 'Lamp Picks', 'Fan Picks'], false)
            // Featured band: the last carousel, its first product large (first half of the name bold, as in the
            // design), the rest in the slider.
            ->assertSeeInOrder(['data-mh-featured-band', '<strong>Featured Hero</strong> <span>Speaker</span>', 'Speaker Showcase', 'Featured Side Speaker'], false)
            ->assertSee('data-product-id="'.$hero->getKey().'"', false)
            // Popular searches link to the category pages.
            ->assertSee('/category/audio-gear', false)
            // Ratings come from approved reviews only.
            ->assertSee('data-mh-rating', false)
            ->assertSee('Rated 4.0 out of 5');
    }

    public function test_the_countdown_shows_only_with_a_real_end_time(): void
    {
        [$company, $setting] = $this->store('home-countdown.example.test');
        $this->carousel($company, 'Deals Row', [$this->product($company, 'Countdown Item')], 1);

        $setting->forceFill(['offer_title' => 'Big Sale', 'offer_ends_at' => null])->save();
        $this->get('http://home-countdown.example.test/')->assertOk()
            ->assertSee('data-mh-deals', false)
            ->assertDontSee('data-mh-countdown', false)
            ->assertDontSee('Big Sale ends in');

        $setting->forceFill(['offer_ends_at' => now()->subMinute()])->save();
        $this->get('http://home-countdown.example.test/')->assertOk()
            ->assertDontSee('data-mh-countdown', false);

        $setting->forceFill(['offer_title' => null, 'offer_ends_at' => now()->addDay()])->save();
        $this->get('http://home-countdown.example.test/')->assertOk()
            ->assertDontSee('data-mh-countdown', false);

        $endsAt = now()->addDays(3)->startOfMinute();
        $setting->forceFill(['offer_title' => 'Big Sale', 'offer_ends_at' => $endsAt])->save();
        $this->get('http://home-countdown.example.test/')->assertOk()
            ->assertSee('data-mh-countdown', false)
            ->assertSee('data-ends-at="'.$endsAt->toIso8601String().'"', false)
            ->assertSee('Big Sale ends in');
    }

    public function test_an_empty_store_shows_no_section(): void
    {
        [, $setting] = $this->store('home-empty.example.test');
        $setting->forceFill(['offer_title' => 'Sale Without Products', 'offer_ends_at' => now()->addDay()])->save();

        $response = $this->get('http://home-empty.example.test/')->assertOk()
            ->assertSee('data-mh-layout="market-hub"', false)
            ->assertSee('data-mh-home-empty', false)
            ->assertDontSee('Sale Without Products ends in');

        foreach (self::SECTION_MARKERS as $marker) {
            $response->assertDontSee($marker, false);
        }
    }

    public function test_without_carousels_the_deals_are_the_discounted_products_and_carousel_sections_hide(): void
    {
        [$company] = $this->store('home-plain.example.test');
        $category = $this->category($company, 'Plain Things');
        $this->product($company, 'Plain Full Price', ['category_id' => $category->getKey()]);
        $this->product($company, 'Plain Discounted', ['category_id' => $category->getKey(), 'price' => 1000, 'sale_price' => 700]);

        $response = $this->get('http://home-plain.example.test/')->assertOk()
            ->assertSee('data-mh-categories', false)
            ->assertSee('data-mh-popular-searches', false)
            ->assertSee('data-mh-deals', false)
            ->assertSee('Top deals')
            ->assertSee('data-mh-rail="new-arrivals"', false)
            ->assertSeeInOrder(['data-mh-deals', 'Plain Discounted', 'data-mh-rail="new-arrivals"', 'Plain Full Price'], false)
            ->assertDontSee('data-mh-rail="best-sellers"', false)
            // No carousel tabs, but the 30% off product fills the "30% OFF" tab (design item 8).
            ->assertSee('data-mh-tab-grid="suggested"', false)
            ->assertSee('30% off')
            ->assertDontSee('50% off')
            ->assertDontSee('data-mh-featured-band', false)
            ->assertDontSee('data-mh-hero', false)
            ->assertDontSee('data-mh-wide-banner', false);

        // A deal is not repeated in New arrivals, and one category gives no category chips.
        $newArrivals = Str::after($response->getContent(), 'data-mh-rail="new-arrivals"');
        $this->assertStringNotContainsString('Plain Discounted', $newArrivals);
        $this->assertStringNotContainsString('data-mh-rail-tab', $newArrivals);
    }

    public function test_two_carousels_fill_the_deals_and_best_sellers_only(): void
    {
        [$company] = $this->store('home-two.example.test');
        $this->carousel($company, 'First Row', [$this->product($company, 'First Item')], 1);
        $this->carousel($company, 'Second Row', [$this->product($company, 'Second Item'), $this->product($company, 'Third Item')], 2);

        $this->get('http://home-two.example.test/')->assertOk()
            ->assertSeeInOrder(['data-mh-deals', 'First Row', 'data-mh-rail="best-sellers"', 'Second Row', 'data-mh-rail="new-arrivals"'], false)
            ->assertDontSee('data-mh-tab-grid', false)
            ->assertDontSee('data-mh-featured-band', false)
            ->assertDontSee('Top deals');
    }

    public function test_other_themes_keep_their_own_home_page(): void
    {
        [$company, $setting] = $this->store('home-builtin.example.test');
        $setting->forceFill(['storefront_theme' => StorefrontThemeRegistry::BUILT_IN, 'homepage_template' => StorefrontThemeRegistry::BUILT_IN_DEFAULT])->save();
        $this->carousel($company, 'Built-in Row', [$this->product($company, 'Built-in Item')], 1);

        $this->get('http://home-builtin.example.test/')->assertOk()
            ->assertSee('Featured products')
            ->assertSee('Built-in Row')
            ->assertSee('Built-in Item')
            ->assertDontSee('data-mh-layout', false)
            ->assertDontSee('data-mh-deals', false)
            ->assertDontSee('data-mh-rail', false);
    }

    /** @return array{0: Company, 1: StorefrontSetting} */
    protected function store(string $domain): array
    {
        $company = Company::query()->create([
            'name' => 'Hub '.$domain, 'slug' => Str::slug($domain), 'domain' => $domain, 'domain_verified' => true,
            'invoice_prefix' => strtoupper(Str::random(4)), 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ])->fresh();
        $setting = StorefrontSetting::query()->create([
            'company_id' => $company->getKey(), 'theme_color' => '#0F766E', 'is_published' => true,
            'storefront_theme' => StorefrontThemeRegistry::MARKET_HUB, 'homepage_template' => StorefrontThemeRegistry::MARKET_HUB_HOME,
            'new_customer_delivery_advance_enabled' => false,
        ]);
        app(CompanyContext::class)->set($company);

        return [$company, $setting];
    }

    protected function category(Company $company, string $name): Category
    {
        return Category::query()->create(['company_id' => $company->getKey(), 'name' => $name, 'slug' => Str::slug($name), 'is_active' => true]);
    }

    protected function product(Company $company, string $name, array $attributes = []): Product
    {
        static $n = 0;
        $n++;

        return Product::query()->create([
            'company_id' => $company->getKey(), 'name' => $name, 'sku' => 'MHH-'.$n, 'price' => 500, 'sale_price' => 500, 'cost_price' => 300,
            'stock' => 10, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
            ...$attributes,
        ]);
    }

    /** @param  list<Product>  $products */
    protected function carousel(Company $company, string $title, array $products, int $sort): ProductCarousel
    {
        $carousel = ProductCarousel::query()->create(['company_id' => $company->getKey(), 'title' => $title, 'sort_order' => $sort, 'is_active' => true]);

        foreach (array_values($products) as $index => $product) {
            $carousel->products()->attach($product->getKey(), ['sort_order' => $index]);
        }

        return $carousel;
    }
}
