<?php

namespace App\Filament\Resources\InvestmentRecords\RelationManagers;

use App\Filament\Concerns\HasTrashView;
use App\Models\InvestmentWitness;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class WitnessesRelationManager extends RelationManager
{
    use HasTrashView;

    protected static string $relationship = 'witnesses';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Deed witnesses');
    }

    /** Same fix as SecurityInstrumentsRelationManager — see its docblock (v3 P3). */
    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Witness details'))
                ->icon('heroicon-o-user')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->schema([
                    TextInput::make('name')->label(__('Name'))->required(),
                    TextInput::make('phone')->label(__('Phone'))->tel(),
                    DatePicker::make('signed_date')->label(__('Signed date')),
                    Textarea::make('address')->label(__('Address'))->columnSpanFull(),
                ])->columns(['default' => 1, 'md' => 2]),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query): Builder => $this->trashQuery($query))
            ->extraAttributes(['class' => 'zz-project-relation'])
            ->emptyStateHeading(__('No deed witnesses'))
            ->emptyStateDescription(__('Add the people who signed the deed as witnesses.'))
            ->columns([
                TextColumn::make('name')->label(__('Name')),
                TextColumn::make('phone')->label(__('Phone'))->placeholder('-'),
                TextColumn::make('signed_date')->label(__('Signed date'))->date()->placeholder('-'),
                ViewColumn::make('phone_card')
                    ->view('filament.investment-records.witness-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])->headerActions([
                $this->trashToggleAction(),
                CreateAction::make()
                    ->label(__('New witness'))
                    ->modalHeading(__('New witness'))
                    ->hidden(fn (): bool => $this->showTrash)
                    ->mutateDataUsing(fn (array $data): array => [...$data, 'company_id' => $this->getOwnerRecord()->company_id]),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalHeading(fn (InvestmentWitness $record): string => __('Edit witness').' · '.$record->name)
                    ->hidden(fn (): bool => $this->showTrash),
                DeleteAction::make(),
                ...$this->trashRecordActions(),
            ]);
    }
}
