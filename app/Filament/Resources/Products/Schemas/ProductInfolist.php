<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Filament\Resources\Products\Widgets\ProductReportPanel;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class ProductInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                View::make('filament.products.view-head')->columnSpanFull(),
                View::make('filament.products.view-facts')->columnSpanFull(),
                Livewire::make(ProductReportPanel::class)->key('product-report-panel')->columnSpanFull(),
                View::make('filament.products.view-details')->columnSpanFull(),
                View::make('filament.products.view-variants')->columnSpanFull(),
                View::make('filament.products.view-gallery')->columnSpanFull(),
                View::make('filament.products.view-description')->columnSpanFull(),
            ]);
    }
}
