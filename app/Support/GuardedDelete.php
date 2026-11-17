<?php

namespace App\Support;

use App\Services\LinkedRecordsGuard;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Delete actions for records that other modules or the money books rely on
 * (owner decision 2026-11-06, docs/delete-and-trash-plan.md T6): a record with
 * links is refused with a warning that names them, the rest of a bulk
 * selection still goes (to Trash, when the model has one).
 *
 *   BulkActionGroup::make([GuardedDelete::bulkAction()])   // bulk Delete selected
 *   GuardedDelete::guard(DeleteAction::make())              // a Delete on an Edit page
 *
 * The check itself is App\Services\LinkedRecordsGuard.
 */
class GuardedDelete
{
    public const TEST_FIELD = 'test_payment';

    /** A bulk "Delete selected" that skips and explains the linked records. */
    public static function bulkAction(?string $modalDescription = null, bool $testOption = false): DeleteBulkAction
    {
        $action = DeleteBulkAction::make();

        // Payments: only ones made for testing may go (owner decision 2026-11-07), so the modal asks.
        $action = $testOption
            ? $action
                ->schema(fn (): array => [
                    ...TypeToConfirmDelete::countFields(),
                    Toggle::make(self::TEST_FIELD)
                        ->label(__('These are test payments'))
                        ->infoTip(__('A payment is a transaction and is not deleted. Switch this on only for payments made while testing the system. They can then be deleted after the customer or supplier, and their orders or purchases, are deleted first.')),
                ])
                ->using(fn (Collection $records, array $data) => self::deleteUnlinked($records, (bool) ($data[self::TEST_FIELD] ?? false)))
            : $action->using(fn (Collection $records) => self::deleteUnlinked($records));

        return $modalDescription === null ? $action : $action->modalDescription($modalDescription);
    }

    /** A single Delete that stops with the warning when the record is linked. */
    public static function guard(DeleteAction $action): DeleteAction
    {
        return $action->before(function (Model $record, DeleteAction $action): void {
            if (($why = app(LinkedRecordsGuard::class)->refusal($record)) !== null) {
                Notification::make()->title(__('Not deleted'))->body($why)->danger()->persistent()->send();
                $action->halt();
            }
        });
    }

    /** @param  Collection<int, Model>  $records */
    public static function deleteUnlinked(Collection $records, bool $testDelete = false): void
    {
        $guard = app(LinkedRecordsGuard::class);
        $moved = 0;
        $refused = [];

        foreach ($records as $record) {
            if (($why = $guard->refusal($record, $testDelete)) !== null) {
                $refused[] = TypeToConfirmDelete::recordName($record).': '.$why;

                continue;
            }

            $record->delete();
            $moved++;
        }

        if ($moved > 0) {
            $title = TypeToConfirmDelete::usesSoftDeletes($records->first())
                ? __(':count records moved to trash', ['count' => $moved])
                : __(':count records deleted', ['count' => $moved]);

            Notification::make()->title($title)->success()->send();
        }

        if ($refused !== []) {
            Notification::make()->title(__('Not deleted'))->body(implode("\n", $refused))->danger()->persistent()->send();
        }
    }
}
