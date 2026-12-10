<?php

namespace App\Filament\Resources\Companies\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Companies\CompanyResource;
use App\Services\CompanyContext;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ListCompanies extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = CompanyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('New company')),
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
        return [
            'all' => Tab::make(__('All'))
                ->badge($this->companyQuery()->count()),
            'active' => Tab::make(__('Active'))
                ->badge($this->companyQuery()->where('is_active', true)->count())
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('is_active', true)),
            'inactive' => Tab::make(__('Inactive'))
                ->badge($this->companyQuery()->where('is_active', false)->count())
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('is_active', false)),
        ];
    }

    protected function getTableQuery(): Builder
    {
        return $this->applyCompanyScope(parent::getTableQuery());
    }

    protected function companyQuery(): Builder
    {
        return $this->applyCompanyScope(CompanyResource::getEloquentQuery());
    }

    protected function applyCompanyScope(Builder $query): Builder
    {
        $companyContext = app(CompanyContext::class);

        if ($companyContext->isAllCompanies()) {
            return $query;
        }

        if ($companyContext->hasCompany()) {
            return $query->whereKey($companyContext->id());
        }

        return $query->whereRaw('1 = 0');
    }
}
