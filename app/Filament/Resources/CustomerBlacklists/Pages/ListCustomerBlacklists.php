<?php

namespace App\Filament\Resources\CustomerBlacklists\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\CustomerBlacklists\CustomerBlacklistResource;
use App\Models\CustomerBlacklist;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ListCustomerBlacklists extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = CustomerBlacklistResource::class;

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }

    public function getTabs(): array
    {
        $all = CustomerBlacklist::query();

        return [
            'all' => Tab::make(__('All'))->badge((clone $all)->count()),
            'active' => Tab::make(__('Active'))
                ->badge((clone $all)->where('is_active', true)->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('is_active', true)),
            'inactive' => Tab::make(__('Inactive'))
                ->badge((clone $all)->where('is_active', false)->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('is_active', false)),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
