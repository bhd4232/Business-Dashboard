<?php

namespace App\Filament\Resources\InvestmentProjects\Schemas;

use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class InvestmentProjectInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            View::make('filament.investment-projects.view-head')->columnSpanFull(),
            View::make('filament.investment-projects.view-facts')->columnSpanFull(),
            View::make('filament.investment-projects.view-warning')->columnSpanFull(),
            View::make('filament.investment-projects.view-details')->columnSpanFull(),
        ]);
    }
}
