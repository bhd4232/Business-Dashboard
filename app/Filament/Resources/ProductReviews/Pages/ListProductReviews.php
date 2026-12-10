<?php

namespace App\Filament\Resources\ProductReviews\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\ProductReviews\ProductReviewResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;

class ListProductReviews extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = ProductReviewResource::class;

    public function getTitle(): string
    {
        return __('Product Reviews');
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            EmbeddedTable::make(),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(ProductReviewResource::class),
        ];
    }
}
