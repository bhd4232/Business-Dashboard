<?php

namespace App\Filament\Resources\Products\Schemas;

use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use App\Support\Lang;

class ProductInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                View::make('filament.products.view-head')->columnSpanFull(),
                View::make('filament.products.view-facts')->columnSpanFull(),
                View::make('filament.products.view-details')->columnSpanFull(),
                View::make('filament.products.view-variants')->columnSpanFull(),
                View::make('filament.products.view-gallery')->columnSpanFull(),
                View::make('filament.products.view-description')->columnSpanFull(),
            ]);
    }
}
