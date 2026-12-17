<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Support\EmailFormat;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * "New supplier" and "New product" from inside a purchase form. One place for the web's
 * Create purchase / Edit purchase pop-ups (PurchaseForm) and the mobile app's new-purchase
 * sheets (OfficeWarehouseController), so both save exactly the same way (owner 2026-12-10).
 * Call it inside the company the record belongs to (CompanyContext).
 */
class PurchaseQuickCreate
{
    /** Validation of the supplier pop-up (the web form's rules). */
    public static function supplierRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'company_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'regex:'.EmailFormat::PATTERN, 'max:255'],
            'opening_balance' => ['required', 'numeric'],
            'address' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** Validation of the product pop-up (the web form's rules; SKU and barcode unique in the company). */
    public static function productRules(int $companyId): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('company_id', $companyId)->where('is_active', true)->whereNull('deleted_at')],
            'sku' => ['required', 'string', 'max:255', Rule::unique('products', 'sku')->where('company_id', $companyId)],
            'barcode' => ['nullable', 'string', 'max:255', Rule::unique('products', 'barcode')->where('company_id', $companyId)],
            'brand' => ['nullable', 'string', 'max:255'],
            'unit' => ['required', 'string', 'max:50'],
            'hs_code' => ['nullable', 'string', 'max:50'],
            'cost_price' => ['required', 'numeric', 'min:0'],
            'sale_price' => ['required', 'numeric', 'min:0'],
            'stock' => ['required', 'integer', 'min:0'],
        ];
    }

    public function supplier(array $data): Supplier
    {
        return Supplier::query()->create([
            'name' => $data['name'],
            'company_name' => $data['company_name'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'address' => $data['address'] ?? null,
            'opening_balance' => $data['opening_balance'] ?? 0,
            'current_balance' => $data['opening_balance'] ?? 0,
            'is_active' => true,
        ]);
    }

    public function category(array $data): Category
    {
        $slug = Str::slug($data['name']);
        $originalSlug = $slug;
        $suffix = 2;

        while (Category::withTrashed()->where('slug', $slug)->exists()) {
            $slug = "{$originalSlug}-{$suffix}";
            $suffix++;
        }

        return Category::query()->create([
            'name' => $data['name'],
            'slug' => $slug,
            'description' => $data['description'] ?? null,
            'is_active' => true,
        ]);
    }

    public function product(array $data): Product
    {
        $openingStock = (int) ($data['stock'] ?? 0);

        $product = Product::query()->create([
            'name' => $data['name'],
            'category_id' => $data['category_id'],
            'sku' => $data['sku'],
            'barcode' => $data['barcode'] ?? null,
            'brand' => $data['brand'] ?? null,
            'unit' => $data['unit'] ?? 'pcs',
            'hs_code' => $data['hs_code'] ?? null,
            'cost_price' => $data['cost_price'] ?? 0,
            'sale_price' => $data['sale_price'] ?? 0,
            'price' => $data['sale_price'] ?? 0,
            'stock' => 0,
            'reorder_level' => 0,
            'vat_rate' => 0,
            'is_active' => true,
            'status' => Product::STATUS_AVAILABLE,
        ]);

        $product->setStockFromProductForm($openingStock);

        return $product;
    }
}
