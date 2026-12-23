<?php

namespace App\Filament\Resources\Resellers\Actions;

use App\Models\Customer;
use App\Services\ResellerTeamService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/**
 * Stopping a team leader and taking them back (21_RESELLER_TEAM_REFERRAL_PLAN.md §7). There is no action to give a
 * reseller a leader or to move them to another one: that is written once, with their application.
 */
class TeamLeaderActions
{
    public static function block(): Action
    {
        return Action::make('blockLeader')
            ->label(__('Block team leader'))
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->visible(fn (Customer $record): bool => $record->team_leader_status === Customer::LEADER_APPROVED && self::allowed())
            ->requiresConfirmation()
            ->modalDescription(__('Their link stops working and their team share is put on hold until you decide. Their own orders and profit, and what their team members pay, do not change.'))
            ->modalSubmitActionLabel(__('Block'))
            ->schema([self::reason(__('The leader reads this in their portal.'))])
            ->action(function (Customer $record, array $data): void {
                abort_unless(self::allowed(), 403);
                app(ResellerTeamService::class)->block($record, $data['reason']);
                Notification::make()->success()->title(__('The team leader is blocked. Their team share is on hold.'))->send();
            });
    }

    public static function unblock(): Action
    {
        return Action::make('unblockLeader')
            ->label(__('Unblock team leader'))
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->visible(fn (Customer $record): bool => $record->isBlockedLeader() && self::allowed())
            ->requiresConfirmation()
            ->modalDescription(__('They are a team leader again with the same link, and everything still on hold is theirs. What was already decided stays as it is.'))
            ->modalSubmitActionLabel(__('Unblock'))
            ->schema([self::reason(__('Kept in the audit log.'))])
            ->action(function (Customer $record, array $data): void {
                abort_unless(self::allowed(), 403);
                app(ResellerTeamService::class)->unblock($record, $data['reason']);
                Notification::make()->success()->title(__('They are a team leader again.'))->send();
            });
    }

    public static function reason(string $tip): Textarea
    {
        return Textarea::make('reason')
            ->label(__('Reason'))
            ->infoTip($tip)
            ->required()
            ->rows(2)
            ->maxLength(500);
    }

    public static function allowed(): bool
    {
        return Auth::user()?->canPerformModelAbility('update', Customer::class) ?? false;
    }
}
