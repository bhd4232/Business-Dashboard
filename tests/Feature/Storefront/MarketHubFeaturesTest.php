<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\SetStorefrontLocale;
use App\Models\Category;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductCarousel;
use App\Models\ResellerProduct;
use App\Models\StorefrontBlogPost;
use App\Models\StorefrontBlogSubscriber;
use App\Models\StorefrontSearchTerm;
use App\Models\StorefrontSetting;
use App\Models\StorefrontSlide;
use App\Services\CompanyContext;
use App\Support\StorefrontSoldCounts;
use App\Support\StorefrontThemeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The Market Hub features added with the owner's Figma redesign (owner decision 2026-12-20, items 1, 3, 5-9, 10, 11;
 * docs/storefront-redesign/DESIGN.md §0): wishlist and recently viewed cards, the sold bar, trending searches, the
 * % off tabs, the language switch, the subscribe band, the blog article page and the reseller's own banners.
 */
class MarketHubFeaturesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        StorefrontThemeRegistry::flushViewCache();
    }

    public function test_the_language_switch_sets_the_store_language_and_remembers_it(): void
    {
        $this->store('lang.example.test');
        $default = app()->getLocale();

        $this->get('http://lang.example.test/')->assertOk()->assertSee('<html lang="en"', false)
            ->assertSee('data-mh-lang', false)
            ->assertSee('?lang=bn', false);

        $this->get('http://lang.example.test/?lang=bn')->assertOk()
            ->assertSee('<html lang="bn"', false)
            ->assertCookie(SetStorefrontLocale::COOKIE, 'bn');

        // Anything but the two languages is ignored. (The test app is shared between requests, so its language and
        // queued cookies are reset first; a real request always starts fresh.)
        app()->setLocale($default);
        Cookie::flushQueuedCookies();
        $this->get('http://lang.example.test/?lang=fr')->assertOk()
            ->assertSee('<html lang="en"', false)
            ->assertCookieMissing(SetStorefrontLocale::COOKIE);

        $this->withCookie(SetStorefrontLocale::COOKIE, 'bn')->get('http://lang.example.test/products')->assertOk()
            ->assertSee('<html lang="bn"', false);
        app()->setLocale($default);
    }

    public function test_searches_are_counted_and_the_top_words_show_as_trending_chips(): void
    {
        [$company] = $this->store('trend.example.test');
        $this->product($company, 'Trend Speaker');

        $this->get('http://trend.example.test/products?q=Speaker')->assertOk();
        $this->get('http://trend.example.test/products?q=%20speaker%20')->assertOk();
        $this->get('http://trend.example.test/products?q=Kettle')->assertOk();

        $speaker = StorefrontSearchTerm::query()->where('term', 'speaker')->firstOrFail();
        $this->assertSame(2, (int) $speaker->searches);
        $this->assertSame((int) $company->getKey(), (int) $speaker->company_id);

        $this->get('http://trend.example.test/')->assertOk()
            ->assertSee('data-mh-popular-searches', false)
            ->assertSee('Trending search')
            ->assertSeeInOrder(['data-mh-popular-searches', 'speaker', 'kettle'], false)
            ->assertSee('/products?q=speaker', false);

        // A word switched to Hidden in the dashboard never shows.
        StorefrontSearchTerm::query()->where('term', 'kettle')->update(['is_hidden' => true]);
        $home = $this->get('http://trend.example.test/')->assertOk();
        $this->assertStringNotContainsString('/products?q=kettle', $home->getContent());

        // Another company's words stay with that company.
        [$other] = $this->store('trend-other.example.test');
        $this->product($other, 'Other Thing');
        $otherHome = $this->get('http://trend-other.example.test/')->assertOk();
        $this->assertStringNotContainsString('/products?q=speaker', $otherHome->getContent());
    }

    public function test_the_wishlist_page_and_the_card_endpoint_draw_only_what_the_store_sells(): void
    {
        [$company] = $this->store('wish.example.test');
        $kettle = $this->product($company, 'Wish Kettle');
        $lamp = $this->product($company, 'Wish Lamp');
        $hidden = $this->product($company, 'Wish Inactive', ['is_active' => false]);

        $this->get('http://wish.example.test/wishlist')->assertOk()
            ->assertSee('data-mh-wishlist-page', false);

        // Cards come back in the order asked; inactive products are skipped.
        $cards = $this->get('http://wish.example.test/product-cards?ids='.$lamp->getKey().','.$hidden->getKey().','.$kettle->getKey())
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex')
            ->assertSeeInOrder(['Wish Lamp', 'Wish Kettle'])
            ->assertDontSee('Wish Inactive');
        $this->assertStringContainsString('data-mh-wish="'.$lamp->getKey().'"', $cards->getContent());

        $this->get('http://wish.example.test/product-cards?view=compact&ids='.$kettle->getKey())->assertOk()
            ->assertSee('mh-mini-item', false)
            ->assertSee('Wish Kettle');

        // Inside a reseller store only the store's own products are drawn, with store links.
        $reseller = $this->reseller($company, 'wish-store', 'Wish Store');
        ResellerProduct::query()->create(['customer_id' => $reseller->getKey(), 'product_id' => $kettle->getKey(), 'is_active' => true]);

        $this->get('http://wish.example.test/store/wish-store/product-cards?ids='.$lamp->getKey().','.$kettle->getKey())->assertOk()
            ->assertSee('Wish Kettle')
            ->assertDontSee('Wish Lamp')
            ->assertSee('/store/wish-store/product/'.$kettle->slug, false);

        // Another company's product is never drawn.
        [$other] = $this->store('wish-other.example.test');
        $foreign = $this->product($other, 'Foreign Thing');
        $this->get('http://wish.example.test/product-cards?ids='.$foreign->getKey())->assertOk()
            ->assertDontSee('Foreign Thing');
    }

    public function test_the_product_page_records_recently_viewed_and_cards_carry_the_heart(): void
    {
        [$company] = $this->store('seen.example.test');
        $kettle = $this->product($company, 'Seen Kettle');

        $this->get('http://seen.example.test/product/'.$kettle->slug)->assertOk()
            ->assertSee('data-mh-viewed="'.$kettle->getKey().'"', false)
            ->assertSee('data-mh-recent', false)
            ->assertSee('data-mh-cards-url="http://seen.example.test/product-cards"', false);

        $this->get('http://seen.example.test/')->assertOk()
            ->assertSee('data-mh-wish="'.$kettle->getKey().'"', false)
            ->assertSee('data-mh-wish-count', false);
    }

    public function test_the_sold_bar_counts_the_units_on_accounted_orders_less_returns(): void
    {
        [$company] = $this->store('sold.example.test');
        $speaker = $this->product($company, 'Sold Speaker', ['price' => 1000, 'sale_price' => 800, 'stock' => 20]);
        $customer = Customer::query()->create(['company_id' => $company->getKey(), 'name' => 'Buyer', 'phone' => '01811111111', 'is_active' => true]);

        $confirmed = Order::query()->create(['customer_id' => $customer->getKey(), 'status' => Order::STATUS_DRAFT, 'source' => Order::SOURCE_ADMIN]);
        OrderItem::query()->create(['order_id' => $confirmed->getKey(), 'product_id' => $speaker->getKey(), 'quantity' => 5, 'unit_price' => 800, 'returned_quantity' => 1]);
        Order::query()->whereKey($confirmed->getKey())->update(['status' => Order::STATUS_COMPLETED]);

        $draft = Order::query()->create(['customer_id' => $customer->getKey(), 'status' => Order::STATUS_DRAFT, 'source' => Order::SOURCE_ADMIN]);
        OrderItem::query()->create(['order_id' => $draft->getKey(), 'product_id' => $speaker->getKey(), 'quantity' => 7, 'unit_price' => 800]);

        $products = collect([$speaker->fresh()]);
        StorefrontSoldCounts::apply($products);
        $stock = (int) $speaker->fresh()->stock;

        $this->assertSame(4, $products->first()->mh_sold);
        $this->assertSame(4 + $stock, $products->first()->mh_sold_total);

        $this->get('http://sold.example.test/')->assertOk()
            ->assertSee('data-mh-deals', false)
            ->assertSee('Sold: 4 / '.(4 + $stock));
    }

    public function test_the_off_tabs_group_discounted_products_by_their_discount(): void
    {
        [$company] = $this->store('off.example.test');
        $this->product($company, 'Half Price Fan', ['price' => 1000, 'sale_price' => 500]);
        $this->product($company, 'Big Cut Lamp', ['price' => 1000, 'sale_price' => 250]);
        $this->product($company, 'Full Price Kettle');

        $home = $this->get('http://off.example.test/')->assertOk()
            ->assertSee('data-mh-tab-grid="suggested"', false)
            ->assertSeeInOrder(['data-mh-tab-grid="suggested"', '70% off', '50% off', '30% off'], false)
            ->getContent();

        $grid = Str::before(Str::after($home, 'data-mh-tab-grid="suggested"'), 'data-mh-rail="new-arrivals"');
        $this->assertStringContainsString('Big Cut Lamp', $grid);
        $this->assertStringContainsString('Half Price Fan', $grid);
        $this->assertStringNotContainsString('Full Price Kettle', $grid);
    }

    public function test_the_subscribe_band_saves_the_address_once_on_the_company_site_only(): void
    {
        [$company, $setting] = $this->store('sub.example.test');
        $setting->forceFill(['marketplace_campaign_heading' => '*Subscribe* & get [10% off]'])->save();
        $this->product($company, 'Sub Thing');
        $reseller = $this->reseller($company, 'sub-store', 'Sub Store');
        ResellerProduct::query()->create(['customer_id' => $reseller->getKey(), 'product_id' => Product::query()->firstOrFail()->getKey(), 'is_active' => true]);

        $this->get('http://sub.example.test/')->assertOk()
            ->assertSee('data-mh-subscribe', false)
            ->assertSee('<strong>Subscribe</strong>', false)
            ->assertSee('<span class="mh-cta-mark">10% off</span>', false);

        $this->from('http://sub.example.test/')->post('http://sub.example.test/subscribe', ['email' => 'Buyer@Example.com'])
            ->assertRedirect('http://sub.example.test/')
            ->assertSessionHas('storefront_status', 'Thank you. You are subscribed.');
        $this->post('http://sub.example.test/subscribe', ['email' => 'buyer@example.com'])
            ->assertSessionHas('storefront_status', 'This e-mail address is already subscribed.');
        $this->assertSame(1, StorefrontBlogSubscriber::query()->where('company_id', $company->getKey())->count());

        $this->post('http://sub.example.test/subscribe', ['email' => 'not-an-address'])
            ->assertSessionHasErrorsIn('subscribe', 'email');

        // A reseller store shows its contact band instead and has no subscribe address.
        $this->get('http://sub.example.test/store/sub-store')->assertOk()->assertDontSee('data-mh-subscribe', false);
        $this->post('http://sub.example.test/store/sub-store/subscribe', ['email' => 'other@example.com'])->assertNotFound();
        $this->assertSame(1, StorefrontBlogSubscriber::query()->count());
    }

    public function test_the_blog_panel_opens_published_articles_on_the_company_site(): void
    {
        [$company] = $this->store('blog.example.test');
        $this->product($company, 'Blog Thing');
        StorefrontBlogPost::query()->create([
            'company_id' => $company->getKey(), 'title' => 'How to pick a speaker', 'slug' => 'pick-a-speaker',
            'excerpt' => 'A short guide.', 'content' => "## Watts\n\nMore is louder.", 'is_published' => true, 'published_at' => now()->subDay(),
        ]);
        StorefrontBlogPost::query()->create([
            'company_id' => $company->getKey(), 'title' => 'Draft Article', 'slug' => 'draft-article',
            'content' => 'Not yet.', 'is_published' => false,
        ]);

        $this->get('http://blog.example.test/')->assertOk()
            ->assertSee('data-mh-blog', false)
            ->assertSee('How to pick a speaker')
            ->assertDontSee('Draft Article')
            ->assertSee('/blog/pick-a-speaker', false);

        $this->get('http://blog.example.test/blog/pick-a-speaker')->assertOk()
            ->assertSee('How to pick a speaker')
            ->assertSee('<h2>Watts</h2>', false);

        $this->get('http://blog.example.test/blog/draft-article')->assertNotFound();

        $reseller = $this->reseller($company, 'blog-store', 'Blog Store');
        $this->get('http://blog.example.test/store/blog-store/blog/pick-a-speaker')->assertNotFound();
    }

    public function test_a_reseller_store_shows_the_company_banners_until_the_reseller_sets_its_own(): void
    {
        [$company, $setting] = $this->store('banner.example.test');
        $kettle = $this->product($company, 'Banner Kettle');
        $reseller = $this->reseller($company, 'banner-store', 'Banner Store');
        ResellerProduct::query()->create(['customer_id' => $reseller->getKey(), 'product_id' => $kettle->getKey(), 'is_active' => true]);

        foreach ([1 => 'Company Hero Heading', 2 => 'Company Side Heading'] as $position => $heading) {
            StorefrontSlide::query()->create([
                'company_id' => $company->getKey(), 'theme' => StorefrontThemeRegistry::MARKET_HUB, 'template' => StorefrontThemeRegistry::MARKET_HUB_HOME,
                'heading' => $heading, 'image' => 'slides/company-'.$position.'.png', 'sort_order' => $position, 'is_active' => true,
            ]);
        }

        $this->get('http://banner.example.test/store/banner-store')->assertOk()
            ->assertSee('Company Hero Heading')
            ->assertSee('Company Side Heading')
            ->assertSee('slides/company-1.png', false);

        // The reseller's own text replaces all of the company's text in that place (never mixed); the picture stays.
        $reseller->forceFill(['reseller_banners' => ['1' => ['heading' => 'Our Eid Collection', 'text' => 'Fresh stock every week']]])->save();

        $this->get('http://banner.example.test/store/banner-store')->assertOk()
            ->assertSee('Our Eid Collection')
            ->assertSee('Fresh stock every week')
            ->assertDontSee('Company Hero Heading')
            ->assertSee('slides/company-1.png', false)
            ->assertSee('Company Side Heading');

        // The company's own site never shows the reseller's banner.
        $this->get('http://banner.example.test/')->assertOk()
            ->assertSee('Company Hero Heading')
            ->assertDontSee('Our Eid Collection');
    }

    public function test_the_announcement_label_and_link_come_from_the_settings(): void
    {
        [$company, $setting] = $this->store('bar.example.test');
        $setting->forceFill([
            'marketplace_utility_bar_enabled' => true,
            'marketplace_utility_bar_text' => 'Get 10% off your first order',
            'marketplace_utility_bar_label' => 'Special',
            'marketplace_utility_bar_link_label' => 'Register now',
            'marketplace_utility_bar_link_url' => 'https://bar.example.test/register',
        ])->save();

        $this->get('http://bar.example.test/')->assertOk()
            ->assertSeeInOrder(['Special', 'Get 10% off your first order', 'Register now'])
            ->assertSee('href="https://bar.example.test/register"', false);

        // Without a link address the link text stays hidden.
        $setting->forceFill(['marketplace_utility_bar_link_url' => null])->save();
        $this->get('http://bar.example.test/')->assertOk()->assertDontSee('Register now');
    }

    /** @return array{0: Company, 1: StorefrontSetting} */
    protected function store(string $domain): array
    {
        $company = Company::query()->create([
            'name' => 'Hub '.$domain, 'slug' => Str::slug($domain), 'domain' => $domain, 'domain_verified' => true,
            'invoice_prefix' => strtoupper(Str::random(4)), 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka',
            'is_active' => true, 'reseller_module_enabled' => true,
        ])->fresh();
        $setting = StorefrontSetting::query()->create([
            'company_id' => $company->getKey(), 'theme_color' => '#0F766E', 'is_published' => true,
            'storefront_theme' => StorefrontThemeRegistry::MARKET_HUB, 'homepage_template' => StorefrontThemeRegistry::MARKET_HUB_HOME,
            'new_customer_delivery_advance_enabled' => false,
        ]);
        app(CompanyContext::class)->set($company);

        return [$company, $setting];
    }

    protected function reseller(Company $company, string $slug, string $storeName): Customer
    {
        $reseller = Customer::query()->create([
            'company_id' => $company->getKey(), 'name' => 'Reseller '.$slug, 'phone' => '019'.random_int(10000000, 99999999),
            'reseller_status' => 'approved', 'reseller_slug' => $slug, 'business_name' => $storeName, 'is_active' => true,
        ]);
        $reseller->forceFill(['reseller_store_name' => $storeName])->save();

        return $reseller;
    }

    protected function product(Company $company, string $name, array $attributes = []): Product
    {
        static $n = 0;
        $n++;

        return Product::query()->create([
            'company_id' => $company->getKey(), 'name' => $name, 'sku' => 'HUBF-'.$n, 'price' => 500, 'sale_price' => 500, 'cost_price' => 300,
            'stock' => 10, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
            ...$attributes,
        ]);
    }
}
