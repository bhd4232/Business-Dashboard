<?php

namespace App\Filament\Resources\ChannelPartners\RelationManagers;

use App\Filament\Resources\Investors\InvestorResource;
use App\Models\Investor;
use App\Services\InvestorPortalService;
use Filament\Actions\ViewAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Investors this channel partner brought in. Assigned from the investor side. */
class ReferredInvestorsRelationManager extends RelationManager
{
    protected static string $relationship = 'investors';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Investors brought in');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable(),
                TextColumn::make('phone')->label(__('Phone')),
                // Group money once, not once per project: the portal's capital at work.
                TextColumn::make('active_capital')->label(__('Active capital'))->state(fn (Investor $record): float => app(InvestorPortalService::class)->capitalAtWorkOf((int) $record->getKey()))->moneyWithoutTrailingZeroes('BDT')->placeholder('-'),
                ViewColumn::make('phone_card')
                    ->view('filament.channel-partners.relation-investor-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->extraAttributes(['class' => 'zz-project-relation'])
            ->recordActions([
                ViewAction::make()->url(fn (Investor $record): string => InvestorResource::getUrl('view', ['record' => $record])),
            ]);
    }
}
