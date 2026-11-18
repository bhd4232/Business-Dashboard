<?php

namespace App\Filament\Resources\Quotations\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\Quotations\QuotationResource;
use App\Models\Quotation;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ListQuotations extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = QuotationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(QuotationResource::class),
            CreateAction::make(),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            View::make('filament.quotations.list-kpis'),
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }

    public function getTabs(): array
    {
        $all = Quotation::query();

        return [
            'all' => Tab::make(__('All'))->badge((clone $all)->count()),
            'draft' => Tab::make(__('Draft'))
                ->badge((clone $all)->where('status', 'draft')->count())
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'draft')),
            'sent' => Tab::make(__('Sent'))
                ->badge((clone $all)->where('status', 'sent')->count())
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'sent')),
            'accepted' => Tab::make(__('Accepted'))
                ->badge((clone $all)->where('status', 'accepted')->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'accepted')),
            'rejected' => Tab::make(__('Rejected'))
                ->badge((clone $all)->where('status', 'rejected')->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'rejected')),
            'expired' => Tab::make(__('Expired'))
                ->badge((clone $all)->where('status', 'expired')->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'expired')),
        ];
    }
}
