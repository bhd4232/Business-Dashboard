<?php

namespace App\Filament\Resources\UserRoles\Tables;

use App\Filament\Support\PhoneCardColumn;
use App\Models\UserRole;
use App\Support\BanglaDigits;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

class UserRolesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                PhoneCardColumn::make(fn (UserRole $record): array => [
                    'title' => $record->name,
                    'sub' => $record->slug,
                    'badge' => $record->is_active ? __('Active') : __('Inactive'),
                    'badgeColor' => $record->is_active ? 'success' : 'gray',
                    'meta' => [
                        BanglaDigits::localize(__(':count permissions', ['count' => count(array_filter($record->permissions ?? []))])),
                    ],
                ]),

                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('slug')
                    ->searchable()
                    ->sortable(),

                ViewColumn::make('permissions')
                    ->view('filament.tables.columns.permissions-preview'),

                IconColumn::make('is_active')
                    ->label(__('Active'))
                    ->boolean()
                    ->sortable(),

                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->using(fn (Collection $records) => self::deleteUnused($records)),
                ]),
            ]);
    }

    /**
     * Roles that no user holds go to Trash; a role with users is refused with the reason and the
     * rest still go (owner decision 2026-11-06).
     *
     * @param  Collection<int, UserRole>  $records
     */
    public static function deleteUnused(Collection $records): void
    {
        $moved = 0;
        $refused = [];

        foreach ($records as $role) {
            if (($why = $role->deleteRefusal()) !== null) {
                $refused[] = $role->name.': '.$why;

                continue;
            }

            $role->delete();
            $moved++;
        }

        if ($moved > 0) {
            Notification::make()->title(__(':count roles moved to trash', ['count' => $moved]))->success()->send();
        }

        if ($refused !== []) {
            Notification::make()->title(__('Not deleted'))->body(implode("\n", $refused))->danger()->persistent()->send();
        }
    }
}
