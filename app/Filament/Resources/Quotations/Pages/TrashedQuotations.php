<?php

namespace App\Filament\Resources\Quotations\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\Quotations\QuotationResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Deleted quotations. Their items stay with them; Restore brings a quotation back as it was. The quotation number stays reserved while it is here (owner request 2026-11-01, docs/delete-and-trash-plan.md T4b).
 */
class TrashedQuotations extends TrashedRecords
{
    use HasListPageDesign;

    protected static string $resource = QuotationResource::class;

    /**
     * Restore is the explicit action; the permanent delete stays under the same
     * ellipsis menu used by quotation workflow actions.
     */
    public function table(Table $table): Table
    {
        return parent::table($table)->recordActions([
            RestoreAction::make()
                ->button()
                ->color('gray')
                ->authorize(fn (Model $record): bool => QuotationResource::canRestore($record))
                ->using(fn (Model $record, RestoreAction $action): bool => $this->restoreRecord($record, $action)),
            ActionGroup::make([
                ForceDeleteAction::make()
                    ->label(__('Delete permanently'))
                    ->authorize(fn (Model $record): bool => QuotationResource::canForceDelete($record)),
            ])
                ->icon('heroicon-o-ellipsis-horizontal')
                ->color('gray')
                ->iconButton()
                ->visible(fn (Model $record): bool => QuotationResource::canForceDelete($record)),
        ]);
    }
}
