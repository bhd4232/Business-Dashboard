<?php

namespace App\Filament\Resources\CustomerRiskProfiles\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\CustomerRiskProfiles\CustomerRiskProfileResource;
use App\Models\CustomerRiskProfile;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ListCustomerRiskProfiles extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = CustomerRiskProfileResource::class;

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }

    public function getTabs(): array
    {
        $all = CustomerRiskProfile::query();

        return [
            'all' => Tab::make(__('All'))->badge((clone $all)->count()),
            'low' => $this->levelTab($all, CustomerRiskProfile::LEVEL_LOW, __('Low Risk'), 'success'),
            'medium' => $this->levelTab($all, CustomerRiskProfile::LEVEL_MEDIUM, __('Medium Risk'), 'warning'),
            'high' => $this->levelTab($all, CustomerRiskProfile::LEVEL_HIGH, __('High Risk'), 'danger'),
            'blacklisted' => $this->levelTab($all, CustomerRiskProfile::LEVEL_BLACKLISTED, __('Blacklisted'), 'danger'),
        ];
    }

    private function levelTab(Builder $all, string $level, string $label, string $color): Tab
    {
        return Tab::make($label)
            ->badge((clone $all)->where('risk_level', $level)->count())
            ->badgeColor($color)
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('risk_level', $level));
    }
}
