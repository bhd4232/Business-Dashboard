<?php

namespace App\Filament\Resources\MetaAdAccounts;

use App\Filament\Clusters\Ads;
use App\Filament\Concerns\TrashFollowsDelete;
use App\Filament\Resources\MetaAdAccounts\Pages\CreateMetaAdAccount;
use App\Filament\Resources\MetaAdAccounts\Pages\EditMetaAdAccount;
use App\Filament\Resources\MetaAdAccounts\Pages\ListMetaAdAccounts;
use App\Filament\Resources\MetaAdAccounts\Pages\TrashedMetaAdAccounts;
use App\Models\Company;
use App\Models\MetaAdAccount;
use App\Services\CompanyContext;
use App\Services\MetaMarketingApiClient;
use App\Support\BanglaDigits;
use App\Support\MoneyFormatter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema as SchemaFacade;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Meta Ads account credentials — App ID/Secret/Access Token/Ad Account ID,
 * the same fields Nuport's own "Meta Ads Account Settings" screen asks for
 * (Warehouses is the one Nuport field skipped: this app has no warehouse
 * concept). Encrypted-credentials form mirrors CourierProviderResource.
 */
class MetaAdAccountResource extends Resource
{
    use TrashFollowsDelete;

    protected static ?string $model = MetaAdAccount::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static ?string $cluster = Ads::class;

    protected static ?string $navigationLabel = 'Ad Accounts';

    protected static ?int $navigationSort = 1;

    public static function getNavigationLabel(): string
    {
        return __('Ad Accounts');
    }

    public static function getModelLabel(): string
    {
        return __('ad account');
    }

    public static function getPluralModelLabel(): string
    {
        return __('ad accounts');
    }

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Meta Ads Account'))
                ->icon('heroicon-o-key')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->schema([
                    Select::make('company_id')
                        ->label(__('Company'))
                        ->options(fn (): array => Company::query()
                            ->where('is_active', true)
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all())
                        ->searchable()
                        ->preload()
                        ->required(fn (): bool => app(CompanyContext::class)->isAllCompanies())
                        ->visible(fn (): bool => app(CompanyContext::class)->isAllCompanies())
                        ->infoTip(__('Select the company that will own this ad account.')),
                    TextInput::make('name')
                        ->label(__('Account Label'))
                        ->placeholder(__('e.g. Main Store'))
                        ->required()
                        ->maxLength(255),
                    Toggle::make('is_active')
                        ->label(__('Active'))
                        ->default(true),
                    Toggle::make('is_default')
                        ->label(__('Set as default ad account'))
                        ->infoTip(__('The Meta Ads dashboard opens to this account when a company has more than one. Only one account per company can be default.'))
                        ->default(false),
                ])
                ->columns(['default' => 1, 'md' => 2])
                ->collapsible(),

            Section::make(__('API Credentials'))
                ->icon('heroicon-o-lock-closed')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->infoTip(__('From Meta Business Settings > System Users (or an app you control) with ads_management/ads_read permission on this ad account.'))
                ->schema([
                    TextInput::make('credentials.app_id')
                        ->label(__('App ID'))
                        ->required()
                        ->maxLength(255)
                        ->infoTip(__('developers.facebook.com → My Apps → select your app → Settings > Basic. The "App ID" is shown at the top of that page.')),
                    TextInput::make('credentials.app_secret')
                        ->label(__('App Secret'))
                        ->password()
                        ->revealable()
                        ->required(fn (?MetaAdAccount $record): bool => $record === null)
                        ->maxLength(255)
                        ->infoTip(fn (?MetaAdAccount $record): string => $record
                            ? __('Same page as App ID: developers.facebook.com → My Apps → your app → Settings > Basic. Click "Show" next to "App Secret" (it may ask you to re-enter your Facebook password).').' '.__('Never shown again once saved — leave blank to keep the existing value.')
                            : __('Same page as App ID: developers.facebook.com → My Apps → your app → Settings > Basic. Click "Show" next to "App Secret" (it may ask you to re-enter your Facebook password).')),
                    TextInput::make('credentials.access_token')
                        ->label(__('Access Token'))
                        ->password()
                        ->revealable()
                        ->required(fn (?MetaAdAccount $record): bool => $record === null)
                        ->maxLength(2000)
                        ->infoTip(fn (?MetaAdAccount $record): string => __('business.facebook.com/settings → System Users → select/create a System User → "Generate New Token" → pick your app → tick ads_management + ads_read → Generate Token. Copy the full token (usually starts with "EAA..." and is long) — it is shown only once.').' '.($record
                            ? __('A long-lived System User or Page access token with ads permissions. Also assign it access to your Pixel under Business Settings > Data Sources for the Ads > Events Manager page to work. Never shown again once saved — leave blank to keep the existing value.')
                            : __('A long-lived System User or Page access token with ads permissions.'))),
                    TextInput::make('credentials.ad_account_id')
                        ->label(__('Ad Account ID'))
                        ->placeholder(__('act_123456789 or 123456789'))
                        ->required()
                        ->maxLength(64)
                        ->infoTip(__('business.facebook.com/settings → Accounts > Ad Accounts → select the ad account. The ID is shown right under its name (e.g. act_123456789 — with or without the "act_" prefix, both work here).')),
                    TextInput::make('credentials.page_id')
                        ->label(__('Facebook Page ID'))
                        ->placeholder(__('e.g. :example', ['example' => '100064012345678']))
                        ->maxLength(64)
                        ->infoTip(fn (): string => __('business.facebook.com/settings → Accounts > Pages → select the Page. The Page ID is shown under its name. (Or on the Page itself: About → Page Transparency.)').' '.__('Only needed to create new ads (Meta Business Settings > Accounts > Pages). Not required for viewing/syncing/pausing existing campaigns.')),
                ])
                ->columns(['default' => 1, 'md' => 2])
                ->collapsible(),

            Section::make(__('Currency'))
                ->icon('heroicon-o-currency-dollar')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->schema([
                    TextInput::make('currency')
                        ->label(__('Ad Account Currency'))
                        ->placeholder(__('USD'))
                        ->maxLength(8)
                        ->suffix(fn (Get $get): string => MoneyFormatter::symbol((string) ($get('currency') ?: 'USD')))
                        ->infoTip(__('Filled in automatically the first time Test Connection succeeds; you can also set it manually.')),
                    TextInput::make('exchange_rate_to_company_currency')
                        ->label(__('Exchange Rate to Company Currency'))
                        ->numeric()
                        ->minValue(0)
                        ->infoTip(__('Only needed when the ad account currency differs from the company currency.')),
                ])
                ->columns(['default' => 1, 'md' => 2])
                ->collapsible()
                ->collapsed(),

            Section::make(__('AI Marketing Assistant Guardrails'))
                ->icon('heroicon-o-sparkles')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->infoTip(__('Phase D: the AI assistant only ever proposes drafts (never spends on its own — see the Ads > AI Assistant page), but it is switched off entirely for this account until a Max Daily Budget is set here. There is no default spending ceiling.'))
                ->schema([
                    TextInput::make('ai_daily_budget_min')
                        ->label(__('Min Daily Budget'))
                        ->numeric()
                        ->minValue(0)
                        ->infoTip(__('In this account\'s own currency. Leave blank for no floor.')),
                    TextInput::make('ai_daily_budget_max')
                        ->label(__('Max Daily Budget'))
                        ->numeric()
                        ->minValue(1)
                        // Not ->gte('ai_daily_budget_min'): Laravel's gte:field
                        // rule fails outright whenever the compared field is
                        // blank (it can't be treated as "no floor" — see
                        // Illuminate\Validation\Concerns\ValidatesAttributes::
                        // validateGte()), but Min Daily Budget is meant to be
                        // optional. This custom rule only compares when both
                        // are actually filled.
                        ->rule(fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                            $min = $get('ai_daily_budget_min');

                            if (filled($min) && filled($value) && (float) $value < (float) $min) {
                                $fail(__('The Max Daily Budget must be greater than or equal to the Min Daily Budget.'));
                            }
                        })
                        ->infoTip(__('Required for the AI assistant to generate recommendations for this account.')),
                    TextInput::make('ai_max_duration_days')
                        ->label(__('Max Suggested Duration (days)'))
                        ->numeric()
                        ->integer()
                        ->minValue(1)
                        ->maxValue(90)
                        ->default(30)
                        ->infoTip(__('Advisory only — shown to you as guidance, not enforced on Meta (there is no scheduling field yet).')),
                    Toggle::make('ai_weekly_review')
                        ->label(__('Weekly AI review'))
                        ->columnSpanFull()
                        ->infoTip(__('Off by default. Every Sunday morning the AI reads the last 7 days of this account, writes new draft ideas and tells your marketing team. Nothing is launched, changed or spent on Meta. Each review costs a few AI requests, and the ideas need the Max Daily Budget above.')),
                ])
                ->columns(['default' => 1, 'md' => 3])
                ->collapsible()
                ->collapsed(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label(__('Ad account'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (MetaAdAccount $record): string => $record->currency ?: __('No currency set')),

                TextColumn::make('is_active')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Active') : __('Inactive'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),

                TextColumn::make('is_default')
                    ->label(__('Default'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Yes') : __('No'))
                    ->color(fn (bool $state): string => $state ? 'warning' : 'gray'),

                TextColumn::make('last_synced_at')
                    ->label(__('Last sync'))
                    ->dateTime()
                    ->placeholder(__('Never'))
                    ->sortable(),

                TextColumn::make('sync_failure_count')
                    ->label(__('Sync failures'))
                    ->badge()
                    ->formatStateUsing(fn (?int $state): string => BanglaDigits::number($state ?? 0))
                    ->color(fn (?int $state): string => ($state ?? 0) > 0 ? 'danger' : 'success')
                    ->tooltip(fn (MetaAdAccount $record): ?string => $record->last_sync_error)
                    ->toggleable(),

                ViewColumn::make('phone_card')
                    ->view('filament.meta-ad-accounts.list-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->recordActions([
                EditAction::make()->button()->color('primary'),
                ActionGroup::make([
                    Action::make('testConnection')
                        ->label(__('Test Connection'))
                        ->icon(Heroicon::OutlinedSignal)
                        ->action(function (MetaAdAccount $record, MetaMarketingApiClient $client): void {
                            try {
                                $result = $client->verifyCredentials($record);

                                $record->forceFill([
                                    'currency' => $result['currency'] ?? $record->currency,
                                ])->save();

                                Notification::make()
                                    ->title(__('Connection successful'))
                                    ->body(($result['name'] ?? __('Ad account')).' — '.($result['currency'] ?? '?').' — '.__('status').' '.($result['account_status'] ?? '?'))
                                    ->success()
                                    ->send();
                            } catch (Throwable $exception) {
                                Notification::make()
                                    ->title(__('Connection failed'))
                                    ->body($exception instanceof ValidationException
                                        ? collect($exception->errors())->flatten()->implode(' ')
                                        : $exception->getMessage())
                                    ->danger()
                                    ->send();
                            }
                        }),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function canViewAny(): bool
    {
        return SchemaFacade::hasTable('meta_ad_accounts') && (Auth::user()?->hasPermission('marketing.view') ?? false);
    }

    public static function canCreate(): bool
    {
        return SchemaFacade::hasTable('meta_ad_accounts')
            && (app(CompanyContext::class)->hasCompany()
                || (app(CompanyContext::class)->isAllCompanies() && (Auth::user()?->isSuperAdmin() ?? false)))
            && (Auth::user()?->hasPermission('marketing.create') ?? false);
    }

    public static function canEdit(Model $record): bool
    {
        return SchemaFacade::hasTable('meta_ad_accounts') && (Auth::user()?->hasPermission('marketing.update') ?? false);
    }

    public static function canDelete(Model $record): bool
    {
        return SchemaFacade::hasTable('meta_ad_accounts') && (Auth::user()?->hasPermission('marketing.delete') ?? false);
    }

    public static function canDeleteAny(): bool
    {
        return SchemaFacade::hasTable('meta_ad_accounts') && (Auth::user()?->hasPermission('marketing.delete') ?? false);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMetaAdAccounts::route('/'),
            'trash' => TrashedMetaAdAccounts::route('/trash'),
            'create' => CreateMetaAdAccount::route('/create'),
            'edit' => EditMetaAdAccount::route('/{record}/edit'),
        ];
    }
}
