<?php

namespace App\Filament\Resources\InvestmentRecords\RelationManagers;

use App\Filament\Concerns\HasTrashView;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class WitnessesRelationManager extends RelationManager
{
    use HasTrashView;

    protected static string $relationship = 'witnesses';

    protected static ?string $title = 'Deed Witnesses';

    /** Same fix as SecurityInstrumentsRelationManager — see its docblock (v3 P3). */
    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required(),
            TextInput::make('phone')->tel(),
            DatePicker::make('signed_date'),
            Textarea::make('address')->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query): Builder => $this->trashQuery($query))->columns([
            TextColumn::make('name'),
            TextColumn::make('phone')->placeholder('-'),
            TextColumn::make('signed_date')->date()->placeholder('-'),
        ])->headerActions([
            $this->trashToggleAction(),
            CreateAction::make()->hidden(fn (): bool => $this->showTrash)->mutateDataUsing(fn (array $data): array => [...$data, 'company_id' => $this->getOwnerRecord()->company_id]),
        ])
            ->recordActions([EditAction::make()->hidden(fn (): bool => $this->showTrash), DeleteAction::make(), ...$this->trashRecordActions()]);
    }
}
