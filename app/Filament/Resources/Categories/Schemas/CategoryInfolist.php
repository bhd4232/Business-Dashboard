<?php

namespace App\Filament\Resources\Categories\Schemas;

use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class CategoryInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            View::make('filament.categories.view-head')->columnSpanFull(),
            View::make('filament.categories.view-facts')->columnSpanFull(),
            View::make('filament.categories.view-details')->columnSpanFull(),
        ]);
    }
}
