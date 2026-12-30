<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Models\ProductVideo;
use App\Support\CompanyMedia;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * All videos imported from a supplier page (the first is also the product's
 * main video). Read-only: the file itself is managed by the import job.
 */
class ProductVideosRelationManager extends ProductLedgerRelationManager
{
    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Videos');
    }

    public function ledgerCount(): int
    {
        return $this->getOwnerRecord()->videos()->count();
    }

    public function ledgerSummary(int $count): string
    {
        return trans_choice(':count video|:count videos', $count, ['count' => $count]);
    }

    protected static string $relationship = 'videos';

    protected static ?string $title = 'Videos';

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('sort_order')
                    ->label(__('Sort order'))
                    ->numeric()
                    ->sortable(),

                TextColumn::make('path')
                    ->label(__('Video'))
                    ->formatStateUsing(fn (string $state): string => basename($state))
                    ->limit(60),

                TextColumn::make('created_at')
                    ->label(__('Added'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->recordActions([
                Action::make('open')
                    ->label(__('Open action'))
                    ->icon('heroicon-o-play')
                    ->url(fn (ProductVideo $record): ?string => CompanyMedia::publicUrl(
                        $record->path,
                        $this->getOwnerRecord(),
                    ))
                    ->openUrlInNewTab(),
            ])
            ->defaultSort('sort_order');
    }

    public function isReadOnly(): bool
    {
        return true;
    }
}
