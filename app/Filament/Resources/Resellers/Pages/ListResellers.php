<?php

namespace App\Filament\Resources\Resellers\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\Resellers\ResellerResource;
use App\Models\Customer;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ListResellers extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = ResellerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(ResellerResource::class),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            View::make('filament.resellers.list-kpis'),
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }

    public function getTabs(): array
    {
        $all = Customer::query()->where('reseller_status', '!=', 'none');

        return [
            'all' => Tab::make(__('All'))->badge((clone $all)->count()),
            'pending' => Tab::make(__('Pending'))
                ->badge((clone $all)->where('reseller_status', 'pending')->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('reseller_status', 'pending')),
            'approved' => Tab::make(__('Approved'))
                ->badge((clone $all)->where('reseller_status', 'approved')->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('reseller_status', 'approved')),
            'rejected' => Tab::make(__('Rejected'))
                ->badge((clone $all)->where('reseller_status', 'rejected')->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('reseller_status', 'rejected')),
        ];
    }
}
