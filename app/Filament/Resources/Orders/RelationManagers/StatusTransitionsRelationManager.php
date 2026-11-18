<?php

namespace App\Filament\Resources\Orders\RelationManagers;

use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use App\Support\Lang;

class StatusTransitionsRelationManager extends OrderLedgerRelationManager
{
    protected static string $relationship = 'statusTransitions';

    protected static ?string $title = 'Status History';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Status History');
    }

    public function ledgerCount(): int
    {
        return $this->getRelationship()->count();
    }

    public function ledgerSummary(int $count): string
    {
        if ($count === 0) {
            return __('No changes');
        }

        return $count === 1
            ? __('1 change')
            : __(':count changes', ['count' => $count]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->extraAttributes(['class' => 'zz-rm-table zz-rm-status'])
            ->columns([
                ViewColumn::make('card')
                    ->label('')
                    ->view('filament.orders.relation-cards.status'),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
