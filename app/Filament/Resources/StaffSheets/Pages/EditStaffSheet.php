<?php

namespace App\Filament\Resources\StaffSheets\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\StaffSheets\StaffSheetResource;
use App\Models\StaffSheet;
use App\Services\StaffSheetConflictException;
use App\Services\StaffSheetService;
use App\Support\ListHeaderActions;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * The editor of a staff sheet: the title, who sees it, the column titles and the rows (one text box per cell). The grid
 * keeps everything else the website stored with it (widths, styles, merged cells). The version opened travels with the
 * form (`base_updated_at`), so a save after someone else's is refused.
 */
class EditStaffSheet extends EditRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = StaffSheetResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var StaffSheet $sheet */
        $sheet = $this->getRecord();
        $cells = StaffSheetResource::cellCount($sheet);
        $grid = is_array($sheet->data) ? $sheet->data : [];
        $columns = array_values((array) ($grid['columns'] ?? []));

        $data['column_titles'] = array_map(
            fn (int $i): string => (string) (is_array($columns[$i] ?? null) ? ($columns[$i]['title'] ?? '') : ''),
            range(0, $cells - 1),
        );
        $data['rows'] = array_map(function ($row) use ($cells): array {
            $row = array_values((array) $row);
            $cellsOfRow = [];

            for ($i = 0; $i < $cells; $i++) {
                $cellsOfRow['c'.$i] = is_scalar($row[$i] ?? null) ? (string) $row[$i] : '';
            }

            return $cellsOfRow;
        }, (array) ($grid['data'] ?? []));
        $data['base_updated_at'] = app(StaffSheetService::class)->version($sheet);

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var StaffSheet $record */
        $service = app(StaffSheetService::class);
        $cells = StaffSheetResource::cellCount($record);
        $grid = is_array($record->data) ? $record->data : [];
        $columns = array_values((array) ($grid['columns'] ?? []));
        $titles = array_values((array) ($data['column_titles'] ?? []));

        for ($i = 0; $i < $cells; $i++) {
            $column = is_array($columns[$i] ?? null) ? $columns[$i] : ['width' => 110, 'type' => 'text'];
            $column['title'] = (string) ($titles[$i] ?? ($column['title'] ?? ''));
            $columns[$i] = $column;
        }

        $grid['columns'] = $columns;
        $grid['data'] = array_values(array_map(
            fn ($row): array => array_map(fn (int $i): string => (string) (((array) $row)['c'.$i] ?? ''), range(0, $cells - 1)),
            (array) ($data['rows'] ?? []),
        ));

        $changes = ['title' => $data['title'] ?? $record->title, 'data' => $grid];

        if (array_key_exists('visibility', $data)) {
            $changes['visibility'] = $data['visibility'];
        }

        try {
            $sheet = $service->save($record, $changes, (string) ($data['base_updated_at'] ?? ''), Auth::user());
        } catch (StaffSheetConflictException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->persistent()->send();

            throw new Halt;
        }

        $this->data['base_updated_at'] = $service->version($sheet);

        return $sheet;
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->getStickySaveFormAction(),
            ListHeaderActions::menu([
                Action::make('addColumn')
                    ->label(__('Add column'))
                    ->icon(Heroicon::OutlinedViewColumns)
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalDescription(__('A blank column is added at the end. Changes you have not saved yet are lost, so save first.'))
                    ->action(function (): void {
                        /** @var StaffSheet $sheet */
                        $sheet = $this->getRecord();
                        $grid = is_array($sheet->data) ? $sheet->data : ['data' => []];
                        $cells = StaffSheetResource::cellCount($sheet);
                        $columns = array_values((array) ($grid['columns'] ?? []));
                        $columns = array_pad($columns, $cells, ['title' => '', 'width' => 110, 'type' => 'text']);
                        $columns[] = ['title' => '', 'width' => 110, 'type' => 'text'];
                        $grid['columns'] = $columns;
                        $grid['data'] = array_map(fn ($row): array => array_pad(array_values((array) $row), $cells + 1, ''), (array) ($grid['data'] ?? []));

                        try {
                            app(StaffSheetService::class)->save($sheet, ['data' => $grid], (string) ($this->data['base_updated_at'] ?? ''), Auth::user());
                        } catch (StaffSheetConflictException $exception) {
                            Notification::make()->title($exception->getMessage())->danger()->persistent()->send();

                            return;
                        }

                        $this->redirect(StaffSheetResource::getUrl('edit', ['record' => $sheet]));
                    }),
                DeleteAction::make(),
            ]),
        ];
    }
}
