<?php

namespace App\Filament\Resources\Resellers\Schemas;

use App\Models\Customer;
use App\Models\ResellerLevel;
use App\Services\CompanyContext;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;
use App\Support\Lang;
use App\Support\StorxStoreAddress;
use Closure;

class ResellerForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Grid::make(['default' => 1, 'lg' => 2])
                    ->columnSpanFull()
                    ->schema([
                        Group::make([
                            Section::make(__('Applicant'))
                                ->icon('heroicon-o-user')
                                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                                ->schema([
                                    TextInput::make('name')
                                        ->label(__('Name'))
                                        ->required()
                                        ->maxLength(255),
                                    TextInput::make('phone')
                                        ->label(__('Phone'))
                                        ->required()
                                        ->maxLength(40),
                                    TextInput::make('email')
                                        ->label(__('Email'))
                                        ->email()
                                        ->maxLength(255),
                                    Toggle::make('is_active')
                                        ->label(__('Active'))
                                        ->default(true),
                                ])
                                ->columns(2),
                        ])
                            ->columnSpan(['default' => 1, 'lg' => 1])
                            ->extraAttributes(['class' => 'zz-pe-main']),

                        Group::make([
                            Section::make(__('Reseller'))
                                ->icon('heroicon-o-building-storefront')
                                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                                ->schema([
                                    Select::make('reseller_status')
                                        ->label(__('Status'))
                                        ->options(Lang::map(Customer::RESELLER_STATUSES))
                                        ->required()
                                        ->native(false)
                                        ->live(),
                                    TextInput::make('business_name')
                                        ->label(__('Business / shop name'))
                                        ->maxLength(255),
                                    Select::make('reseller_level_id')
                                        ->label(__('Reseller level'))
                                        ->infoTip(__('Set by hand. The reseller sees the level name, and its return charge and minimum withdrawal apply when the level sets them.'))
                                        ->options(fn (?Customer $record): array => ResellerLevel::withoutGlobalScopes()
                                            ->withoutTrashed()
                                            ->where('company_id', $record?->company_id ?? app(CompanyContext::class)->id())
                                            ->orderBy('sort_order')
                                            ->orderBy('name')
                                            ->pluck('name', 'id')
                                            ->all())
                                        ->placeholder(__('No level'))
                                        ->native(false),
                                    TextInput::make('reseller_slug')
                                        ->label(__('Store URL slug'))
                                        ->infoTip(__('The public store is reachable at {your-domain}/store/{slug}. Unique per company. Leave blank to auto-generate on approval.'))
                                        ->maxLength(255)
                                        ->rule('alpha_dash')
                                        ->unique(
                                            ignoreRecord: true,
                                            modifyRuleUsing: function (Unique $rule, ?Customer $record): Unique {
                                                $companyId = $record?->company_id ?? app(CompanyContext::class)->company()?->id;

                                                return $rule->where('company_id', $companyId);
                                            },
                                        ),
                                    TextInput::make('reseller_store_name')
                                        ->label(__('Store name'))
                                        ->visible(fn (?Customer $record): bool => filled($record?->storx_label))
                                        ->required()
                                        ->maxLength(60),
                                    TextInput::make('storx_label')
                                        ->label(__('StorX address'))
                                        ->visible(fn (?Customer $record): bool => filled($record?->storx_label))
                                        ->suffix('.'.StorxStoreAddress::domain())
                                        ->infoTip(__('The reseller chose the store name and address once and cannot change them. Change the address only to correct a mistake: links to the address before lead to the new one (only the one before).'))
                                        ->required()
                                        ->rule(fn (?Customer $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                                            if ($problem = StorxStoreAddress::problem((string) $value, $record)) {
                                                $fail(StorxStoreAddress::message($problem));
                                            }
                                        }),
                                    Textarea::make('reseller_note')
                                        ->label(__('Application note'))
                                        ->rows(3)
                                        ->columnSpanFull(),
                                    Textarea::make('reseller_rejection_reason')
                                        ->label(__('Rejection reason'))
                                        ->infoTip(__('The applicant reads this after signing in to the portal. Leave it empty to show no reason.'))
                                        ->rows(2)
                                        ->maxLength(500)
                                        ->visible(fn (Get $get): bool => $get('reseller_status') === 'rejected')
                                        ->columnSpanFull(),
                                ])
                                ->columns(2),
                        ])
                            ->columnSpan(['default' => 1, 'lg' => 1])
                            ->extraAttributes(['class' => 'zz-pe-side']),
                    ]),
            ]);
    }
}
