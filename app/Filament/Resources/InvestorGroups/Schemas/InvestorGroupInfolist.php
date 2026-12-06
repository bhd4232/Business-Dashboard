<?php

namespace App\Filament\Resources\InvestorGroups\Schemas;

use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class InvestorGroupInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            View::make('filament.investor-groups.view-head')->columnSpanFull(),
            View::make('filament.investor-groups.view-facts')->columnSpanFull(),
            View::make('filament.investor-groups.view-warning')->columnSpanFull(),
            View::make('filament.investor-groups.view-details')->columnSpanFull(),
        ]);
    }
}
