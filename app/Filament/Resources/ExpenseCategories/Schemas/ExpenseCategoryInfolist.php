<?php

namespace App\Filament\Resources\ExpenseCategories\Schemas;

use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class ExpenseCategoryInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            View::make('filament.expense-categories.view-head')->columnSpanFull(),
            View::make('filament.expense-categories.view-facts')->columnSpanFull(),
            View::make('filament.expense-categories.view-details')->columnSpanFull(),
        ]);
    }
}
