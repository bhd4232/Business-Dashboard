<?php

namespace App\Filament\Resources\StorefrontCheckoutAttempts\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\StorefrontCheckoutAttempts\StorefrontCheckoutAttemptResource;
use App\Models\StorefrontCheckoutAttempt;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ListStorefrontCheckoutAttempts extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = StorefrontCheckoutAttemptResource::class;

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }

    public function getTabs(): array
    {
        $base = StorefrontCheckoutAttempt::query();

        $tab = fn (string $status, ?string $badgeColor = null): Tab => Tab::make(
            StorefrontCheckoutAttemptResource::outcomeLabels()[$status] ?? ucfirst($status)
        )
            ->badge((clone $base)->where('outcome', $status)->count())
            ->badgeColor($badgeColor)
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('outcome', $status));

        return [
            'all' => Tab::make(__('All'))->badge((clone $base)->count()),
            'allowed' => $tab(StorefrontCheckoutAttempt::OUTCOME_ALLOWED),
            'observed' => $tab(StorefrontCheckoutAttempt::OUTCOME_OBSERVED, 'warning'),
            'blocked' => $tab(StorefrontCheckoutAttempt::OUTCOME_BLOCKED, 'danger'),
            'pending' => $tab(StorefrontCheckoutAttempt::OUTCOME_PENDING_PAYMENT, 'info'),
            'accepted' => $tab(StorefrontCheckoutAttempt::OUTCOME_ACCEPTED, 'success'),
        ];
    }
}
