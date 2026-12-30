<?php

namespace App\Filament\Reseller\Pages;

use App\Filament\Reseller\Concerns\WarnsWhenStoreNotSetUp;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ResellerProduct;
use App\Services\CompanyContext;
use App\Services\ResellerPricing;
use App\Services\ResellerTeamService;
use App\Support\BanglaDigits;
use App\Support\BanglishSearch;
use App\Support\CompanyMedia;
use App\Support\Locale\ContentLocale;
use App\Support\MoneyFormatter;
use App\Support\ResellerBuyingRate;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * Reseller portal Phase 4 (13_RESELLER_PORTAL_PLAN.md §3 row 3): the
 * company catalog with an "in my store" switch, the reseller's own price
 * (never below the wholesale-tier-derived base price -- ResellerPricing is
 * the single source of truth for that floor, same rule the storefront's own
 * price-update endpoint enforces), and per-product share/download actions.
 *
 * The page is the phone-first "quick edit list" the owner picked on
 * 2026-11-05 (design C): a summary strip with search and the three counts, a
 * compact row per product, and the tapped row opening in place with a price
 * stepper, +10/+20/+30% chips, the live profit and the share actions (with a
 * ready caption for a post). The list is ordered by name, profit or newest. It is a
 * plain Livewire view, not a Filament table (a table layout could not give the
 * chips, stepper and live profit).
 *
 * Picks and prices are loaded once per request into $picks (product_id =>
 * ['is_active' => bool, 'price' => ?float]) and mutated in place so the list
 * doesn't re-query ResellerProduct for every row.
 */
class Products extends Page
{
    use WarnsWhenStoreNotSetUp;

    /** How much the - / + buttons move the price. */
    public const PRICE_STEP = 10;

    /** How many products one "Show more" adds. */
    public const PAGE_SIZE = 20;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected string $view = 'filament.reseller.pages.products';

    protected static ?int $navigationSort = 5;

    public static function getNavigationLabel(): string
    {
        return __('Products');
    }

    /** @var array<int, array{is_active: bool, price: ?float, variant_prices: array<int, float>}> */
    public array $picks = [];

    protected ?ResellerBuyingRate $buyingRate = null;

    /** Search box: product name or SKU. In the address, so the Dashboard can link to one product. */
    #[Url]
    public string $search = '';

    /** all | in_store | not_added | no_rate | low_stock */
    public string $filter = 'all';

    /** name | profit | newest */
    public string $sort = 'name';

    public ?int $categoryId = null;

    /** How many products are listed (grows with "Show more"). */
    public int $limit = self::PAGE_SIZE;

    /** The product whose row is open. */
    public ?int $expanded = null;

    /** Select mode: checkboxes on the rows and the bulk bar. */
    public bool $selecting = false;

    /** @var array<int, int|string> */
    public array $selected = [];

    public static function canAccess(array $parameters = []): bool
    {
        $reseller = Filament::auth()->user();

        return $reseller instanceof Customer && $reseller->isApprovedReseller();
    }

    public function getTitle(): string
    {
        return __('Products');
    }

    /** The page draws its own title in the summary strip. */
    public function getHeading(): string|Htmlable
    {
        return '';
    }

    public function mount(): void
    {
        $this->reloadPicks();
    }

    public function reseller(): Customer
    {
        /** @var Customer $customer */
        $customer = Filament::auth()->user();

        return $customer;
    }

    protected function company(): Company
    {
        /** @var Company $company */
        $company = app(CompanyContext::class)->company();

        return $company;
    }

    public function currency(): string
    {
        return $this->company()->currency ?: 'BDT';
    }

    /** What this reseller adds to the company's wholesale price (their team leader's share included): the one way to "Your cost". */
    protected function buyingRate(): ResellerBuyingRate
    {
        return $this->buyingRate ??= ResellerBuyingRate::for($this->reseller());
    }

    protected function reloadPicks(): void
    {
        $this->picks = ResellerProduct::query()
            ->where('customer_id', $this->reseller()->getKey())
            ->get(['product_id', 'is_active', 'price', 'variant_prices'])
            ->mapWithKeys(fn (ResellerProduct $row): array => [
                (int) $row->product_id => [
                    'is_active' => (bool) $row->is_active,
                    'price' => $row->price === null ? null : (float) $row->price,
                    'variant_prices' => collect($row->variant_prices ?? [])
                        ->filter(fn ($price): bool => is_numeric($price))
                        ->mapWithKeys(fn ($price, $variantId): array => [(int) $variantId => (float) $price])
                        ->all(),
                ],
            ])
            ->all();
    }

    // ---- the list -----------------------------------------------------

    /** What the reseller can pick from: the company's active, available products that are in stock (or open for pre-order). */
    protected function catalogQuery(): Builder
    {
        return Product::query()
            ->where('is_active', true)
            ->where('status', Product::STATUS_AVAILABLE)
            ->availableToBuy();
    }

    /** Products with no wholesale rate to sell from (a plain product without explicit reseller rate or tiers, or a variable one with no active variation carrying a rate). */
    protected function withoutWholesaleRate(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $plain) => $plain
                ->where('has_variants', false)
                ->where(fn (Builder $rate) => $rate->whereNull('reseller_wholesale_rate')->orWhere('reseller_wholesale_rate', '<=', 0))
                ->where(fn (Builder $tiers) => $tiers->whereNull('tier_prices')->orWhereJsonLength('tier_prices', 0)))
            ->orWhere(fn (Builder $variable) => $variable
                ->where('has_variants', true)
                ->whereDoesntHave('variants', fn (Builder $variants) => $variants
                    ->where('is_active', true)
                    ->where(fn (Builder $rate) => $rate
                        ->where('reseller_wholesale_rate', '>', 0)
                        ->orWhere('sale_price', '>', 0)))
                ->where(fn (Builder $parent) => $parent
                    ->whereNull('sale_price')
                    ->orWhere('sale_price', '<=', 0)
                    ->orWhereDoesntHave('variants', fn (Builder $variants) => $variants
                        ->where('is_active', true)
                        ->whereNull('sale_price')))));
    }

    protected function filteredQuery(): Builder
    {
        $query = $this->catalogQuery();

        if (trim($this->search) !== '') {
            BanglishSearch::apply($query, $this->search);
        }

        if ($this->categoryId) {
            $query->where('category_id', $this->categoryId);
        }

        return match ($this->filter) {
            'in_store' => $query->whereIn('id', $this->activePickedProductIds()),
            'not_added' => $query->whereNotIn('id', $this->activePickedProductIds()),
            'no_rate' => $this->withoutWholesaleRate($query),
            'low_stock' => $this->runningLow($query),
            default => $query,
        };
    }

    /** @return SupportCollection<int, Product> */
    #[Computed]
    public function products(): SupportCollection
    {
        if ($this->sort === 'profit') {
            return $this->mostProfitable($this->filteredQuery(), $this->limit + 1);
        }

        return $this->filteredQuery()
            ->with(['category', 'variants'])
            ->when($this->sort === 'newest', fn (Builder $q) => $q->orderByDesc('created_at')->orderByDesc('id'))
            ->when($this->sort !== 'newest', fn (Builder $q) => $q->orderBy('name')->orderBy('id'))
            ->limit($this->limit + 1)
            ->get();
    }

    /**
     * The $limit products this reseller would earn most on per piece, those they cannot price last. The cost comes
     * from tier prices and reseller rates that the database cannot compare, so it is worked out here, a few hundred
     * products at a time, keeping only each one's figure.
     *
     * @return SupportCollection<int, Product>
     */
    protected function mostProfitable(Builder $query, int $limit): SupportCollection
    {
        $rate = $this->buyingRate();
        $ranked = [];

        (clone $query)->with('variants')->chunkById(200, function (Collection $products) use (&$ranked, $rate): void {
            foreach ($products as $product) {
                $ranked[] = [(int) $product->getKey(), $this->possibleProfit($product, $rate) ?? -1.0, mb_strtolower((string) $product->name)];
            }
        });

        usort($ranked, fn (array $a, array $b): int => [$b[1], $a[2], $a[0]] <=> [$a[1], $b[2], $b[0]]);
        $ids = array_column(array_slice($ranked, 0, $limit), 0);
        $found = $query->with(['category', 'variants'])->whereIn('id', $ids)->get()->keyBy(fn (Product $product): int => (int) $product->getKey());

        return SupportCollection::make($ids)->map(fn (int $id): ?Product => $found->get($id))->filter()->values();
    }

    /**
     * Profit per piece at the reseller's own price, or at the suggested one while they have set none; a variable
     * product counts its best variation. Null when there is no cost to work from.
     */
    protected function possibleProfit(Product $record, ResellerBuyingRate $rate): ?float
    {
        $pick = $this->picks[$record->getKey()] ?? null;
        $pick = ($pick['is_active'] ?? false) ? $pick : null;

        if (! $record->has_variants) {
            $base = ResellerPricing::basePrice($record, $rate);

            return $base === null ? null : max(0.0, ($pick['price'] ?? $record->resellerSuggestedPrice()) - $base);
        }

        return $record->variants
            ->where('is_active', true)
            ->map(function (ProductVariant $variant) use ($record, $pick, $rate): ?float {
                // A variation without its own price falls back to the product's: no query per variation.
                $variant->setRelation('product', $record);
                $cost = $variant->resellerCost($rate);
                $price = ResellerPricing::variantPrice($variant, $pick['variant_prices'][$variant->getKey()] ?? null, $rate);

                return $cost === null || $price === null ? null : max(0.0, $price - $cost);
            })
            ->max();
    }

    public function updatedSort(): void
    {
        $this->resetList();
    }

    #[Computed]
    public function hasMore(): bool
    {
        return $this->products()->count() > $this->limit;
    }

    /**
     * Products at or under the store's own "reorder level". A pre-order product has no stock to run out of.
     *
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    protected function runningLow(Builder $query): Builder
    {
        return $query->where('is_preorder', false)->where('reorder_level', '>', 0)->whereColumn('stock', '<=', 'reorder_level');
    }

    /** @return array{in_store: int, not_added: int, no_rate: int, low_stock: int} */
    #[Computed]
    public function counts(): array
    {
        $inStore = $this->catalogQuery()->whereIn('id', $this->activePickedProductIds())->count();
        $total = $this->catalogQuery()->count();

        return [
            'in_store' => $inStore,
            'not_added' => $total - $inStore,
            'no_rate' => $this->withoutWholesaleRate($this->catalogQuery())->count(),
            'low_stock' => $this->runningLow($this->catalogQuery())->count(),
        ];
    }

    /** @return SupportCollection<int, string> */
    #[Computed]
    public function categories(): SupportCollection
    {
        return Product::query()
            ->where('is_active', true)
            ->where('status', Product::STATUS_AVAILABLE)
            ->whereNotNull('category_id')
            ->with('category:id,name')
            ->get(['id', 'category_id'])
            ->pluck('category.name', 'category_id')
            ->filter()
            ->sort();
    }

    public function updatedSearch(): void
    {
        $this->resetList();
    }

    public function updatedCategoryId(): void
    {
        $this->categoryId = $this->categoryId ?: null;
        $this->resetList();
    }

    public function setFilter(string $filter): void
    {
        // Tapping the open count again goes back to all products.
        $this->filter = ($this->filter === $filter || ! in_array($filter, ['in_store', 'not_added', 'no_rate', 'low_stock'], true)) ? 'all' : $filter;
        $this->resetList();
    }

    public function showMore(): void
    {
        $this->limit += self::PAGE_SIZE;
        unset($this->products, $this->hasMore);
    }

    protected function resetList(): void
    {
        $this->limit = self::PAGE_SIZE;
        $this->expanded = null;
        $this->selected = [];
        unset($this->products, $this->hasMore, $this->counts);
    }

    public function toggleExpand(int $productId): void
    {
        $this->expanded = $this->expanded === $productId ? null : $productId;
    }

    public function toggleSelecting(): void
    {
        $this->selecting = ! $this->selecting;
        $this->selected = [];
        $this->expanded = null;
    }

    public function toggleSelected(int $productId): void
    {
        $this->selected = in_array($productId, array_map('intval', $this->selected), true)
            ? array_values(array_filter($this->selected, fn ($id): bool => (int) $id !== $productId))
            : [...$this->selected, $productId];
    }

    // ---- one row's numbers --------------------------------------------

    /**
     * Everything a row needs, for the signed-in reseller only: the labels,
     * the numeric price and profit the stepper starts from, and the share
     * links.
     *
     * @return array<string, mixed>
     */
    public function rowFor(Product $record): array
    {
        $rate = $this->buyingRate();
        $currency = $this->currency();
        $pick = $this->picks[$record->getKey()] ?? null;
        $inStore = (bool) ($pick['is_active'] ?? false);
        $base = ResellerPricing::basePrice($record, $rate);
        $money = fn (float $amount): string => MoneyFormatter::screenCurrency($amount, $currency);

        if ($record->has_variants) {
            $rows = $this->variationRows($record);
            $suggested = array_filter(array_column($rows, 'suggested'), fn ($price): bool => $price !== null);
            $costs = array_filter(array_column($rows, 'cost'), fn ($cost): bool => $cost !== null);
            $commissions = array_filter(array_column($rows, 'commission'), fn ($commission): bool => $commission !== null);

            $suggestedLabel = $suggested === [] ? '—' : __('From :amount', ['amount' => $money(min($suggested))]);
            $costLabel = $costs === [] ? __('No wholesale rate') : __('From :amount', ['amount' => $money(min($costs))]);
            $priceLabel = $inStore ? __('Per variation') : '—';
            $profitLabel = ! $inStore || $commissions === []
                ? '—'
                : (min($commissions) === max($commissions)
                    ? $money(min($commissions))
                    : MoneyFormatter::screenNumber(min($commissions)).' – '.$money(max($commissions)));
            $price = null;
            $profit = null;
            $hasRate = $costs !== [];
            $subtitle = __('Variations: :count', ['count' => BanglaDigits::number(count($rows))]);
        } else {
            $suggestedRaw = $record->resellerSuggestedPrice();
            $price = $inStore ? ($pick['price'] ?? $suggestedRaw) : null;
            $profit = $base !== null && $price !== null ? max(0, $price - $base) : null;

            $suggestedLabel = $money($suggestedRaw);
            $costLabel = $base === null ? __('No wholesale rate') : $money($base);
            $priceLabel = $price === null ? '—' : $money($price);
            $profitLabel = $profit === null ? '—' : $money($profit);
            $hasRate = $base !== null;
            $subtitle = $record->sku;
        }

        $caption = $inStore && $this->expanded === (int) $record->getKey() ? $this->captionFor($record) : null;

        return [
            'caption' => $caption,
            'id' => (int) $record->getKey(),
            'name' => $record->name,
            'subtitle' => collect([$subtitle, $record->category?->name])->filter()->implode(' · '),
            'image' => CompanyMedia::filamentPublicUrl($record->image ?: Arr::first($record->gallery_images ?? []), $record),
            'hasVariants' => (bool) $record->has_variants,
            'hasRate' => $hasRate,
            'inStore' => $inStore,
            'lowStock' => ! $record->is_preorder && (int) $record->reorder_level > 0 && $record->isLowStock(),
            'suggested' => $suggestedLabel,
            'cost' => $costLabel,
            'priceLabel' => $priceLabel,
            'profitLabel' => $profitLabel,
            'hasProfit' => $profitLabel !== '—',
            'price' => $price,
            'profit' => $profit,
            'canPrice' => $inStore && ! $record->has_variants && $base !== null,
            'hasPhotos' => $record->allImagePaths() !== [],
            'whatsappUrl' => 'https://wa.me/?text='.rawurlencode($record->name.' -- '.$this->storeProductUrl($record)),
            'storeUrl' => $this->storeProductUrl($record),
            'photosUrl' => route('reseller.portal.products.photos', $record),
        ];
    }

    /**
     * The text a reseller pastes into a post: the product's name and short description, their own price and the
     * link to it in their store. Null while they have no price for it (nothing is filled in for them).
     */
    protected function captionFor(Product $record): ?string
    {
        $pick = $this->picks[$record->getKey()];
        $prices = $record->has_variants
            ? array_filter(array_column($this->variationRows($record), 'price'), fn ($price): bool => $price !== null)
            : [$pick['price'] ?? $record->resellerSuggestedPrice()];
        $prices = array_filter($prices, fn (float $price): bool => $price > 0);

        if ($prices === []) {
            return null;
        }

        $money = fn (float $amount): string => MoneyFormatter::screenCurrency($amount, $this->currency());
        $locale = ContentLocale::current();
        $text = $record->translated('short_description', $locale) ?: $record->translated('description', $locale);
        $text = html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '<br/>', '<br />', '</li>'], "\n", (string) $text)), ENT_QUOTES);
        $text = Str::limit(trim((string) preg_replace("/[ \t]*\R\s*/u", "\n", $text)), 300);

        return collect([
            $record->translated('name', $locale),
            $text,
            __('Price: :price', ['price' => min($prices) === max($prices)
                ? $money(min($prices))
                : $money(min($prices)).' – '.$money(max($prices))]),
            __('Order here: :link', ['link' => $this->storeProductUrl($record)]),
        ])->filter()->implode("\n\n");
    }

    // ---- what the row buttons do --------------------------------------

    /** The product, only if it is in the reseller's own company catalog. */
    protected function findProduct(int $productId): Product
    {
        return $this->catalogQuery()->with(['category', 'variants'])->findOrFail($productId);
    }

    public function toggleStore(int $productId): void
    {
        $record = $this->findProduct($productId);
        $inStore = ! ($this->picks[$productId]['is_active'] ?? false);

        $this->setInStore($record, $inStore);
        // A product just added opens, so its price can be set straight away.
        $this->expanded = $inStore ? $productId : $this->expanded;
        $this->refreshLists();
    }

    /** Tapping - or + moves the price by PRICE_STEP, never below what the reseller pays. */
    public function stepPrice(int $productId, int $direction): void
    {
        $record = $this->findProduct($productId);
        $rate = $this->buyingRate();
        $base = ResellerPricing::basePrice($record, $rate);
        $current = $this->picks[$productId]['price'] ?? $record->resellerSuggestedPrice();

        if ($record->has_variants || $base === null || ! ($this->picks[$productId]['is_active'] ?? false)) {
            return;
        }

        $this->setPrice($record, max($base, round($current + ($direction >= 0 ? 1 : -1) * self::PRICE_STEP, 2)), $rate);
    }

    /** The price typed into the box; blank goes back to the suggested price. */
    public function savePrice(int $productId, mixed $value): void
    {
        $record = $this->findProduct($productId);

        $this->setPrice($record, $value === null || trim((string) $value) === '' || ! is_numeric($value) ? null : (float) $value, $this->buyingRate());
    }

    /** The +10 / +20 / +30 % and "= Suggested" chips (0 = the suggested price itself). */
    public function applyPercent(int $productId, float $percent): void
    {
        $record = $this->findProduct($productId);

        $this->applySuggestedPercent($record, $percent, $this->buyingRate())
            ? $this->notifyDone(__('Price updated.'))
            : Notification::make()->title(__('This product has no wholesale rate, so its price cannot be set.'))->warning()->send();
    }

    protected function refreshLists(): void
    {
        unset($this->products, $this->hasMore, $this->counts);
    }

    // ---- actions (modals) ---------------------------------------------

    public function viewDetailsAction(): Action
    {
        return Action::make('viewDetails')
            ->label(__('Details'))
            ->slideOver()
            ->modalWidth('3xl')
            ->modalHeading(fn (array $arguments): string => $this->findProduct((int) ($arguments['product'] ?? 0))->name)
            ->modalContent(fn (array $arguments) => view('filament.reseller.pages.partials.product-details', $this->detailsFor($this->findProduct((int) ($arguments['product'] ?? 0)))))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('Close'));
    }

    public function variationPricesAction(): Action
    {
        return Action::make('variationPrices')
            ->label(__('Variation prices'))
            ->modalHeading(fn (array $arguments): string => __('Variation prices: :name', ['name' => $this->findProduct((int) ($arguments['product'] ?? 0))->name]))
            ->modalDescription(__('Set the price your customer pays for each variation, never below what you pay the store. Leave a price empty to use the suggested price.'))
            ->schema(fn (array $arguments): array => $this->variationFields($this->findProduct((int) ($arguments['product'] ?? 0))))
            ->fillForm(fn (array $arguments): array => $this->variationFormState($this->findProduct((int) ($arguments['product'] ?? 0))))
            ->modalSubmitActionLabel(__('Save changes'))
            ->action(fn (array $arguments, array $data) => $this->saveVariationPrices($this->findProduct((int) ($arguments['product'] ?? 0)), $data));
    }

    public function bulkAddToStoreAction(): Action
    {
        return Action::make('bulkAddToStore')
            ->label(__('Add to store'))
            ->icon(Heroicon::OutlinedPlus)
            ->action(function (): void {
                $records = $this->selectedRecords();

                foreach ($records as $record) {
                    $this->setInStore($record, true);
                }

                $this->afterBulk(__('Added :count products to your store.', ['count' => $records->count()]));
            });
    }

    public function bulkRemoveFromStoreAction(): Action
    {
        return Action::make('bulkRemoveFromStore')
            ->label(__('Remove from store'))
            ->icon(Heroicon::OutlinedMinus)
            ->color('danger')
            ->requiresConfirmation()
            ->action(function (): void {
                $records = $this->selectedRecords();

                foreach ($records as $record) {
                    $this->setInStore($record, false);
                }

                $this->afterBulk(__('Removed :count products from your store.', ['count' => $records->count()]));
            });
    }

    public function bulkSetPriceAction(): Action
    {
        return Action::make('bulkSetPrice')
            ->label(__('Set price = suggested + %'))
            ->icon(Heroicon::OutlinedCalculator)
            ->modalSubmitActionLabel(__('Save changes'))
            ->schema([
                TextInput::make('percent')
                    ->label(__('Percent above suggested price'))
                    ->numeric()
                    ->default(0)
                    ->minValue(-100)
                    ->required(),
            ])
            ->action(function (array $data): void {
                $percent = (float) $data['percent'];
                $rate = $this->buyingRate();
                $updated = 0;
                $skipped = 0;

                foreach ($this->selectedRecords() as $record) {
                    $this->applySuggestedPercent($record, $percent, $rate) ? $updated++ : $skipped++;
                }

                $this->afterBulk(__('Updated the price for :updated products (:skipped skipped -- not in your store or no wholesale rate).', [
                    'updated' => $updated,
                    'skipped' => $skipped,
                ]));
            });
    }

    /** The ticked products, only those of the reseller's own company catalog. */
    protected function selectedRecords(): Collection
    {
        return $this->catalogQuery()
            ->with(['category', 'variants'])
            ->whereIn('id', array_map('intval', $this->selected))
            ->get();
    }

    protected function afterBulk(string $message): void
    {
        $this->selected = [];
        $this->refreshLists();
        $this->notifyDone($message);
    }

    /**
     * Everything the details slide-over shows. Only the product's own facts
     * and the signed-in reseller's own cost, price and commission: the
     * picks come from $this->picks (this reseller's rows only), the cost is
     * the company-wide rate, and no other reseller's data is ever read.
     * The company's purchase cost and wholesale tiers are not shown.
     *
     * @return array<string, mixed>
     */
    public function detailsFor(Product $record): array
    {
        $rate = $this->buyingRate();
        $base = ResellerPricing::basePrice($record, $rate);
        $pick = $this->picks[$record->getKey()] ?? null;
        $inStore = (bool) ($pick['is_active'] ?? false);
        $suggested = $record->resellerSuggestedPrice();
        $yourPrice = $inStore ? ($pick['price'] ?? $suggested) : null;

        return [
            'product' => $record->loadMissing(['category', 'variants']),
            'currency' => $this->company()->currency ?: 'BDT',
            'images' => $record->allImagePaths(),
            'activeVariants' => $record->variants->where('is_active', true)->values(),
            'variationRows' => $this->variationRows($record),
            'cost' => $base,
            'suggested' => $suggested,
            'inStore' => $inStore,
            'yourPrice' => $yourPrice,
            'commission' => $base !== null && $yourPrice !== null ? max(0, $yourPrice - $base) : null,
            'teamRows' => $this->teamRows($record),
            'storeUrl' => $this->storeProductUrl($record),
            'storeSetUp' => $this->storeIsSetUp(),
        ];
    }

    /**
     * For a team leader only: what a member of their team pays for one piece and the leader's share of it, for the
     * product or each of its active variations. Empty for everyone else, so a member never sees how their price is made.
     *
     * @return list<array{label: string, price: float, share: float}>
     */
    protected function teamRows(Product $record): array
    {
        $setting = ResellerTeamService::setting($this->reseller());

        if (! $this->reseller()->isTeamLeader() || ! $setting?->reseller_team_enabled) {
            return [];
        }

        $rate = new ResellerBuyingRate((float) ($setting->reseller_cost_per_unit ?? 0), max(0.0, (float) $setting->reseller_team_rate));
        $variants = $record->variants->where('is_active', true)->values();

        return ($variants->isEmpty() ? collect([null]) : $variants)
            ->map(function (?ProductVariant $variant) use ($record, $rate): ?array {
                $price = ResellerPricing::storeRateFor($record, $variant, $rate);

                return $price === null ? null : [
                    'label' => (string) $variant?->label(),
                    'price' => $price,
                    'share' => (float) ResellerPricing::teamShare($record, $variant, $rate),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * What this reseller sees for each active variation of $record: the
     * suggested selling price (the admin's; null when none), what they pay
     * the store (its wholesale price plus the reseller cost per unit; null
     * when the variation has no price), their own customer price (their pick,
     * else the suggested one; null when neither is set, so it cannot be sold)
     * and the commission per unit. Only this reseller's own saved prices are
     * read.
     *
     * @return list<array{variant: ProductVariant, suggested: ?float, cost: ?float, price: ?float, commission: ?float}>
     */
    protected function variationRows(Product $record): array
    {
        $pick = $this->picks[$record->getKey()] ?? null;
        $inStore = (bool) ($pick['is_active'] ?? false);

        return $record->variants
            ->where('is_active', true)
            ->map(function (ProductVariant $variant) use ($pick, $inStore): array {
                $cost = $variant->resellerCost($this->buyingRate());
                $price = $inStore ? ResellerPricing::variantPrice($variant, $pick['variant_prices'][$variant->getKey()] ?? null, $this->buyingRate()) : null;

                return [
                    'variant' => $variant,
                    'suggested' => $variant->resellerSuggestedPrice(),
                    'cost' => $cost,
                    'price' => $price,
                    'commission' => $cost !== null && $price !== null ? max(0.0, round($price - $cost, 2)) : null,
                ];
            })
            ->values()
            ->all();
    }

    /** @return list<TextInput> */
    protected function variationFields(Product $record): array
    {
        $currency = $this->company()->currency ?: 'BDT';

        return collect($this->variationRows($record))
            ->map(fn (array $row): TextInput => TextInput::make('price_'.$row['variant']->getKey())
                ->label($row['variant']->label() ?: ($row['variant']->sku ?: '#'.$row['variant']->getKey()))
                ->numeric()
                ->prefix($currency)
                ->minValue($row['cost'])
                ->disabled($row['cost'] === null)
                ->placeholder($row['suggested'] === null ? null : MoneyFormatter::screenNumber($row['suggested']))
                // info-tip:keep (live values: what the reseller pays and the suggested price)
                ->helperText(match (true) {
                    $row['cost'] === null => __('This variation has no price yet, so it cannot be sold.'),
                    $row['suggested'] === null => __('You pay :cost. There is no suggested price, so set yours to sell it.', ['cost' => MoneyFormatter::screenCurrency($row['cost'], $currency)]),
                    default => __('You pay :cost. Suggested price :suggested.', ['cost' => MoneyFormatter::screenCurrency($row['cost'], $currency), 'suggested' => MoneyFormatter::screenCurrency($row['suggested'], $currency)]),
                }))
            ->all();
    }

    /** @return array<string, ?float> */
    protected function variationFormState(Product $record): array
    {
        $saved = $this->picks[$record->getKey()]['variant_prices'] ?? [];

        return collect($this->variationRows($record))
            ->mapWithKeys(fn (array $row): array => ['price_'.$row['variant']->getKey() => $row['cost'] === null ? null : ($saved[$row['variant']->getKey()] ?? null)])
            ->all();
    }

    /**
     * Saves the reseller's customer price for each variation that has a
     * price. A price below it is refused; a blank one goes back to the
     * suggested price. Only this reseller's own pick is changed.
     *
     * @param  array<string, mixed>  $data
     */
    protected function saveVariationPrices(Product $record, array $data): void
    {
        $pick = ResellerProduct::query()
            ->where('customer_id', $this->reseller()->getKey())
            ->where('product_id', $record->getKey())
            ->first();

        if (! $pick) {
            Notification::make()->title(__('Add this product to your store first.'))->warning()->send();

            return;
        }

        $prices = [];

        foreach ($record->variants->where('is_active', true) as $variant) {
            $cost = $variant->resellerCost($this->buyingRate());
            $raw = $data['price_'.$variant->getKey()] ?? null;

            if ($cost === null || $raw === null || $raw === '') {
                continue;
            }

            $price = round((float) $raw, 2);

            if ($price < $cost) {
                Notification::make()
                    ->title(__('Your price for :variation must be at least :amount.', ['variation' => $variant->label(), 'amount' => MoneyFormatter::screenNumber($cost)]))
                    ->danger()
                    ->send();

                return;
            }

            $prices[$variant->getKey()] = $price;
        }

        $pick->update(['variant_prices' => $prices === [] ? null : $prices]);
        $this->reloadPicks();

        $this->notifyDone(__('Variation prices saved.'));
    }

    /** Sets every variation that has a suggested price to it + $percent (never below its store price). */
    protected function setVariationPricesFromSuggested(Product $record, float $percent): bool
    {
        $pick = ResellerProduct::query()
            ->where('customer_id', $this->reseller()->getKey())
            ->where('product_id', $record->getKey())
            ->first();
        $prices = [];

        foreach ($record->variants->where('is_active', true) as $variant) {
            $cost = $variant->resellerCost($this->buyingRate());
            $suggested = $variant->resellerSuggestedPrice();

            // A variation with no suggested price has nothing to add the percent to.
            if ($cost !== null && $suggested !== null) {
                $prices[$variant->getKey()] = max(round($suggested * (1 + $percent / 100), 2), $cost);
            }
        }

        if (! $pick || $prices === []) {
            return false;
        }

        $pick->update(['variant_prices' => $prices]);
        $this->reloadPicks();

        return true;
    }

    /**
     * Sets the reseller's price for one product to its suggested price + $percent
     * (never below the base price; each priced variation for a variable product).
     * False when the product is not in the store or has no wholesale rate.
     */
    protected function applySuggestedPercent(Product $record, float $percent, ResellerBuyingRate $rate): bool
    {
        $inStore = $this->picks[$record->getKey()]['is_active'] ?? false;

        if ($record->has_variants) {
            return $inStore && $this->setVariationPricesFromSuggested($record, $percent);
        }

        $base = ResellerPricing::basePrice($record, $rate);

        if (! $inStore || $base === null) {
            return false;
        }

        $price = round($record->resellerSuggestedPrice() * (1 + $percent / 100), 2);
        $this->setPrice($record, max($price, $base), $rate);

        return true;
    }

    protected function setInStore(Product $record, bool $inStore): void
    {
        $existing = ResellerProduct::query()
            ->where('customer_id', $this->reseller()->getKey())
            ->where('product_id', $record->getKey())
            ->first();

        if ($inStore && ! $existing) {
            ResellerProduct::query()->create([
                'customer_id' => $this->reseller()->getKey(),
                'product_id' => $record->getKey(),
                'is_active' => true,
            ]);
        } elseif (! $inStore && $existing) {
            $existing->delete();
        }

        $this->reloadPicks();
    }

    protected function setPrice(Product $record, ?float $price, ResellerBuyingRate $rate): ?float
    {
        $pick = ResellerProduct::query()
            ->where('customer_id', $this->reseller()->getKey())
            ->where('product_id', $record->getKey())
            ->first();

        if (! $pick) {
            Notification::make()
                ->title(__('Add this product to your store first.'))
                ->warning()
                ->send();

            return $this->picks[$record->getKey()]['price'] ?? null;
        }

        $base = ResellerPricing::basePrice($record, $rate);

        if ($base !== null && $price !== null && $price < $base) {
            Notification::make()
                ->title(__('Your price must be at least :amount.', ['amount' => MoneyFormatter::screenNumber($base)]))
                ->danger()
                ->send();

            return $pick->price === null ? null : (float) $pick->price;
        }

        $pick->update(['price' => $price === null ? null : round($price, 2)]);
        $this->reloadPicks();

        return $price;
    }

    /** @return array<int, int> */
    protected function activePickedProductIds(): array
    {
        return SupportCollection::make($this->picks)
            ->filter(fn (array $pick): bool => $pick['is_active'])
            ->keys()
            ->all();
    }

    protected function storeProductUrl(Product $record): string
    {
        $company = $this->company();
        $reseller = $this->reseller();

        return 'https://'.$company->domain.route('storefront.reseller_store.products.show', [$reseller->reseller_slug, $record->slug], false);
    }

    protected function notifyDone(string $message): void
    {
        Notification::make()->title($message)->success()->send();
    }
}
