<?php

namespace App\Filament\Resources\StockMovements\Schemas;

use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use App\Support\Lang;

class StockMovementInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            View::make('filament.stock-movements.view-head')->columnSpanFull(),
            View::make('filament.stock-movements.view-facts')->columnSpanFull(),
            View::make('filament.stock-movements.view-details')->columnSpanFull(),
        ]);
    }
}
