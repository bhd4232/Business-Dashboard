<?php

namespace App\Filament\Resources\Investors\Schemas;

use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class InvestorInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            View::make('filament.investors.view-head')->columnSpanFull(),
            View::make('filament.investors.view-facts')->columnSpanFull(),
            View::make('filament.investors.view-details')->columnSpanFull(),
        ]);
    }
}
