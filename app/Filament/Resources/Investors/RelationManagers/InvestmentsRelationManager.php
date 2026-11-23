<?php

namespace App\Filament\Resources\Investors\RelationManagers;

use App\Filament\Resources\InvestmentRecords\InvestmentRecordResource;
use Filament\Actions\ViewAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;

class InvestmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'investments';

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('project.project_code')->label(__('Project')),
            TextColumn::make('project.name')->label(__('Project Name')),
            TextColumn::make('amount')->moneyWithoutTrailingZeroes('BDT'),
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
        ])->extraAttributes(['class' => 'zz-project-relation'])->recordActions([
            ViewAction::make()->url(fn ($record): string => InvestmentRecordResource::getUrl('view', ['record' => $record])),
            InvestmentRecordResource::withdrawAction(),
        ]);
    }
}
