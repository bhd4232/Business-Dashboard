<?php

namespace App\Filament\Resources\Resellers\Pages;

use App\Filament\Resources\Resellers\Actions\ResellerPasswordActions;
use App\Filament\Resources\Resellers\Actions\ResellerPortalOpenAction;
use App\Filament\Resources\Resellers\Actions\TeamLeaderActions;
use App\Filament\Resources\Resellers\ResellerResource;
use App\Services\ResellerBalanceStatementService;
use App\Support\ListHeaderActions;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\View\View;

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
            ListHeaderActions::menu([
                ResellerPasswordActions::setPassword(),
                ResellerPasswordActions::emailResetLink(),
                TeamLeaderActions::block(),
                TeamLeaderActions::unblock(),
            ]),
            EditAction::make()->color('primary'),
        ];
    }
}
