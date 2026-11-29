<?php

namespace App\Filament\Resources\ExpenseCategories\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\ExpenseCategories\ExpenseCategoryResource;
use App\Filament\Resources\Pages\TrashedRecords;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;

class ListExpenseCategories extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = ExpenseCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make(), TrashedRecords::linkAction(ExpenseCategoryResource::class)];
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            EmbeddedTable::make(),
        ]);
    }
}
