<?php

namespace App\Filament\Resources\InvestmentProjects;

use App\Filament\Clusters\Investments;
use App\Filament\Concerns\TrashFollowsDelete;
use App\Filament\Forms\Components\FundSourceSelect;
use App\Filament\Resources\InvestmentProjects\Pages\CreateInvestmentProject;
use App\Filament\Resources\InvestmentProjects\Pages\EditInvestmentProject;
use App\Filament\Resources\InvestmentProjects\Pages\ListInvestmentProjects;
use App\Filament\Resources\InvestmentProjects\Pages\TrashedInvestmentProjects;
use App\Filament\Resources\InvestmentProjects\Pages\ViewInvestmentProject;
use App\Filament\Resources\InvestmentProjects\RelationManagers\CostItemsRelationManager;
use App\Filament\Resources\InvestmentProjects\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\InvestmentProjects\RelationManagers\InvestmentsRelationManager;
use App\Filament\Resources\InvestmentProjects\RelationManagers\LinkedPurchasesRelationManager;
use App\Filament\Resources\InvestmentProjects\RelationManagers\MilestonesRelationManager;
use App\Filament\Resources\InvestorGroups\InvestorGroupResource;
use App\Models\InvestmentProject;
use App\Models\InvestorGroup;
use App\Support\GuardedDelete;
use App\Support\MoneyFormatter;
use BackedEnum;
use Closure;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use App\Support\Lang;

class InvestmentProjectResource extends Resource
{
    use TrashFollowsDelete;

    protected static ?string $model = InvestmentProject::class;

    protected static ?string $cluster = Investments::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBriefcase;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Project Details'))->schema([
                TextInput::make('project_code')
                    ->infoTip(__('A unique reference number for every investment project. It is created automatically when you save, by company and year; you do not need to type or change it.'))
                    ->disabled()->dehydrated(false)->placeholder(__('Generated on save')),
                TextInput::make('name')
                    ->infoTip(__('Give the project a short name that makes it easy to recognise. Example: “Shearing Machine Import 2026”. This name shows in the list, in settlements and in the investor history.'))
                    ->required()->maxLength(255),
                TextInput::make('deal_reference')
                    ->infoTip(__('Write the name or reference of the specific machine, shipment or business deal the money is being raised for. Example: “Shearing Machine (Taiwan Made)”.'))
                    ->maxLength(255),
                Select::make('purchase_id')
                    ->infoTip(__('Choose the existing Purchase record made with this investment\'s money. This makes it easy to trace the purchase invoice, costing and project expenses. Leave empty if the Purchase has not been created yet.'))
                    ->relationship('purchase', 'purchase_number')->searchable()->preload(),
                Select::make('duration_type')
                    ->infoTip(__('Choose the expected trade cycle of the deal. With 2, 6 or 12 months the number of days is set automatically; for any other term choose Custom days.'))
                    ->options(Lang::map(InvestmentProject::DURATIONS))->default('custom_days')->required()->live(),
                TextInput::make('trade_cycle_days')
                    ->infoTip(__('For a Custom duration, enter the total days from the start of the project to the expected settlement. This number is used to work out the annualized return report; the actual profit payout does not change.'))
                    ->numeric()->minValue(1)->required(fn (Get $get): bool => $get('duration_type') === 'custom_days')->visible(fn (Get $get): bool => $get('duration_type') === 'custom_days'),
                DatePicker::make('start_date')
                    ->infoTip(__('The date from which the project\'s trade cycle and investment period officially start.'))
                    ->default(now())->required(),
                DatePicker::make('end_date')
                    ->infoTip(__('The expected date on which the project or trade cycle ends. Leave empty if you are not sure; it cannot be before the Start Date.'))
                    ->afterOrEqual('start_date'),
                DatePicker::make('investment_opens_at')
                    ->label(__('Investment Window Opens'))
                    ->infoTip(__('The date from which investors can start putting money into this project. Optional — if left empty there is no window restriction.')),
                DatePicker::make('investment_closes_at')
                    ->label(__('Investment Window Closes'))
                    ->infoTip(__('After this date, adding a new investment needs a special permission (Override) and a reason. Optional — if left empty there is no window restriction.'))
                    ->afterOrEqual('investment_opens_at'),
                TextInput::make('target_amount')
                    ->infoTip(__('Enter the total amount you aim to raise from investors for this project. It shows the funding progress; it is not used directly in the settlement profit calculation.'))
                    ->numeric()->prefix('৳')->minValue(0),
                TextInput::make('company_contribution_amount')
                    ->infoTip(__('The amount the company filled in itself when investors gave less than the target. This part also earns profit at the investor-pool rate, which is added to the company\'s net. Keep 0 if there is no gap.'))
                    ->numeric()->prefix('৳')->minValue(0)->default(0)->required()->live(debounce: 500),
                TextInput::make('company_contribution_note')
                    ->infoTip(__('A short note on why the company filled the gap (optional).'))
                    ->maxLength(255)
                    ->visible(fn (Get $get): bool => (float) $get('company_contribution_amount') > 0),
                FundSourceSelect::make('receiving_fund_source_id')
                    ->label(__('Receiving Fund Source'))
                    ->infoTip(__('Optional. If chosen, every new investment from investors is booked to this fund source as a pending capital investment voucher — someone verifies or approves it in the existing Voucher workflow. If left empty, no voucher is created.')),
                FundSourceSelect::make('payout_fund_source_id')
                    ->label(__('Payout Fund Source'))
                    ->infoTip(__('Optional. If chosen, marking an investor or channel-partner payout as "Mark as Paid" creates a pending investor payout voucher from this fund source.')),
                Select::make('status')
                    ->infoTip(__('Open = taking investment; Running = the deal is on; Closed = the figures are ready and the project can be settled. The Settled status cannot be set by hand — it is set automatically when the Calculate & Settle action succeeds.'))
                    ->options(fn (?InvestmentProject $record): array => $record?->status === 'settled' ? ['settled' => __('Settled')] : \App\Support\Lang::map(array_diff_key(InvestmentProject::STATUSES, ['settled' => true])))->default('open')->required(),
                Textarea::make('description')
                    ->infoTip(__('Write the purpose of the deal, the goods, the expected sales plan, any direct cost told to investors in advance and other important terms. It stays as a transparency and audit reference.'))
                    ->rows(3)->columnSpanFull(),
            ])->columns(2),
            Section::make(__('Profit Split (%)'))
                ->infoTip(__('The three shares must total exactly 100%. Defaults are 40% investor, 10% channel partner, and 50% company.'))
                ->schema([
                    TextInput::make('investor_share_percent')
                        ->infoTip(__('The percentage of the Net Profit left after direct project costs that goes to the investor pool. Each investor gets profit from this pool in proportion to their investment. The current default is 40%.'))
                        ->numeric()->default(40)->minValue(0)->maxValue(100)->suffix('%')->required()
                        ->live(debounce: 500),
                    TextInput::make('channel_partner_share_percent')
                        ->infoTip(__('The percentage of Net Profit that the eligible channel partner receives. In the current version one partner per project is supported; the matching unallocated share of a direct investor is added to Company Net. Default 10%.'))
                        ->numeric()->default(10)->minValue(0)->maxValue(100)->suffix('%')->required()
                        ->live(debounce: 500),
                    TextInput::make('company_share_percent')
                        ->infoTip(__('The company\'s contractual share of Net Profit. The unallocated channel share of investments that came without a channel partner may be added to it. The current default is 50%.'))
                        ->numeric()->default(50)->minValue(0)->maxValue(100)->suffix('%')->required()
                        ->live(debounce: 500)
                        ->rule(fn (Get $get): Closure => static::profitSplitValidationRule($get)),
                    Callout::make(fn (Get $get): string => static::hasValidProfitSplit($get)
                        ? __('Profit split is valid')
                        : __('Profit split needs correction'))
                        ->description(fn (Get $get): string => __('Current total: :total%. Investor, channel partner, and company shares must total exactly 100.00%.', ['total' => \App\Support\BanglaDigits::localize(MoneyFormatter::screenNumber(static::profitSplitTotal($get)))]))
                        ->status(fn (Get $get): string => static::hasValidProfitSplit($get) ? 'success' : 'danger')
                        ->columnSpanFull(),
                ])->columns(3),
        ]);
    }

    private static function profitSplitValidationRule(Get $get): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($get): void {
            if (! static::hasValidProfitSplit($get)) {
                $fail('Investor, channel partner, and company shares must total exactly 100.00%.');
            }
        };
    }

    private static function hasValidProfitSplit(Get $get): bool
    {
        return abs(static::profitSplitTotal($get) - 100) <= 0.001;
    }

    private static function profitSplitTotal(Get $get): float
    {
        return (float) ($get('investor_share_percent') ?? 0)
            + (float) ($get('channel_partner_share_percent') ?? 0)
            + (float) ($get('company_share_percent') ?? 0);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Project Summary'))->schema([
                TextEntry::make('project_code'),
                TextEntry::make('name'),
                TextEntry::make('group.name')
                    ->label(__('Group'))
                    ->formatStateUsing(fn (InvestmentProject $record): string => $record->group->name.' · P'.$record->sequence_in_group)
                    ->url(fn (InvestmentProject $record): ?string => $record->group_id ? InvestorGroupResource::getUrl('view', ['record' => $record->group_id]) : null)
                    ->visible(fn (InvestmentProject $record): bool => $record->isGrouped()),
                TextEntry::make('deal_reference')->placeholder('-'),
                TextEntry::make('status')->badge(),
                TextEntry::make('investment_window')
                    ->label(__('Investment Window'))
                    ->state(fn (InvestmentProject $record): ?string => $record->investmentWindowLabel())
                    ->badge()
                    ->color(fn (InvestmentProject $record): string => $record->isWithinInvestmentWindow() ? 'success' : 'danger')
                    ->visible(fn (InvestmentProject $record): bool => filled($record->investmentWindowLabel())),
                TextEntry::make('start_date')->date(),
                TextEntry::make('end_date')->date()->placeholder('-'),
                TextEntry::make('target_amount')->moneyWithoutTrailingZeroes('BDT')->placeholder('-'),
                TextEntry::make('total_invested')->state(fn (InvestmentProject $record): float => $record->totalInvested())->moneyWithoutTrailingZeroes('BDT'),
                TextEntry::make('company_contribution_amount')
                    ->label(__('Company Contribution'))
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->placeholder('-')
                    // info-tip:keep (record data: the contribution note)
                    ->hint(fn (InvestmentProject $record): ?string => $record->company_contribution_note),
                TextEntry::make('capital_base')
                    ->label(__('Total Capital Base'))
                    ->state(fn (InvestmentProject $record): float => $record->totalCapitalBase())
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->infoTip(__('Investor + company contribution — the profit pool and the rate per lac in the settlement are worked out on this.')),
                TextEntry::make('capital_gap')
                    ->label(__('Capital base vs landed cost'))
                    ->state(fn (InvestmentProject $record): ?string => $record->capitalBaseGap() === null ? null : ViewInvestmentProject::capitalGapMessage($record))
                    ->color('warning')
                    ->columnSpanFull()
                    ->visible(fn (InvestmentProject $record): bool => $record->capitalBaseGap() !== null && $record->status !== 'settled'),
                TextEntry::make('receivingFundSource.name')->label(__('Receiving Fund Source'))->placeholder(__('Not configured — no voucher created')),
                TextEntry::make('payoutFundSource.name')->label(__('Payout Fund Source'))->placeholder(__('Not configured — no voucher created')),
                TextEntry::make('funding_progress')
                    ->label(__('Funding Progress'))
                    ->state(fn (InvestmentProject $record): ?float => static::fundingProgress($record))
                    ->suffix('%')
                    ->badge()
                    ->color(fn (?float $state): string => static::fundingProgressColor($state))
                    ->placeholder(__('No target')),
                TextEntry::make('profit_split')->state(fn (InvestmentProject $record): string => "{$record->investor_share_percent}% / {$record->channel_partner_share_percent}% / {$record->company_share_percent}%")->label(__('Investor / Channel / Company')),
                TextEntry::make('description')->columnSpanFull()->placeholder('-'),
            ])->columns(2),
            Section::make(__('Direct Cost Summary'))->schema([
                TextEntry::make('total_landed_cost')
                    ->label(__('Total Landed Cost'))
                    ->state(fn (InvestmentProject $record): float => $record->totalLandedCost())
                    ->moneyWithoutTrailingZeroes('BDT'),
                TextEntry::make('total_local_expense')
                    ->label(__('Total Local Expense'))
                    ->state(fn (InvestmentProject $record): float => $record->totalLocalExpense())
                    ->moneyWithoutTrailingZeroes('BDT'),
                TextEntry::make('total_direct_cost')
                    ->label(__('Total Direct Cost'))
                    ->state(fn (InvestmentProject $record): float => $record->totalCostItems())
                    ->moneyWithoutTrailingZeroes('BDT'),
            ])->columns(3),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->withSum('investments', 'amount'))->columns([
            TextColumn::make('project_code')->searchable()->sortable(),
            TextColumn::make('name')->searchable()->sortable(),
            TextColumn::make('group.group_code')->label(__('Group'))->placeholder('-')->sortable()->toggleable(),
            TextColumn::make('deal_reference')->limit(30)->placeholder('-'),
            TextColumn::make('investments_sum_amount')->label(__('Invested'))->moneyWithoutTrailingZeroes('BDT')->sortable(),
            TextColumn::make('target_amount')->moneyWithoutTrailingZeroes('BDT')->placeholder('-'),
            TextColumn::make('funding_progress')
                ->label(__('Funding'))
                ->state(fn (InvestmentProject $record): ?float => static::fundingProgress($record))
                ->suffix('%')
                ->badge()
                ->color(fn (?float $state): string => static::fundingProgressColor($state))
                ->icon(Heroicon::OutlinedChartBar)
                ->description(fn (InvestmentProject $record): ?string => (float) $record->target_amount > 0
                    ? MoneyFormatter::screenCurrency((float) ($record->investments_sum_amount ?? 0)).' of '.MoneyFormatter::screenCurrency((float) $record->target_amount)
                    : null)
                ->placeholder(__('No target')),
            TextColumn::make('status')->badge()->sortable(),
            TextColumn::make('investment_window')
                ->label(__('Window'))
                ->state(fn (InvestmentProject $record): ?string => $record->investmentWindowLabel())
                ->badge()
                ->color(fn (InvestmentProject $record): string => $record->isWithinInvestmentWindow() ? 'success' : 'danger')
                ->placeholder('-'),
        ])->filters([
            SelectFilter::make('group_id')
                ->label(__('Group'))
                ->options(fn (): array => InvestorGroup::query()->orderBy('id')->pluck('name', 'id')->all()),
        ])->recordActions([ViewAction::make(), EditAction::make()])->toolbarActions([BulkActionGroup::make([GuardedDelete::bulkAction()])]);
    }

    private static function fundingProgress(InvestmentProject $record): ?float
    {
        $target = (float) $record->target_amount;

        if ($target <= 0) {
            return null;
        }

        $invested = array_key_exists('investments_sum_amount', $record->getAttributes())
            ? (float) ($record->investments_sum_amount ?? 0)
            : $record->totalInvested();

        return round(($invested / $target) * 100, 1);
    }

    private static function fundingProgressColor(?float $progress): string
    {
        return match (true) {
            $progress === null => 'gray',
            $progress >= 100 => 'success',
            $progress >= 75 => 'warning',
            default => 'primary',
        };
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->hasPermission('investments.manage') ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return $record instanceof InvestmentProject && $record->status !== 'settled' && (auth()->user()?->hasPermission('investments.manage') ?? false);
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof InvestmentProject && ! $record->investments()->exists() && (auth()->user()?->hasPermission('investments.manage') ?? false);
    }

    public static function canDeleteAny(): bool
    {
        return auth()->user()?->hasPermission('investments.manage') ?? false;
    }

    public static function getRelations(): array
    {
        return [InvestmentsRelationManager::class, CostItemsRelationManager::class, LinkedPurchasesRelationManager::class, MilestonesRelationManager::class, DocumentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInvestmentProjects::route('/'),
            'create' => CreateInvestmentProject::route('/create'),
            'trash' => TrashedInvestmentProjects::route('/trash'),
            'view' => ViewInvestmentProject::route('/{record}'),
            'edit' => EditInvestmentProject::route('/{record}/edit'),
        ];
    }
}
