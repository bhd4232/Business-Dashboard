<?php

namespace App\Filament\Resources\Resellers\Support;

use App\Filament\Resources\Resellers\RelationManagers\TeamMembersRelationManager;
use App\Filament\Resources\Resellers\ResellerResource;
use App\Models\Customer;
use App\Services\ResellerTeamOverviewService;
use App\Services\ResellerTeamReviewService;
use App\Services\ResellerTeamService;
use App\Support\LocalTime;
use App\Support\MoneyFormatter;

/** A reseller's place in the team program for the Resellers view page: their leader, or their own team. Only to look at. */
class ResellerTeamViewData
{
    /** Nothing to show while the program is off and this reseller never had to do with it. */
    public static function shown(Customer $reseller): bool
    {
        return ResellerTeamService::enabledFor($reseller) || $reseller->hasLeaderRate() || $reseller->referred_by_customer_id !== null;
    }

    /** @return array<string, mixed> */
    public static function for(Customer $reseller): array
    {
        $referrer = $reseller->referrer;
        $leads = $reseller->hasLeaderRate();

        return [
            'referrer' => $referrer?->name,
            'referrerUrl' => $referrer && ! $referrer->trashed() ? ResellerResource::getUrl('view', ['record' => $referrer]) : null,
            'joined' => $referrer ? LocalTime::date($reseller->referred_at).' · '.TeamMembersRelationManager::source($reseller->referral_source) : null,
            'leads' => $leads,
            'blocked' => $reseller->isBlockedLeader(),
            'since' => LocalTime::date($reseller->team_leader_approved_at),
            'blockedAt' => LocalTime::date($reseller->team_leader_blocked_at),
            'reason' => $reseller->team_leader_block_reason,
            'code' => $reseller->referral_code,
            'figures' => $leads ? self::figures($reseller) : [],
            'signs' => app(ResellerTeamReviewService::class)->described($reseller),
        ];
    }

    /** @return array<string, string|int> */
    protected static function figures(Customer $leader): array
    {
        $figures = app(ResellerTeamOverviewService::class)->figures($leader);

        return [
            'members' => $figures['members'],
            'active' => $figures['active'],
            'pending' => MoneyFormatter::screenCurrency($figures['pending']),
            'earned' => MoneyFormatter::screenCurrency($figures['earned']),
            'held' => MoneyFormatter::screenCurrency($figures['held']),
        ];
    }
}
