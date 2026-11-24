<?php

namespace App\Filament\Resources\CustomerRiskReviews\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\CustomerRiskReviews\CustomerRiskReviewResource;
use App\Models\CustomerRiskReview;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ListCustomerRiskReviews extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = CustomerRiskReviewResource::class;

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }

    public function getTabs(): array
    {
        $all = CustomerRiskReview::query();

        return [
            'all' => Tab::make(__('All'))->badge((clone $all)->count()),
            'pending' => Tab::make(__('Pending'))
                ->badge((clone $all)->where('status', CustomerRiskReview::STATUS_PENDING)->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', CustomerRiskReview::STATUS_PENDING)),
            'approved' => Tab::make(__('Approved'))
                ->badge((clone $all)->where('status', CustomerRiskReview::STATUS_APPROVED)->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', CustomerRiskReview::STATUS_APPROVED)),
            'rejected' => Tab::make(__('Rejected'))
                ->badge((clone $all)->where('status', CustomerRiskReview::STATUS_REJECTED)->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', CustomerRiskReview::STATUS_REJECTED)),
        ];
    }
}
