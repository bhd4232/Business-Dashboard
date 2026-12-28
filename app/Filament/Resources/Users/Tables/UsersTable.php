<?php

namespace App\Filament\Resources\Users\Tables;

use App\Filament\Support\PhoneCardColumn;
use App\Models\User;
use App\Services\UserTrashService;
use App\Support\Lang;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                PhoneCardColumn::make(fn (User $record): array => [
                    'title' => $record->name,
                    'sub' => $record->email,
                    'badge' => self::roleName($record->role),
                    'badgeColor' => 'primary',
                    'meta' => [
                        $record->companies->pluck('name')->implode(', '),
                        $record->is_active ? null : __('Inactive'),
                    ],
                ]),

                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('email')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('role')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => self::roleName($state))
                    ->sortable(),

                TextColumn::make('companies.name')
                    ->label(__('Companies'))
                    ->badge()
                    ->separator(',')
                    ->toggleable(),

                IconColumn::make('is_active')
                    ->label(__('Active'))
                    ->boolean()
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

    public static function roleName(?string $role): string
    {
        return Lang::map(User::ROLES)[$role] ?? str($role ?? '')->headline()->toString();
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
