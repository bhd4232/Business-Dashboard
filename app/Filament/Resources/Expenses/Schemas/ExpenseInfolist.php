<?php

namespace App\Filament\Resources\Expenses\Schemas;

use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class ExpenseInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                View::make('filament.expenses.view-head')->columnSpanFull(),
                View::make('filament.expenses.view-facts')->columnSpanFull(),
                View::make('filament.expenses.view-details')->columnSpanFull(),
                View::make('filament.expense-scans.images')
                    ->viewData(fn ($record): array => ['scan' => $record->scan])
                    ->visible(fn ($record): bool => $record->expense_scan_id !== null)
                    ->columnSpanFull(),
            ]);
    }
}
