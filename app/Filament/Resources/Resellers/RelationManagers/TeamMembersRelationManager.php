<?php

namespace App\Filament\Resources\Resellers\RelationManagers;

use App\Filament\Resources\Resellers\ResellerResource;
use App\Models\Customer;
use App\Models\ResellerCommission;
use App\Services\ResellerReferralService;
use App\Support\Lang;
use App\Support\MoneyFormatter;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** The resellers this leader brought in. Only to look at: a member's leader is written once and never changed. */
class TeamMembersRelationManager extends RelationManager
{
    protected static string $relationship = 'teamMembers';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Team members');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof Customer
            && $ownerRecord->hasLeaderRate()
            && parent::canViewForRecord($ownerRecord, $pageClass);
    }

    public function table(Table $table): Table
    {
        $delivered = fn (Builder $query): Builder => $query->where('status', ResellerCommission::STATUS_PAYABLE);

        return $table
            ->heading(__('Team members'))
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->withCount(['resellerOrders as delivered_orders_count' => fn (Builder $orders): Builder => $orders->delivered()])
                ->withSum(['memberCommissions as company_part' => $delivered], 'company_amount')
                ->withSum(['memberCommissions as leader_part' => $delivered], 'amount'))
            ->columns([
                TextColumn::make('name')->label(__('Reseller'))->searchable()
                    ->url(fn (Customer $record): string => ResellerResource::getUrl('view', ['record' => $record])),
                TextColumn::make('reseller_status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Lang::map(Customer::RESELLER_STATUSES)[$state] ?? (string) $state)
                    ->color(fn (?string $state): string => match ($state) {
                        'approved' => 'success',
                        'pending' => 'warning',
                        default => 'danger',
                    }),
                TextColumn::make('referred_at')->label(__('Joined'))->date()->sortable(),
                TextColumn::make('referral_source')->label(__('Came by'))->formatStateUsing(fn (?string $state): string => self::source($state)),
                TextColumn::make('delivered_orders_count')->label(__('Delivered orders'))->numeric()->sortable(),
                TextColumn::make('purchases')
                    ->label(__('Purchases'))
                    ->state(fn (Customer $record): string => MoneyFormatter::screenCurrency((float) $record->company_part + (float) $record->leader_part)),
                TextColumn::make('leader_part')
                    ->label(__('Leader\'s share'))
                    ->state(fn (Customer $record): string => MoneyFormatter::screenCurrency((float) $record->leader_part)),
                ViewColumn::make('phone_card')
                    ->view('filament.resellers.relation-team-member-card')
                    ->hiddenFrom('md')
                    ->label('')
                    ->extraAttributes(['class' => 'zz-reseller-rel-card-cell']),
            ])
            ->defaultSort('referred_at', 'desc')
            ->emptyStateHeading(__('Nobody has joined this team yet'));
    }

    public static function source(?string $source): string
    {
        return $source === ResellerReferralService::SOURCE_CODE ? __('Code') : __('Link');
    }
}
