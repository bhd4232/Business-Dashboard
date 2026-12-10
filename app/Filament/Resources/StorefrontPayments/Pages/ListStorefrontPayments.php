<?php

namespace App\Filament\Resources\StorefrontPayments\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\StorefrontPayments\StorefrontPaymentResource;
use App\Models\StorefrontPayment;
use App\Support\Lang;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ListStorefrontPayments extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = StorefrontPaymentResource::class;

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }

    public function getTabs(): array
    {
        $base = StorefrontPayment::query();

        $tab = fn (string $status, ?string $badgeColor = null): Tab => Tab::make(
            Lang::map(StorefrontPayment::STATUSES)[$status] ?? ucfirst($status)
        )
            ->badge((clone $base)->where('status', $status)->count())
            ->badgeColor($badgeColor)
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', $status));

        return [
            'all' => Tab::make(__('All'))->badge((clone $base)->count()),
            'pending' => $tab(StorefrontPayment::STATUS_PENDING, 'warning'),
            'completed' => $tab(StorefrontPayment::STATUS_COMPLETED, 'success'),
            'failed' => $tab(StorefrontPayment::STATUS_FAILED, 'danger'),
        ];
    }
}
