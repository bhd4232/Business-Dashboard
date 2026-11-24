<?php

namespace App\Filament\Resources\CourierWebhookLogs\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\CourierWebhookLogs\CourierWebhookLogResource;
use App\Models\CourierWebhookLog;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ListCourierWebhookLogs extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = CourierWebhookLogResource::class;

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            View::make('filament.courier.webhook-notice'),
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }

    public function getTabs(): array
    {
        $all = CourierWebhookLog::query();

        return [
            'all' => Tab::make(__('All'))->badge((clone $all)->count()),
            'pending' => Tab::make(__('Pending'))
                ->badge((clone $all)->where('status', 'pending')->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'pending')),
            'processed' => Tab::make(__('Processed'))
                ->badge((clone $all)->where('status', 'processed')->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'processed')),
            'failed' => Tab::make(__('Failed'))
                ->badge((clone $all)->whereIn('status', ['failed', 'rejected'])->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('status', ['failed', 'rejected'])),
            'ignored' => Tab::make(__('Ignored'))
                ->badge((clone $all)->where('status', 'ignored')->count())
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'ignored')),
        ];
    }
}
