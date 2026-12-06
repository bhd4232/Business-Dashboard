<?php

namespace App\Filament\Resources\ProjectSettlements\Schemas;

use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class ProjectSettlementInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            View::make('filament.project-settlements.view-head')->columnSpanFull(),
            View::make('filament.project-settlements.view-facts')->columnSpanFull(),
            View::make('filament.project-settlements.view-details')->columnSpanFull(),
        ]);
    }
}
