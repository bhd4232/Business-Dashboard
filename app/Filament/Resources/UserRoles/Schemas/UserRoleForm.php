<?php

namespace App\Filament\Resources\UserRoles\Schemas;

use App\Models\User;
use App\Models\UserRole;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use App\Support\Lang;

class UserRoleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('Role Details'))
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (string $operation, ?string $state, callable $set) => $operation === 'create'
                                ? $set('slug', Str::slug($state ?? '', '_'))
                                : null),

                        TextInput::make('slug')
                            ->required()
                            ->maxLength(255)
                            ->alphaDash()
                            // A role in Trash still holds its slug, so Restore never collides.
                            ->unique(UserRole::class, 'slug', ignoreRecord: true)
                            ->validationMessages(['unique' => __('This is already used, possibly by an item in Trash. Use another one, or restore or permanently delete the one in Trash.')]),

                        Toggle::make('is_active')
                            ->label(__('Active'))
                            ->default(true),
                    ])
                    ->columns(2),

                Section::make(__('Permissions'))
                    ->columnSpanFull()
                    ->schema([
                        // Nearly a hundred of them: the search box narrows the list to one area.
                        CheckboxList::make('permissions')
                            ->hiddenLabel()
                            ->options(Lang::map(User::CUSTOM_PERMISSION_OPTIONS))
                            ->default(['dashboard.view'])
                            ->columns(2)
                            ->searchable()
                            ->bulkToggleable(),
                    ]),
            ]);
    }
}
