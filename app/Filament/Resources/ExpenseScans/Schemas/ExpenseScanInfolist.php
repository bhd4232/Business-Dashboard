<?php

namespace App\Filament\Resources\ExpenseScans\Schemas;

use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use App\Support\Lang;

class ExpenseScanInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            View::make('filament.expense-scans.view-head')->columnSpanFull(),
            View::make('filament.expense-scans.view-facts')->columnSpanFull(),
            View::make('filament.expense-scans.view-source')->columnSpanFull(),
            View::make('filament.expense-scans.view-lines')->columnSpanFull(),
        ]);
    }
}
