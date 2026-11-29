<?php

namespace App\Filament\Resources\ExpenseScans\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\ExpenseScans\ExpenseScanResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ListExpenseScans extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = ExpenseScanResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(__('Scan photo or text'))->icon(Heroicon::OutlinedCamera)];
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            EmbeddedTable::make(),
        ]);
    }
}
