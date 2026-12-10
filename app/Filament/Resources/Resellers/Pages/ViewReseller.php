<?php

namespace App\Filament\Resources\Resellers\Pages;

use App\Services\ResellerBalanceStatementService;
use Filament\Actions\Action;
use Illuminate\Contracts\View\View;
use App\Filament\Resources\Resellers\Actions\ResellerPasswordActions;
use App\Filament\Resources\Resellers\Actions\ResellerPortalOpenAction;
use App\Filament\Resources\Resellers\ResellerResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewReseller extends ViewRecord
{
    protected static string $resource = ResellerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Owner request 2026-11-15: the reseller's deposit and earnings movements on one statement.
            Action::make('balanceStatement')
                ->label(__('Balance statement'))
                ->icon('heroicon-o-document-text')
                ->color('gray')
                ->modalHeading(fn (): string => __('Balance statement').' — '.$this->record->name)
                ->modalContent(fn (): View => view('filament.reseller.partials.balance-statement', [
                    'statement' => app(ResellerBalanceStatementService::class)->build($this->record),
                    'currency' => $this->record->company?->currency ?: 'BDT',
                ]))
                ->modalSubmitAction(false)
                ->modalCancelActionLabel(__('Close')),
            ResellerPortalOpenAction::make(),
            ResellerPasswordActions::setPassword()->color('gray'),
            ResellerPasswordActions::emailResetLink()->color('gray'),
            EditAction::make()->color('primary'),
        ];
    }
}
