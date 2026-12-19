<?php

namespace App\Filament\Resources\Orders\RelationManagers;

use App\Models\OrderCost;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use App\Support\Lang;

/**
 * Order-level "Associated Costs" ledger (OrderCost) — Purchase / Courier
 * Delivery / COD / Other cost lines, itemized and notatable rather than a
 * single settings-driven number. Feeds Order::profit() on OrderInfolist's
 * Totals section.
 */
class CostsRelationManager extends OrderLedgerRelationManager
{
    protected static string $relationship = 'costs';

    protected static ?string $title = 'Associated Costs';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Associated Costs');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('cost_head')
                ->label(__('Cost Head'))
                ->options(Lang::map(OrderCost::HEADS))
                ->default(OrderCost::HEAD_OTHER)
                ->native(false)
                ->required(),
            TextInput::make('amount')->label(__('Amount'))
                ->numeric()
                ->prefix('৳')
                ->minValue(0)
                ->required(),
            Textarea::make('note')->label(__('Note'))
                ->rows(2)
                ->columnSpanFull(),
        ]);
    }

    public function ledgerCount(): int
    {
        return $this->getRelationship()->count();
    }

    public function ledgerSummary(int $count): string
    {
        if ($count === 0) {
            return __('No costs');
        }

        $total = (float) $this->getRelationship()->sum('amount');
        $label = $count === 1
            ? __('1 cost')
            : __(':count costs', ['count' => $count]);

        return $this->compactMoney($total).' · '.$label;
    }

    public function table(Table $table): Table
    {
        return $table
            ->extraAttributes(['class' => 'zz-rm-table zz-rm-costs'])
            ->recordActionsColumnLabel(__('Action'))
            ->columns([
                ViewColumn::make('card')
                    ->label('')
                    ->view('filament.orders.relation-cards.cost'),
            ])
            ->defaultSort('created_at', 'desc')
            ->headerActions([CreateAction::make()])
            // A courier cost kept from a booking follows the booking (CourierCostService): it is not edited or deleted by
            // hand. Typing a cost of the same kind replaces it.
            ->recordActions([
                EditAction::make()->hidden(fn (OrderCost $record): bool => $record->isFromCourierBooking()),
                DeleteAction::make()->hidden(fn (OrderCost $record): bool => $record->isFromCourierBooking()),
            ]);
    }
}
