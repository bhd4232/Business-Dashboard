<?php

namespace App\Filament\Resources\Categories\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Pages\TrashedRecords;
use Filament\Actions\ActionGroup;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Deleted categories. Restoring one puts it back on the storefront, with its products (owner request 2026-11-01, docs/delete-and-trash-plan.md T3).
 */
class TrashedCategories extends TrashedRecords
{
    use HasListPageDesign;

    protected static string $resource = CategoryResource::class;

    public function getTitle(): string
    {
        return __('Categories trash');
    }

    public function table(Table $table): Table
    {
        return parent::table($table)->recordActions([
            RestoreAction::make()
                ->button()
                ->color('gray')
                ->authorize(fn (Model $record): bool => CategoryResource::canRestore($record))
                ->using(fn (Model $record, RestoreAction $action): bool => $this->restoreRecord($record, $action)),
            ActionGroup::make([
                ForceDeleteAction::make()
                    ->label(__('Delete permanently'))
                    ->authorize(fn (Model $record): bool => CategoryResource::canForceDelete($record)),
            ])
                ->icon('heroicon-o-ellipsis-horizontal')
                ->color('gray')
                ->iconButton()
                ->visible(fn (Model $record): bool => CategoryResource::canForceDelete($record)),
        ]);
    }
}
