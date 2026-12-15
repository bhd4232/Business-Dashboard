<?php

namespace App\Filament\Resources\Vouchers\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Vouchers\Support\VoucherListData;
use App\Filament\Resources\Vouchers\VoucherResource;
use App\Filament\Resources\Vouchers\Widgets\FundTransfersWidget;
use App\Models\Voucher;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\View\PanelsRenderHook;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;

class ListVouchers extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = VoucherResource::class;

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            View::make('filament.vouchers.list-kpis'),
            $this->getTabsContentComponent(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
            EmbeddedTable::make(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
        ]);
    }

    public function getTabs(): array
    {
        $all = VoucherListData::visibleQuery();

        return [
            'all' => Tab::make(__('All'))->badge((clone $all)->count()),
            'pending' => Tab::make(__('Pending'))
                ->badge((clone $all)->where('status', Voucher::STATUS_PENDING)->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', Voucher::STATUS_PENDING)),
            'verified' => Tab::make(__('Verified'))
                ->badge((clone $all)->where('status', Voucher::STATUS_VERIFIED)->count())
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', Voucher::STATUS_VERIFIED)),
            'paid' => Tab::make(__('Paid'))
                ->badge((clone $all)->where('status', Voucher::STATUS_APPROVED)->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', Voucher::STATUS_APPROVED)),
        ];
    }


    /**
     * Deep-links this page's main table to one VoucherSummaryWidget card's
     * exact type/status combination, e.g. `?cardType=credit&cardStatuses=
     * pending,verified`. Deliberately not Filament's native `tableFilters`
     * query string - see VoucherSummaryWidget's docblock for why.
     */
    #[Url]
    public ?string $cardType = null;

    #[Url]
    public ?string $cardStatuses = null;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('trash')
                ->label(fn (): string => __('Trash (:count)', ['count' => Voucher::onlyTrashed()->count()]))
                ->icon(Heroicon::OutlinedTrash)
                ->color('gray')
                ->visible(fn (): bool => Auth::user()?->canDeleteVoucher() ?? false)
                ->url(fn (): string => VoucherResource::getUrl('trash')),
            CreateAction::make(),
        ];
    }

    protected function getFooterWidgets(): array
    {
        return [
            FundTransfersWidget::class,
        ];
    }

    public function getFooterWidgetsColumns(): int|array
    {
        return 1;
    }

    protected function getTableQuery(): Builder
    {
        /** @var Builder $query */
        $query = parent::getTableQuery();

        return $query
            ->when($this->cardType, fn (Builder $q, string $type): Builder => $q->where('type', $type))
            ->when($this->cardStatuses, fn (Builder $q, string $statuses): Builder => $q->whereIn('status', explode(',', $statuses)));
    }
}
