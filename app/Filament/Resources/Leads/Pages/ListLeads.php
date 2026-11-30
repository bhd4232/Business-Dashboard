<?php

namespace App\Filament\Resources\Leads\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Leads\LeadResource;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Models\Lead;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ListLeads extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = LeadResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(LeadResource::class),
            Action::make('exportWebsiteRequests')
                ->label(__('Export website requests (CSV)'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->url(route('leads.export.website-requests')),
            CreateAction::make(),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }

    public function getTabs(): array
    {
        $all = Lead::query();

        return [
            'all' => Tab::make(__('All'))->badge((clone $all)->count()),
            'new' => Tab::make(__('New'))
                ->badge((clone $all)->where('status', 'new')->count())
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'new')),
            'contacted' => Tab::make(__('Contacted'))
                ->badge((clone $all)->where('status', 'contacted')->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'contacted')),
            'quoted' => Tab::make(__('Quoted'))
                ->badge((clone $all)->where('status', 'quoted')->count())
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'quoted')),
            'won' => Tab::make(__('Won'))
                ->badge((clone $all)->where('status', 'won')->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'won')),
            'lost' => Tab::make(__('Lost'))
                ->badge((clone $all)->where('status', 'lost')->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'lost')),
        ];
    }
}
