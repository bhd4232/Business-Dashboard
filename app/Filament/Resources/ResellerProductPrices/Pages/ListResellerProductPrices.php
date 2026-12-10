<?php

namespace App\Filament\Resources\ResellerProductPrices\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\ResellerProductPrices\ResellerProductPriceResource;
use App\Models\Product;
use App\Support\InfoTip;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;

class ListResellerProductPrices extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = ResellerProductPriceResource::class;

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            EmbeddedTable::make(),
        ]);
    }

    public function updatePhonePrice(int $productId, string $column, mixed $value): void
    {
        abort_unless(ResellerProductPriceResource::canEditPrices(), 403);

        if (! in_array($column, ['reseller_wholesale_rate', 'reseller_suggested_price'], true)) {
            abort(422);
        }

        $product = Product::query()->findOrFail($productId);
        $price = is_numeric($value) && (float) $value > 0 ? round((float) $value, 2) : null;
        $product->update([$column => $price]);
    }

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('Product selling prices'),
            __('The selling price you suggest to resellers for each product without variations. Resellers see it and can set their own price; a product with no suggested price suggests its own sale price.')
        );
    }
}
