<?php

namespace App\Http\Controllers\Admin;

use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Support\Menu\AdminMenu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Phone header universal search. It searches the menu's pages and
 * the three records people reach for most often, without loading a second
 * Livewire component over the page. Results are limited per group; the full
 * list pages remain the place to search deeply.
 */
class QuickSearchController
{
    public function __invoke(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));

        if (mb_strlen($query) < 2) {
            return response()->json(['groups' => []]);
        }

        $groups = [];

        $pages = $this->pages($query);

        if ($pages->isNotEmpty()) {
            $groups[] = ['label' => __('Pages'), 'items' => $pages->values()];
        }

        if (OrderResource::canViewAny()) {
            $orders = $this->orders($query);

            if ($orders->isNotEmpty()) {
                $groups[] = ['label' => __('Orders'), 'items' => $orders->values()];
            }
        }

        if (ProductResource::canViewAny()) {
            $products = $this->products($query);

            if ($products->isNotEmpty()) {
                $groups[] = ['label' => __('Products'), 'items' => $products->values()];
            }
        }

        if (CustomerResource::canViewAny()) {
            $customers = $this->customers($query);

            if ($customers->isNotEmpty()) {
                $groups[] = ['label' => __('Customers'), 'items' => $customers->values()];
            }
        }

        return response()->json(['groups' => $groups]);
    }

    /**
     * The menu's pages, found by their name, section or tab (App\Support\Menu\AdminMenu).
     *
     * @return Collection<int, array{title: string, url: string, details: string}>
     */
    protected function pages(string $query): Collection
    {
        return AdminMenu::searchPages($query)->take(8);
    }

    /**
     * @return Collection<int, array{title: string, url: string, details: string}>
     */
    protected function orders(string $query): Collection
    {
        return OrderResource::getEloquentQuery()
            ->where(function ($builder) use ($query): void {
                $builder
                    ->where('order_number', 'like', "%{$query}%")
                    ->orWhere('customer_name', 'like', "%{$query}%");
            })
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(fn (Order $order): array => [
                'title' => $order->order_number,
                'url' => OrderResource::getUrl('view', ['record' => $order]),
                'details' => trim($order->customer_name.' · '.$order->status),
            ]);
    }

    /**
     * @return Collection<int, array{title: string, url: string, details: string}>
     */
    protected function products(string $query): Collection
    {
        return ProductResource::getEloquentQuery()
            ->where(function ($builder) use ($query): void {
                $builder
                    ->where('name', 'like', "%{$query}%")
                    ->orWhere('sku', 'like', "%{$query}%");
            })
            ->limit(5)
            ->get()
            ->map(fn (Product $product): array => [
                'title' => $product->name,
                'url' => ProductResource::getUrl('view', ['record' => $product]),
                'details' => trim($product->sku.' · '.__('Stock').': '.$product->stock),
            ]);
    }

    /**
     * @return Collection<int, array{title: string, url: string, details: string}>
     */
    protected function customers(string $query): Collection
    {
        return CustomerResource::getEloquentQuery()
            ->where(function ($builder) use ($query): void {
                $builder
                    ->where('name', 'like', "%{$query}%")
                    ->orWhere('phone', 'like', "%{$query}%")
                    ->orWhere('email', 'like', "%{$query}%");
            })
            ->limit(5)
            ->get()
            ->map(fn (Customer $customer): array => [
                'title' => $customer->name,
                'url' => CustomerResource::getUrl('view', ['record' => $customer]),
                'details' => trim(($customer->phone ?: '').' · '.__('Customer')),
            ]);
    }
}
