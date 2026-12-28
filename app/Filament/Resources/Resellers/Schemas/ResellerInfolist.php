<?php

namespace App\Filament\Resources\Resellers\Schemas;

use App\Filament\Resources\Resellers\Support\ResellerTeamViewData;
use App\Models\Customer;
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
                View::make('filament.resellers.view-team')
                    ->visible(fn (Customer $record): bool => ResellerTeamViewData::shown($record))
                    ->columnSpanFull(),
            ]);
    }
}
