<?php

namespace App\Filament\Resources\Orders\RelationManagers;

use App\Models\OrderCost;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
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
class CostsRelationManager extends RelationManager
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

    public function table(Table $table): Table
    {
        return $table
            ->extraAttributes(['class' => 'zz-rm-table zz-rm-costs'])
            ->recordActionsColumnLabel(__('Action'))
            ->columns([
                ViewColumn::make('card')
                    ->label('')
                    ->view('filament.orders.relation-cards.cost')
                    ->hiddenFrom('md'),
                TextColumn::make('cost_head')
                    ->label(__('Cost Head'))
                    ->badge()
                    ->visibleFrom('md')
                    ->formatStateUsing(fn (string $state): string => Lang::map(OrderCost::HEADS)[$state] ?? str($state)->headline()->toString()),
                TextColumn::make('amount')->label(__('Amount'))
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->visibleFrom('md')
                    ->summarize(Sum::make()->moneyWithoutTrailingZeroes('BDT')),
                TextColumn::make('note')->label(__('Note'))->limit(40)->placeholder('-')->visibleFrom('md'),
                TextColumn::make('updated_at')->dateTime()->label(__('Updated At'))->visibleFrom('md'),
            ])
            ->defaultSort('created_at', 'desc')
            ->headerActions([CreateAction::make()])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
