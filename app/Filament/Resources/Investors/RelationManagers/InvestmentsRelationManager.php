<?php

namespace App\Filament\Resources\Investors\RelationManagers;

use App\Filament\Concerns\HasTrashView;
use App\Filament\Resources\InvestmentRecords\InvestmentRecordResource;
use App\Models\Investment;
use App\Support\GuardedDelete;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class InvestmentsRelationManager extends RelationManager
{
    use HasTrashView;

    protected static string $relationship = 'investments';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Investments');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $this->trashQuery($query))
            // An investment has no name: the Delete confirmation asks for the investor and the amount.
            ->recordTitle(fn (Investment $record): string => ($record->investor?->name ?? __('Investment')).' · '.\App\Support\BanglaDigits::numberFormat((float) $record->amount, 0))
            ->columns([
            TextColumn::make('project.project_code')->label(__('Project')),
            TextColumn::make('project.name')->label(__('Project Name')),
            TextColumn::make('amount')->moneyWithoutTrailingZeroes('BDT'),
            TextColumn::make('coInvestor.name')->label(__('Joint investor'))->placeholder('-')->toggleable(),
            TextColumn::make('invested_at')->date(),
            TextColumn::make('status')
                ->label(__('Status'))
                ->badge()
                ->formatStateUsing(fn (?string $state): string => InvestmentRecordResource::statusLabel($state))
                ->color(fn (?string $state): string => InvestmentRecordResource::statusColor($state)),
            TextColumn::make('withdrawn_at')->label(__('Withdrawn on'))->date()->placeholder('-'),
            ViewColumn::make('phone_card')
                ->view('filament.investors.relation-investment-card')
                ->label('')
                ->hiddenFrom('md'),
        ])->extraAttributes(['class' => 'zz-project-relation'])->headerActions([
            $this->trashToggleAction(),
        ])->recordActions([
            ViewAction::make()->url(fn ($record): string => InvestmentRecordResource::getUrl('view', ['record' => $record])),
            InvestmentRecordResource::withdrawAction()->hidden(fn (): bool => $this->showTrash),
            // Same rule as on the project page: a withdrawn row, or a row copied from a group member, is not deleted here.
            GuardedDelete::guard(DeleteAction::make()->hidden(fn (Investment $record): bool => $this->showTrash || $record->isWithdrawn() || filled($record->group_member_id))),
            ...$this->trashRecordActions(),
        ]);
    }
}
