<?php

namespace App\Filament\Resources\ResellerVariationPrices\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\ResellerVariationPrices\ResellerVariationPriceResource;
use App\Models\ProductVariant;
use App\Support\InfoTip;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;

class ListResellerVariationPrices extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = ResellerVariationPriceResource::class;

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('Variation selling prices'),
            __('The selling price you suggest to resellers for each variation. Resellers see it and can set their own price; a variation with no suggested price is not sold in a reseller\'s store until they do.'),
        );
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            EmbeddedTable::make(),
        ]);
    }

    public function updatePhonePrice(int $variantId, string $column, mixed $value): void
    {
        abort_unless(ResellerVariationPriceResource::canEditPrices(), 403);

        if (! in_array($column, ['reseller_wholesale_rate', 'reseller_suggested_price'], true)) {
            abort(422);
        }

        $variant = ProductVariant::query()->findOrFail($variantId);
        $price = is_numeric($value) && (float) $value > 0 ? round((float) $value, 2) : null;
        $variant->update([$column => $price]);
    }
}
