<?php

namespace App\Filament\Resources\SupplierImports\Pages;

use App\Filament\Resources\SupplierImports\SupplierImportResource;
use App\Models\SupplierImportToken;
use App\Models\User;
use App\Services\CompanyContext;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

class ListSupplierImports extends ListRecords
{
    protected static string $resource = SupplierImportResource::class;

    /** @var array{code:string,expires_at:Carbon}|null */
    public ?array $pairing = null;

    protected function getHeaderActions(): array
    {
        return [
            $this->pairExtensionAction(),
            Action::make('downloadExtension')
                ->label(__('Download extension'))
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->url(route('admin.supplier-import.extension'))
                ->openUrlInNewTab(false),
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
