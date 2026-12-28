<?php

namespace App\Filament\Resources\ResellerTeamCommissions;

use App\Filament\Clusters\Resellers;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Resellers\ResellerResource;
use App\Filament\Resources\ResellerTeamCommissions\Pages\ListResellerTeamCommissions;
use App\Models\Customer;
use App\Models\ResellerCommission;
use App\Models\ResellerTeamCommission;
use App\Services\ResellerTeamService;
use App\Support\Lang;
use App\Support\MoneyFormatter;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * Read-only ledger of the team leaders' shares, one row per order of a team member. ResellerTeamService writes the rows
 * from the orders; a share on hold is decided on the leader's own page (Resellers → the leader → Team).
 */
class ResellerTeamCommissionResource extends Resource
{
    protected static ?string $model = ResellerTeamCommission::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $cluster = Resellers::class;

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'reseller-team-commissions';

    public static function getNavigationLabel(): string
    {
        return __('Team commissions');
    }

    public static function getModelLabel(): string
    {
        return __('Team commission');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Team commissions');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return parent::shouldRegisterNavigation() && ResellerTeamService::usedHere();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['order', 'leader', 'member']))
            ->columns([
                TextColumn::make('order.order_number')
                    ->label(__('Order'))
                    ->url(fn (ResellerTeamCommission $record): ?string => $record->order ? OrderResource::getUrl('view', ['record' => $record->order]) : null)
                    ->searchable(),
                TextColumn::make('leader.name')
                    ->label(__('Team leader'))
                    ->url(fn (ResellerTeamCommission $record): ?string => self::resellerUrl($record->leader))
                    ->searchable(),
                TextColumn::make('member.name')
                    ->label(__('Team member'))
                    ->placeholder(__('Deleted'))
                    ->url(fn (ResellerTeamCommission $record): ?string => self::resellerUrl($record->member))
                    ->searchable(),
                self::money('member_paid', __('Member paid'))
                    ->state(fn (ResellerTeamCommission $record): float => (float) $record->company_amount + (float) $record->amount)
                    ->toggleable(),
                self::money('company_amount', __('Company gets'))->toggleable()->summarize(self::total(__('Company gets'))),
                self::money('amount', __('Leader\'s share'))->sortable()->summarize(self::total(__('Leader\'s share'))),
                self::money('held_amount', __('On hold'))->toggleable()->summarize(self::total(__('On hold'))),
                TextColumn::make('state')
                    ->label(__('Status'))
                    ->badge()
                    ->state(fn (ResellerTeamCommission $record): string => $record->stateLabel())
                    ->color(fn (ResellerTeamCommission $record): string => ResellerTeamCommission::stateColor($record->state())),
                TextColumn::make('payable_at')->label(__('Payable since'))->dateTime()->placeholder('-')->sortable(),
                TextColumn::make('created_at')->label(__('Created'))->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
                ViewColumn::make('phone_card')
                    ->view('filament.reseller-team-commissions.list-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->filters([
                SelectFilter::make('state')
                    ->label(__('Status'))
                    ->options(fn (): array => Lang::map(ResellerTeamCommission::STATES))
                    ->query(fn (Builder $query, array $data): Builder => $query->inState($data['value'] ?? null)),
                SelectFilter::make('leader_id')
                    ->label(__('Team leader'))
                    ->options(fn (): array => Customer::withTrashed()->whereIn('team_leader_status', [Customer::LEADER_APPROVED, Customer::LEADER_BLOCKED])->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable(),
                Filter::make('period')
                    ->schema([
                        DatePicker::make('from')->label(__('From')),
                        DatePicker::make('until')->label(__('Until')),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('created_at', '<=', $date))),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function resellerUrl(?Customer $reseller): ?string
    {
        return $reseller && ! $reseller->trashed() ? ResellerResource::getUrl('view', ['record' => $reseller]) : null;
    }

    protected static function money(string $name, string $label): TextColumn
    {
        return TextColumn::make($name)->label($label)->formatStateUsing(fn ($state): string => MoneyFormatter::screenCurrency((float) $state));
    }

    /** The total of the rows shown by the filters; a cancelled order pays nothing, so it is left out. */
    protected static function total(string $label): Sum
    {
        // Named after its column: on a phone the totals stand below the cards without the column headings.
        return Sum::make('sum')
            ->label($label)
            ->query(fn ($query) => $query->where('status', '!=', ResellerCommission::STATUS_CANCELLED))
            ->formatStateUsing(fn ($state): string => MoneyFormatter::screenCurrency((float) $state));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListResellerTeamCommissions::route('/'),
        ];
    }

    public static function canViewAny(): bool
    {
        return (Auth::user()?->canPerformModelAbility('viewAny', ResellerTeamCommission::class) ?? false)
            && ResellerResource::resellerModuleEnabledForCurrentContext();
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
