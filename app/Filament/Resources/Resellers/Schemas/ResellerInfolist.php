<?php

namespace App\Filament\Resources\Resellers\Schemas;

use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class ResellerInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                View::make('filament.resellers.view-head')->columnSpanFull(),
                View::make('filament.resellers.view-facts')->columnSpanFull(),
                View::make('filament.resellers.view-details')->columnSpanFull(),
            ]);
    }
}
