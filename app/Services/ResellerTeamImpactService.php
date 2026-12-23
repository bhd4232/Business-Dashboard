<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StorefrontSetting;
use App\Support\ResellerBuyingRate;
use Illuminate\Database\Eloquent\Builder;

/**
 * What a team rate would do, before the company sets it: the team price of some products, and what resellers would have
 * paid more for the orders already delivered. It only reads; the company's own part is the same with any rate.
 */
class ResellerTeamImpactService
{
    public const DAYS = 30;

    /**
     * The products resellers bought most in the last days (or, with none sold yet, the newest ones).
     *
     * @return list<array{name: string, company: float, team: float, share: float}>
     */
    public function products(Company $company, float $percent, int $limit = 5): array
    {
        $rate = new ResellerBuyingRate((float) ($this->setting($company)?->reseller_cost_per_unit ?? 0), max(0.0, $percent));
        $sold = OrderItem::query()
            ->whereNotNull('product_id')
            ->whereIn('order_id', $this->orders($company)->select('id'))
            ->toBase()
            ->selectRaw('product_id, sum(quantity) as pieces')
            ->groupBy('product_id')
            ->orderByDesc('pieces')
            ->orderBy('product_id')
            ->limit($limit * 3)
            ->pluck('product_id');
        $products = Product::query()
            ->where('company_id', $company->getKey())
            ->with('variants')
            ->when($sold->isNotEmpty(), fn ($query) => $query->whereKey($sold), fn ($query) => $query->where('is_active', true)->latest('id')->limit($limit * 3))
            ->get()
            ->sortBy(fn (Product $product): int => (int) $sold->search($product->getKey()));

        return $products
            ->map(fn (Product $product): ?array => $this->productRow($product, $rate))
            ->filter()
            ->take($limit)
            ->values()
            ->all();
    }

    /**
     * The resellers' orders delivered in the last days, as they were and with the team rate on top. `cost` is what the
     * company got for the products, `added` what members would have paid their leaders, `lines` the products sold cash on
     * delivery and `below` how many of those were sold for less than the team price.
     *
     * @return array{orders: int, cost: float, added: float, lines: int, below: int}
     */
    public function lastDays(Company $company, float $percent): array
    {
        $rate = new ResellerBuyingRate(0, max(0.0, $percent));
        $cost = $added = $lines = $below = $orders = 0;

        $this->orders($company)->with('items')->lazyById(200)->each(function (Order $order) use ($rate, &$cost, &$added, &$lines, &$below, &$orders): void {
            $prepaid = $order->isResellerPrepaid();
            $orders++;

            foreach ($order->items as $line) {
                $paid = $prepaid ? $line->unit_price : $line->reseller_base_price;

                if ($paid === null) {
                    continue;
                }

                $price = round((float) $paid - (float) $line->reseller_team_share, 2);
                $cost += (int) round($price * 100) * (int) $line->quantity;
                $added += (int) round($rate->share($price) * 100) * (int) $line->quantity;

                // Paid in advance: what the buyer paid the reseller is not known here.
                if (! $prepaid) {
                    $lines++;
                    $below += (float) $line->unit_price < $rate->price($price) ? 1 : 0;
                }
            }
        });

        return ['orders' => $orders, 'cost' => $cost / 100, 'added' => $added / 100, 'lines' => $lines, 'below' => $below];
    }

    /** @return array{name: string, company: float, team: float, share: float}|null */
    protected function productRow(Product $product, ResellerBuyingRate $rate): ?array
    {
        foreach ($product->has_variants ? $product->variants : [null] as $variant) {
            $company = ResellerPricing::companyPrice($product, $variant, $rate);

            if ($company !== null) {
                return [
                    'name' => $product->name.($variant ? ' ('.$variant->label().')' : ''),
                    'company' => $company,
                    'team' => $rate->price($company),
                    'share' => $rate->share($company),
                ];
            }
        }

        return null;
    }

    /** @return Builder<Order> */
    protected function orders(Company $company)
    {
        return Order::query()
            ->where('company_id', $company->getKey())
            ->whereNotNull('reseller_customer_id')
            ->whereDate('order_date', '>=', now()->subDays(self::DAYS)->toDateString())
            ->delivered();
    }

    protected function setting(Company $company): ?StorefrontSetting
    {
        return $company->storefrontSetting;
    }
}
