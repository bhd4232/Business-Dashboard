<?php

namespace App\Filament\Resources\StorefrontPaymentMethods;

use App\Filament\Clusters\Storefront;
use App\Filament\Concerns\TrashFollowsDelete;
use App\Filament\Resources\StorefrontPaymentMethods\Pages\CreateStorefrontPaymentMethod;
use App\Filament\Resources\StorefrontPaymentMethods\Pages\EditStorefrontPaymentMethod;
use App\Filament\Resources\StorefrontPaymentMethods\Pages\ListStorefrontPaymentMethods;
use App\Filament\Resources\StorefrontPaymentMethods\Pages\TrashedStorefrontPaymentMethods;
use App\Models\StorefrontPaymentMethod;
use App\Services\CompanyContext;
use App\Support\CompanyScopedUnique;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Unique;

class StorefrontPaymentMethodResource extends Resource
{
    use TrashFollowsDelete;

    protected static ?string $model = StorefrontPaymentMethod::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static ?string $cluster = Storefront::class;

    protected static ?int $navigationSort = 6;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationLabel(): string
    {
        return __('Payment Methods');
    }

    public static function getModelLabel(): string
    {
        return __('Payment Method');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Payment Methods');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Payment Method'))
                ->icon('heroicon-o-credit-card')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->infoTip(__('Only active methods below appear on the storefront checkout page, in this order.'))
                ->schema([
                    Select::make('company_id')
                        ->relationship('company', 'name')
                        ->required(fn (): bool => app(CompanyContext::class)->isAllCompanies())
                        ->visible(fn (): bool => app(CompanyContext::class)->isAllCompanies())
                        ->infoTip(__('Select the company that will offer this payment method.'))
                        ->searchable()
                        ->preload()
                        ->live(),
                    Select::make('type')
                        ->label(__('Type'))
                        ->options(fn (): array => collect(StorefrontPaymentMethod::TYPES)
                            ->map(fn (string $label): string => __($label))
                            ->all())
                        ->default(StorefrontPaymentMethod::TYPE_MANUAL)
                        ->required()
                        ->live()
                        ->infoTip(__('Cash on Delivery and the Online Gateway can each only be added once per company. Add as many Manual channels as you need.'))
                        ->rule(function (Get $get, ?StorefrontPaymentMethod $record): \Closure {
                            return function (string $attribute, mixed $value, \Closure $fail) use ($get, $record): void {
                                if ($value === StorefrontPaymentMethod::TYPE_MANUAL) {
                                    return;
                                }

                                $companyId = $get('company_id') ?? $record?->company_id ?? app(CompanyContext::class)->id();

                                // withoutGlobalScopes() on purpose: a method in Trash still counts, so a Restore can never make a second one.
                                $existing = StorefrontPaymentMethod::withoutGlobalScopes()
                                    ->where('company_id', $companyId)
                                    ->where('type', $value)
                                    ->when($record, fn ($query) => $query->whereKeyNot($record->getKey()))
                                    ->first();

                                if ($existing?->trashed()) {
                                    $fail(__('This company already has a payment method of this type, and it is in Trash. Restore it from Trash instead of adding another.'));
                                } elseif ($existing) {
                                    $fail(__('This company already has a payment method of this type. Edit the existing one instead of adding another.'));
                                }
                            };
                        }),
                    TextInput::make('name')
                        ->label(__('Name'))
                        ->required()
                        ->maxLength(255)
                        ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, ?Model $record): Unique => CompanyScopedUnique::rule()($rule, $record)->where('reseller_only', 0))
                        ->validationMessages(['unique' => __('This is already used, possibly by an item in Trash. Use another one, or restore or permanently delete the one in Trash.')])
                        ->placeholder('e.g. Rocket (Send Money), Bank Transfer')
                        ->infoTip(__('Shown to the customer as the option label at checkout.')),
                    Toggle::make('is_active')
                        ->label(__('Active (show at checkout)'))
                        ->default(true)
                        ->infoTip(fn (Get $get): ?string => $get('type') === StorefrontPaymentMethod::TYPE_ONLINE_GATEWAY
                            ? __('Also requires a configured, active gateway under Storefront Settings → Online Payments — this only controls whether it is offered as a normal checkout choice.')
                            : null),
                ])
                ->columns(['default' => 1, 'md' => 2]),

            Section::make(__('Manual transfer details'))
                ->icon('heroicon-o-device-phone-mobile')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->visible(fn (Get $get): bool => $get('type') === StorefrontPaymentMethod::TYPE_MANUAL)
                ->schema([
                    TextInput::make('account_number')
                        ->label(__('Send-money / account number'))
                        ->maxLength(255)
                        ->required(fn (Get $get): bool => $get('type') === StorefrontPaymentMethod::TYPE_MANUAL)
                        ->placeholder('01XXXXXXXXX or bank account number'),
                    Textarea::make('instructions')
                        ->label(__('Instructions'))
                        ->rows(2)
                        ->maxLength(500)
                        ->placeholder('Send Money to this number, then enter the Transaction ID below.')
                        ->columnSpanFull(),
                ])
                ->columns(['default' => 1, 'md' => 2]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('Method'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (StorefrontPaymentMethod $record): ?string => $record->account_number ?: null),

                TextColumn::make('type')
                    ->label(__('Type'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __(StorefrontPaymentMethod::TYPES[$state] ?? $state))
                    ->color(fn (string $state): string => match ($state) {
                        StorefrontPaymentMethod::TYPE_COD => 'success',
                        StorefrontPaymentMethod::TYPE_ONLINE_GATEWAY => 'info',
                        default => 'gray',
                    }),

                TextColumn::make('company.name')
                    ->label(__('Company'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('is_active')
                    ->label(__('Active'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Active') : __('Inactive'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray')
                    ->sortable(),

                TextColumn::make('sort_order')
                    ->label(__('Sort order'))
                    ->sortable(),

                ViewColumn::make('phone_card')
                    ->view('filament.storefront-payment-methods.list-card')
                    ->label('')
                    ->hiddenFrom('md')
                    ->extraAttributes(['class' => 'zz-payment-method-card-cell']),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label(__('Type'))
                    ->options(fn (): array => collect(StorefrontPaymentMethod::TYPES)
                        ->map(fn (string $label): string => __($label))
                        ->all()),
                TernaryFilter::make('is_active')->label(__('Active status')),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->recordActions([
                EditAction::make()
                    ->button()
                    ->color('primary'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading(__('No payment methods yet'))
            ->emptyStateDescription(__('Add the payment options customers can choose at checkout.'));
    }

    /** Reseller-only channels are managed in Reseller Settings, not in the store's own list. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->forStore();
    }

    public static function canViewAny(): bool
    {
        return Auth::user()?->canManageSettings() ?? false;
    }

    public static function canCreate(): bool
    {
        return Auth::user()?->canManageSettings() ?? false;
    }

    public static function canEdit($record): bool
    {
        return Auth::user()?->canManageSettings() ?? false;
    }

    public static function canDelete($record): bool
    {
        return Auth::user()?->canManageSettings() ?? false;
    }

    public static function canDeleteAny(): bool
    {
        return Auth::user()?->canManageSettings() ?? false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStorefrontPaymentMethods::route('/'),
            'trash' => TrashedStorefrontPaymentMethods::route('/trash'),
            'create' => CreateStorefrontPaymentMethod::route('/create'),
            'edit' => EditStorefrontPaymentMethod::route('/{record}/edit'),
        ];
    }
}
