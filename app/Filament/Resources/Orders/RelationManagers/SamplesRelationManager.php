<?php

namespace App\Filament\Resources\Orders\RelationManagers;

use App\Filament\Concerns\HasTrashView;
use App\Models\OrderSample;
use App\Models\Product;
use App\Support\Lang;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Samples the customer took with the order (owner request 2026-11-28): a wholesale customer who confirms an order from
 * the office or by phone, pays an advance and wants a sample. The record says what was given, the day, how it was handed
 * over and who took it. It moves no stock and no money. Delete moves a record to this table's Trash.
 */
class SamplesRelationManager extends OrderLedgerRelationManager
{
    use HasTrashView;

    protected static string $relationship = 'samples';

    protected static ?string $title = 'Samples';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Samples');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            DatePicker::make('given_on')
                ->label(__('Given on'))
                ->default(now())
                ->native(false)
                ->required(),
            Select::make('handed_over')
                ->label(__('How it was handed over'))
                ->options(Lang::map(OrderSample::HANDED_OVER))
                ->default(OrderSample::HANDED_OVER_OFFICE)
                ->native(false)
                ->selectablePlaceholder(false)
                ->required(),
            Repeater::make('items')
                ->label(__('What was given'))
                ->infoTip(__('Pick a product from the list, or type a name for something that is not in it. A sample is only a record: it does not change the stock.'))
                ->schema([
                    Select::make('product_id')
                        ->label(__('Product'))
                        ->options(fn (): array => Product::query()->where('is_active', true)->orderBy('name')->limit(200)->pluck('name', 'id')->all())
                        ->searchable()
                        ->getSearchResultsUsing(fn (string $search): array => Product::query()->where('is_active', true)->where('name', 'like', "%{$search}%")->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                        ->live(),
                    TextInput::make('name')
                        ->label(__('Name'))
                        ->required(fn (Get $get): bool => blank($get('product_id')))
                        ->maxLength(255),
                    TextInput::make('quantity')
                        ->label(__('Quantity'))
                        ->numeric()
                        ->integer()
                        ->minValue(1)
                        ->default(1)
                        ->required(),
                ])
                ->columns(['default' => 1, 'md' => 3])
                ->minItems(1)
                ->defaultItems(1)
                ->addActionLabel(__('Add another sample'))
                ->columnSpanFull(),
            TextInput::make('taken_by')
                ->label(__('Taken by'))
                ->infoTip(__('The name of the person who took the sample, when it is not the customer.'))
                ->maxLength(255),
            Textarea::make('note')
                ->label(__('Note'))
                ->rows(2)
                ->columnSpanFull(),
        ])->columns(['default' => 1, 'md' => 2]);
    }

    public function ledgerCount(): int
    {
        return $this->ledgerQuery()->count();
    }

    public function ledgerSummary(int $count): string
    {
        if ($count === 0) {
            return __('No samples');
        }

        return $count === 1
            ? __('1 sample')
            : __(':count samples', ['count' => $count]);
    }

    protected function ledgerQuery(): Builder
    {
        $query = $this->getRelationship()->getQuery();

        return $this->showTrash ? $query->onlyTrashed() : $query;
    }

    public function table(Table $table): Table
    {
        return $table
            ->extraAttributes(['class' => 'zz-rm-table zz-rm-samples'])
            ->modifyQueryUsing(fn (Builder $query): Builder => $this->trashQuery($query))
            // A sample has no name: the Delete confirmation asks for "Sample #12".
            ->recordTitle(fn (OrderSample $record): string => __('Sample').' #'.$record->getKey())
            ->recordActionsColumnLabel(__('Action'))
            ->columns([
                ViewColumn::make('card')
                    ->label('')
                    ->view('filament.orders.relation-cards.sample'),
            ])
            ->defaultSort('given_on', 'desc')
            ->headerActions([
                $this->trashToggleAction(),
                CreateAction::make()
                    ->label(__('Record a sample'))
                    ->modalHeading(__('Record a sample'))
                    ->createAnother(false)
                    ->hidden(fn (): bool => $this->showTrash)
                    ->mutateDataUsing(fn (array $data): array => [...$data, 'items' => OrderSample::normalizeItems($data['items'] ?? [])]),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalHeading(__('Edit sample'))
                    ->hidden(fn (): bool => $this->showTrash)
                    ->mutateRecordDataUsing(fn (array $data): array => [
                        ...$data,
                        'items' => collect($data['items'] ?? [])->map(fn (array $line): array => [
                            'product_id' => $line['product_id'] ?? null,
                            'name' => $line['name'] ?? '',
                            'quantity' => $line['quantity'] ?? 1,
                        ])->values()->all(),
                    ])
                    ->mutateDataUsing(fn (array $data): array => [...$data, 'items' => OrderSample::normalizeItems($data['items'] ?? [])]),
                DeleteAction::make()
                    ->modalDescription(__('This sample record will be moved to Trash. Open Trash above this table to restore it, or to delete it permanently.')),
                ...$this->trashRecordActions(),
            ]);
    }
}
