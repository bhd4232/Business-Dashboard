<?php

namespace App\Filament\Resources\Accounts\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Accounts\AccountResource;
use App\Filament\Resources\Accounts\Widgets\AccountSummaryWidget;
use App\Filament\Resources\Pages\TrashedRecords;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;

class ListAccounts extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = AccountResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make(), TrashedRecords::linkAction(AccountResource::class)];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            AccountSummaryWidget::class,
        ];
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            EmbeddedTable::make(),
        ]);
    }
}
