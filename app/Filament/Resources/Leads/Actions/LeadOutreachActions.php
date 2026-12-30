<?php

namespace App\Filament\Resources\Leads\Actions;

use App\Filament\Resources\Leads\LeadResource;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Services\Crm\LeadOutreachService;
use App\Support\Lang;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * Outreach on a lead (Noor Solar move, step 1b): log a call / WhatsApp / e-mail / visit with its outcome, and set or
 * clear the follow-up date. Used on the lead's page and in the Leads list; shown to whoever may change the lead
 * (CRM manage). The rules are in LeadOutreachService.
 */
class LeadOutreachActions
{
    public static function logContact(): Action
    {
        return Action::make('logContact')
            ->label(__('Log contact'))
            ->icon(Heroicon::OutlinedPhoneArrowUpRight)
            ->color('primary')
            ->visible(fn (Lead $record): bool => LeadResource::canEdit($record))
            ->schema([
                ToggleButtons::make('channel')
                    ->label(__('How'))
                    ->options(collect(LeadActivity::CHANNELS)->mapWithKeys(fn (string $channel): array => [$channel => __(LeadActivity::TYPES[$channel])])->all())
                    ->default('call')
                    ->inline()
                    ->required(),
                ToggleButtons::make('outcome')
                    ->label(__('Did you reach them?'))
                    ->options(Lang::map(LeadActivity::OUTCOMES))
                    ->colors([LeadActivity::OUTCOME_REACHED => 'success', LeadActivity::OUTCOME_NO_ANSWER => 'warning'])
                    ->infoTip(__('Reached: you spoke to the buyer, a new lead becomes Contacted and the unanswered attempts start again from 0. No answer: one more unanswered attempt is counted.'))
                    ->inline()
                    ->required(),
                Textarea::make('note')
                    ->label(__('Note'))
                    ->rows(2)
                    ->maxLength(500),
                DateTimePicker::make('follow_up_at')
                    ->label(__('Follow up on'))
                    ->seconds(false)
                    ->infoTip(__('Optional. The assigned staff member is reminded at this time; a lead with nobody assigned is given to you.')),
            ])
            ->action(function (Lead $record, array $data): void {
                app(LeadOutreachService::class)->record(
                    $record,
                    (string) $data['channel'],
                    (string) $data['outcome'],
                    $data['note'] ?? null,
                    filled($data['follow_up_at'] ?? null) ? Carbon::parse($data['follow_up_at']) : null,
                    Auth::user(),
                );

                Notification::make()->title(__('Contact logged'))->success()->send();
            });
    }

    public static function setFollowUp(): Action
    {
        return Action::make('setFollowUp')
            ->label(__('Set follow-up'))
            ->icon(Heroicon::OutlinedCalendarDays)
            ->color('gray')
            ->visible(fn (Lead $record): bool => LeadResource::canEdit($record))
            ->modalSubmitActionLabel(__('Save changes'))
            ->fillForm(fn (Lead $record): array => ['follow_up_at' => $record->next_follow_up_at])
            ->schema([
                DateTimePicker::make('follow_up_at')
                    ->label(__('Follow up on'))
                    ->seconds(false)
                    ->required()
                    ->infoTip(__('The assigned staff member is reminded at this time; a lead with nobody assigned is given to you.')),
            ])
            ->action(function (Lead $record, array $data): void {
                app(LeadOutreachService::class)->setFollowUp($record, Carbon::parse($data['follow_up_at']), Auth::user());

                Notification::make()->title(__('Follow-up set'))->success()->send();
            });
    }

    public static function clearFollowUp(): Action
    {
        return Action::make('clearFollowUp')
            ->label(__('Clear follow-up'))
            ->icon(Heroicon::OutlinedXMark)
            ->color('gray')
            ->visible(fn (Lead $record): bool => $record->next_follow_up_at !== null && LeadResource::canEdit($record))
            ->requiresConfirmation()
            ->action(function (Lead $record): void {
                app(LeadOutreachService::class)->setFollowUp($record, null, Auth::user());

                Notification::make()->title(__('Follow-up cleared'))->success()->send();
            });
    }
}
