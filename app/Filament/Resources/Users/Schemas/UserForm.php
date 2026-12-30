<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\Company;
use App\Models\EmailMailbox;
use App\Models\User;
use App\Models\UserRole;
use App\Services\Email\Inbox\EmailMailboxAccess;
use App\Support\AdminPassword;
use App\Support\AppUsername;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Schema as SchemaFacade;
use Illuminate\Support\Str;
use App\Support\Lang;

class UserForm
{
    /**
     * The email mailboxes the editor can hand out, grouped by company: [company name => [mailbox id => address]].
     *
     * @return array<string, array<int, string>>
     */
    protected static function emailMailboxOptions(): array
    {
        if (! SchemaFacade::hasTable('email_mailboxes')) {
            return [];
        }

        $companies = Company::query()
            ->where('is_active', true)
            ->whereIn('id', auth()->user()?->assignableCompanyIds() ?? [])
            ->orderBy('name')
            ->pluck('name', 'id');

        $boxes = EmailMailbox::withoutGlobalScopes()
            ->whereIn('company_id', $companies->keys())
            ->orderBy('id')
            ->get(['id', 'company_id', 'name', 'address'])
            ->groupBy('company_id');

        $options = [];

        foreach ($companies as $companyId => $companyName) {
            foreach ($boxes->get($companyId, collect()) as $box) {
                $options[$companyName][$box->getKey()] = $box->address;
            }
        }

        return $options;
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('User Information'))
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(255),

                        TextInput::make('username')
                            ->label(__('Username'))
                            ->maxLength(30)
                            ->dehydrateStateUsing(fn ($state) => filled($state) ? AppUsername::normalize((string) $state) : null)
                            ->disabled(fn (?User $record): bool => $record !== null && ! (auth()->user()?->canChangeCredentialsOf($record) ?? false))
                            ->rule(fn (?User $record): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($record): void {
                                if (blank($value)) {
                                    return;
                                }

                                if (! AppUsername::isValid((string) $value)) {
                                    $fail(__('Use 3 to 30 letters, digits, dots, dashes or underscores, with at least one letter.'));
                                } elseif (! AppUsername::isFree((string) $value, $record)) {
                                    $fail(__('This username is already taken.'));
                                }
                            })
                            ->infoTip(__('Optional. A second way to sign in, in the web admin and the IMS app, besides the e-mail address.')),

                        TextInput::make('email')
                            ->email()
                            ->required()
                            // E-mail and password are how one signs in as this user: locked unless the
                            // editor may change them (EditUser enforces the same on save).
                            ->disabled(fn (?User $record): bool => $record !== null && ! (auth()->user()?->canChangeCredentialsOf($record) ?? false))
                            ->unique(ignoreRecord: true)
                            // A user in Trash still holds their email, so Restore never collides.
                            ->validationMessages(['unique' => __('This is already used, possibly by an item in Trash. Use another one, or restore or permanently delete the one in Trash.')])
                            ->maxLength(255),

                        Select::make('role')
                            ->options(fn (): array => User::roleOptions())
                            // Only a Super Admin changes permissions; others
                            // see the role but can't change it (CreateUser /
                            // EditUser also enforce this server-side).
                            ->disabled(fn (): bool => ! (auth()->user()?->canChangePermissions() ?? false))
                            ->default(fn (): ?string => User::defaultRole())
                            ->selectablePlaceholder(false)
                            ->searchable()
                            ->preload()
                            ->createOptionForm([
                                TextInput::make('name')
                                    ->label(__('Role Name'))
                                    ->required()
                                    ->maxLength(255),

                                CheckboxList::make('permissions')
                                    ->label(__('Permissions'))
                                    ->options(Lang::map(User::CUSTOM_PERMISSION_OPTIONS))
                                    ->default(['dashboard.view'])
                                    ->columns(2)
                                    ->searchable()
                                    ->bulkToggleable(),
                            ])
                            ->createOptionAction(fn (Action $action): Action => $action
                                ->label(__('Create role'))
                                ->icon('heroicon-o-plus')
                                ->modalHeading(__('Create user role')))
                            ->createOptionUsing(function (array $data): string {
                                abort_unless(auth()->user()?->canChangePermissions(), 403);

                                $slug = Str::slug($data['name'], '_');
                                $originalSlug = $slug;
                                $suffix = 2;

                                while (
                                    array_key_exists($slug, User::ROLES) ||
                                    UserRole::withTrashed()->where('slug', $slug)->exists()
                                ) {
                                    $slug = "{$originalSlug}_{$suffix}";
                                    $suffix++;
                                }

                                UserRole::query()->create([
                                    'name' => $data['name'],
                                    'slug' => $slug,
                                    'permissions' => $data['permissions'] ?? [],
                                    'is_active' => true,
                                ]);

                                return $slug;
                            })
                            ->required()
                            ->native(false),

                        Toggle::make('is_active')
                            ->label(__('Active'))
                            ->default(true),
                    ])
                    ->columns(2),

                Section::make(__('Password'))
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('password')
                            ->password()
                            ->revealable()
                            ->rule(AdminPassword::rule())
                            ->disabled(fn (?User $record): bool => $record !== null && ! (auth()->user()?->canChangeCredentialsOf($record) ?? false))
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->infoTip(__('Leave blank while editing to keep the current password.')),
                    ]),

                Section::make(__('Company Access'))
                    ->columnSpanFull()
                    ->schema([
                        Select::make('company_ids')
                            ->label(__('Assigned Companies'))
                            ->multiple()
                            // Only companies the signed-in user may hand out
                            // (all for a Super Admin); CreateUser/EditUser
                            // enforce the same rule server-side.
                            ->options(fn (): array => SchemaFacade::hasTable('companies') ? Company::query()
                                ->where('is_active', true)
                                ->whereIn('id', auth()->user()?->assignableCompanyIds() ?? [])
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all() : [])
                            ->preload()
                            ->searchable()
                            ->afterStateHydrated(function (Select $component, ?User $record): void {
                                if (! $record?->exists) {
                                    return;
                                }

                                // Companies the signed-in user can't hand out stay
                                // out of the field; EditUser keeps them as they are.
                                $component->state(array_values(array_intersect(
                                    $record->companies()->pluck('companies.id')->map(fn ($id): int => (int) $id)->all(),
                                    auth()->user()?->assignableCompanyIds() ?? [],
                                )));
                            }),

                        Select::make('default_company_id')
                            ->label(__('Default Company'))
                            // Only companies the signed-in user may hand out
                            // (all for a Super Admin); CreateUser/EditUser
                            // enforce the same rule server-side.
                            ->options(fn (): array => SchemaFacade::hasTable('companies') ? Company::query()
                                ->where('is_active', true)
                                ->whereIn('id', auth()->user()?->assignableCompanyIds() ?? [])
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all() : [])
                            ->searchable()
                            ->preload()
                            ->infoTip(__('Used when staff sign in or when no company is selected.'))
                            ->afterStateHydrated(function (Select $component, ?User $record): void {
                                if (! $record?->exists) {
                                    return;
                                }

                                $default = $record->companies()
                                    ->wherePivot('is_default', true)
                                    ->value('companies.id');

                                $component->state(
                                    $default !== null && in_array((int) $default, auth()->user()?->assignableCompanyIds() ?? [], true)
                                        ? (int) $default
                                        : null,
                                );
                            }),

                        // Owner request 2026-11-19: a sales admin sees the sales mailbox only. Empty = every mailbox
                        // of the person's companies; chosen = only those (per company). Only a Super Admin changes
                        // it, like the role; EditUser / CreateUser ignore it for anyone else.
                        Select::make('email_mailbox_ids')
                            ->label(__('Email mailboxes this person can open'))
                            ->multiple()
                            ->placeholder(__('All mailboxes'))
                            ->options(fn (): array => self::emailMailboxOptions())
                            ->searchable()
                            ->disabled(fn (): bool => ! (auth()->user()?->canChangePermissions() ?? false))
                            ->infoTip(__('Leave empty to let this person open every mailbox of their companies. Choose some to limit them to those mailboxes only: they will not see, search, get alerts for or download files of any other mailbox. A company with none chosen stays fully open.'))
                            ->columnSpanFull()
                            ->visible(fn (): bool => SchemaFacade::hasTable('email_mailbox_user'))
                            ->afterStateHydrated(function (Select $component, ?User $record): void {
                                $component->state($record?->exists ? app(EmailMailboxAccess::class)->selectedIds($record) : []);
                            }),
                    ])
                    ->columns(2)
                    ->visible(fn (): bool => SchemaFacade::hasTable('companies')),
            ]);
    }
}
