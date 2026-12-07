<?php

namespace App\Filament\Resources\SupplierImports\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\SupplierImports\SupplierImportResource;
use App\Models\SupplierImport;
use App\Models\SupplierImportToken;
use App\Models\User;
use App\Services\CompanyContext;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;

class ListSupplierImports extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = SupplierImportResource::class;

    /**
     * The status shown by the Atlas pulse band. It filters the table as well,
     * so the big number and the list below always agree.
     */
    #[Url(as: 'status')]
    public ?string $viewStatus = null;

    /** @var array{code:string,expires_at:Carbon}|null */
    public ?array $pairing = null;

    /** @return array<int, string> */
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-list-page', 'zz-atlas-list'];
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            View::make('filament.supplier-imports.atlas-hero')
                ->viewData($this->heroData()),
            $this->getTabsContentComponent(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
            EmbeddedTable::make(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
        ]);
    }

    /** The pulse band opens on one status; clicking another moves the highlight. */
    public function selectStatus(?string $status): void
    {
        $this->viewStatus = in_array($status, [
            SupplierImport::STATUS_PENDING,
            SupplierImport::STATUS_IMPORTED,
            SupplierImport::STATUS_DISCARDED,
        ], true) ? $status : null;

        $this->resetPage();
    }

    protected function getTableQuery(): Builder
    {
        $query = parent::getTableQuery();

        if ($this->viewStatus) {
            $query->where('status', $this->viewStatus);
        }

        return $query;
    }

    /** @return array<string, mixed> */
    protected function heroData(): array
    {
        $byStatus = SupplierImport::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'counts' => [
                'all' => (int) $byStatus->sum(),
                'pending' => (int) ($byStatus[SupplierImport::STATUS_PENDING] ?? 0),
                'imported' => (int) ($byStatus[SupplierImport::STATUS_IMPORTED] ?? 0),
                'discarded' => (int) ($byStatus[SupplierImport::STATUS_DISCARDED] ?? 0),
            ],
            'sites' => SupplierImport::query()->distinct()->count('source'),
            'latest' => SupplierImport::query()->latest()->first()?->created_at,
            'active' => $this->viewStatus,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->pairExtensionAction(),
            $this->refreshAction(),
        ];
    }

    protected function pairExtensionAction(): Action
    {
        return Action::make('pairExtension')
            ->label(__('Pair browser extension'))
            ->icon('heroicon-o-link')
            ->modalHeading(__('Pair the Alibaba / 1688 extension'))
            ->modalContent(fn () => view('filament.supplier-import.pairing', [
                'pairing' => $this->pairingCode(),
                'server' => url('/'),
            ]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('Close'));
    }

    protected function refreshAction(): Action
    {
        return Action::make('refreshImports')
            ->label(__('Refresh'))
            ->icon('heroicon-o-arrow-path')
            ->color('gray')
            ->action(fn () => $this->resetTable());
    }

    /** @return array{code:string,expires_at:Carbon} */
    protected function pairingCode(): array
    {
        if ($this->pairing && $this->pairing['expires_at']->isFuture()) {
            return $this->pairing;
        }

        /** @var User $user */
        $user = Auth::user();
        $company = app(CompanyContext::class)->company();

        abort_if(! $company, 403);

        $this->pairing = SupplierImportToken::issuePairingCode($company, $user);

        return $this->pairing;
    }
}
