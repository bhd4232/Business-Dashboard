<?php

namespace App\Filament\Resources\ProductReviews\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\ProductReviews\ProductReviewResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Deleted product reviews. A restored review shows again if it was approved (owner request 2026-11-01, docs/delete-and-trash-plan.md T3).
 */
class TrashedProductReviews extends TrashedRecords
{
    use HasListPageDesign;

    protected static string $resource = ProductReviewResource::class;

    public function getTitle(): string
    {
        return __('Reviews trash');
    }

    public function table(Table $table): Table
    {
        return parent::table($table)->recordActions([
            RestoreAction::make()
                ->button()
                ->color('gray')
                ->authorize(fn (Model $record): bool => ProductReviewResource::canRestore($record))
                ->using(fn (Model $record, RestoreAction $action): bool => $this->restoreRecord($record, $action)),
            ActionGroup::make([
                ForceDeleteAction::make()
                    ->label(__('Delete permanently'))
                    ->authorize(fn (Model $record): bool => ProductReviewResource::canForceDelete($record)),
            ])
                ->icon('heroicon-o-ellipsis-horizontal')
                ->color('gray')
                ->iconButton()
                ->visible(fn (Model $record): bool => ProductReviewResource::canForceDelete($record)),
        ]);
    }
}
