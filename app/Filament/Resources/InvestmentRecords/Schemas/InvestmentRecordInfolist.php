<?php

namespace App\Filament\Resources\InvestmentRecords\Schemas;

use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class InvestmentRecordInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            View::make('filament.investment-records.view-head')->columnSpanFull(),
            View::make('filament.investment-records.view-facts')->columnSpanFull(),
            View::make('filament.investment-records.view-details')->columnSpanFull(),
        ]);
    }
}
