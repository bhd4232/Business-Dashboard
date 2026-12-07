<?php

namespace App\Filament\Resources\SupplierAccountAdjustments\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\SupplierAccountAdjustments\SupplierAccountAdjustmentResource;
use App\Models\SupplierAccountAdjustment;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

class ManageSupplierAccountAdjustments extends ManageRecords
{
    use HasListPageDesign;

    protected static string $resource = SupplierAccountAdjustmentResource::class;

    /** The entry type the Atlas pulse band is showing; it filters the table too. */
    #[Url(as: 'type')]
    public ?string $viewType = null;

    /** @return array<int, string> */
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-list-page', 'zz-atlas-list'];
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            View::make('filament.supplier-account-adjustments.atlas-hero')
                ->viewData($this->heroData()),
            $this->getTabsContentComponent(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
            EmbeddedTable::make(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
        ]);
    }

    /** Clicking a type moves the highlight and filters the entries below. */
    public function selectType(?string $type): void
    {
        $this->viewType = array_key_exists((string) $type, SupplierAccountAdjustment::TYPES) ? $type : null;

        $this->resetPage();
    }

    protected function getTableQuery(): Builder
    {
        $query = parent::getTableQuery();

        if ($this->viewType) {
            $query->where('type', $this->viewType);
        }

        return $query;
    }

    /** @return array<string, mixed> */
    protected function heroData(): array
    {
        // keep the pulse band in step with the supplier filter in the toolbar
        $supplierId = $this->tableFilters['supplier_id']['value'] ?? null;

        $scope = fn (Builder $query): Builder => $supplierId
            ? $query->where('supplier_id', $supplierId)
            : $query;

        $byType = $scope(SupplierAccountAdjustment::query())
            ->selectRaw('type, count(*) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $latest = $scope(SupplierAccountAdjustment::query())
            ->with('supplier')
            ->when($this->viewType, fn (Builder $query): Builder => $query->where('type', $this->viewType))
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->first();

        return [
            'counts' => [
                'all' => (int) $byType->sum(),
                'cash' => (int) ($byType[SupplierAccountAdjustment::TYPE_CASH] ?? 0),
                'shipping' => (int) ($byType[SupplierAccountAdjustment::TYPE_SHIPPING] ?? 0),
                'ad_cost' => (int) ($byType[SupplierAccountAdjustment::TYPE_AD_COST] ?? 0),
            ],
            'suppliers' => $scope(SupplierAccountAdjustment::query())->distinct()->count('supplier_id'),
            'latest' => $latest,
            'active' => $this->viewType,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(SupplierAccountAdjustmentResource::class),
            CreateAction::make(),
        ];
    }
}
