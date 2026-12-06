<?php

namespace App\Filament\Resources\StorefrontComplaints\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\StorefrontComplaints\StorefrontComplaintResource;
use App\Models\StorefrontComplaint;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ListStorefrontComplaints extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = StorefrontComplaintResource::class;

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }

    public function getTabs(): array
    {
        $all = StorefrontComplaint::query();

        return [
            'all' => Tab::make(__('All'))->badge((clone $all)->count()),
            'new' => Tab::make(__('New'))
                ->badge((clone $all)->where('status', StorefrontComplaint::STATUS_NEW)->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', StorefrontComplaint::STATUS_NEW)),
            'reviewing' => Tab::make(__('Reviewing'))
                ->badge((clone $all)->where('status', StorefrontComplaint::STATUS_REVIEWING)->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', StorefrontComplaint::STATUS_REVIEWING)),
            'resolved' => Tab::make(__('Resolved'))
                ->badge((clone $all)->where('status', StorefrontComplaint::STATUS_RESOLVED)->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', StorefrontComplaint::STATUS_RESOLVED)),
            'closed' => Tab::make(__('Closed'))
                ->badge((clone $all)->where('status', StorefrontComplaint::STATUS_CLOSED)->count())
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', StorefrontComplaint::STATUS_CLOSED)),
        ];
    }
}
