<?php

namespace App\Filament\Resources\StorefrontCartRecords\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\StorefrontCartRecords\StorefrontCartRecordResource;
use App\Filament\Resources\StorefrontCartRecords\Widgets\StorefrontRecoveryOverview;
use App\Models\StorefrontCartRecord;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ListStorefrontCartRecords extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = StorefrontCartRecordResource::class;

    protected function getHeaderWidgets(): array
    {
        return [StorefrontRecoveryOverview::class];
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
        $base = StorefrontCartRecord::query();

        $tab = fn (string $label, string $status): Tab => Tab::make($label)
            ->badge((clone $base)->where('status', $status)->count())
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', $status));

        return [
            'all' => Tab::make(__('All'))->badge((clone $base)->count()),
            'active' => $tab(__('Cart active'), StorefrontCartRecord::STATUS_ACTIVE),
            'checkout' => $tab(__('Checkout started'), StorefrontCartRecord::STATUS_CHECKOUT_STARTED),
            'reminded' => $tab(__('Reminder sent'), StorefrontCartRecord::STATUS_REMINDED)->badgeColor('warning'),
            'converted' => $tab(__('Converted'), StorefrontCartRecord::STATUS_CONVERTED)->badgeColor('success'),
        ];
    }
}
