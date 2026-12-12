<?php

namespace App\Filament\Resources\Users\Tables;

use App\Models\User;
use App\Services\UserTrashService;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use App\Support\Lang;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable()
                    ->description(fn (User $record): string => (string) $record->email),

                TextColumn::make('email')
                    ->searchable()
                    ->sortable()
                    ->visibleFrom('md'),

                TextColumn::make('role')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Lang::map(User::ROLES)[$state] ?? str($state ?? '')->headline()->toString())
                    ->sortable(),

                TextColumn::make('companies.name')
                    ->label(__('Companies'))
                    ->badge()
                    ->separator(',')
                    ->toggleable(),

                TextColumn::make('is_active')
                    ->label(__('Active'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Active') : __('Inactive'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray')
                    ->sortable(),

                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('role')->options(Lang::map(User::ROLES)),
                TernaryFilter::make('is_active')->label(__('Active status')),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    // Checked per selected user, so a Super Admin in the
                    // selection is skipped for anyone who isn't one.
                    DeleteBulkAction::make()
                        ->label(__('Move to trash'))
                        ->authorizeIndividualRecords('delete')
                        ->using(fn (Collection $records) => self::moveToTrash($records)),
                ]),
            ]);
    }

    /**
     * Move the chosen users to Trash one by one: a user with records (or yourself, or the last active
     * Super Admin) is refused with the reason, and the rest still go (owner decision 2026-11-06).
     *
     * @param  Collection<int, User>  $records
     */
    public static function moveToTrash(Collection $records): void
    {
        $service = app(UserTrashService::class);
        $moved = 0;
        $refused = [];

        foreach ($records as $user) {
            $why = $service->tryMoveToTrash($user);

            if ($why === null) {
                $moved++;
            } else {
                $refused[] = $user->name.': '.$why;
            }
        }

        if ($moved > 0) {
            Notification::make()->title(__(':count users moved to trash', ['count' => $moved]))->success()->send();
        }

        if ($refused !== []) {
            Notification::make()->title(__('Not moved to trash'))->body(implode("\n", $refused))->danger()->persistent()->send();
        }
    }
}
