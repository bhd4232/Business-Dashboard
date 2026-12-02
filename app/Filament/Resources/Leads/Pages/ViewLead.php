<?php

namespace App\Filament\Resources\Leads\Pages;

use App\Filament\Resources\Leads\LeadResource;
use App\Models\Lead;
use App\Services\Crm\LeadContactService;
use App\Services\Crm\LeadConversionService;
use App\Support\Lang;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;

class ViewLead extends ViewRecord
{
    protected static string $resource = LeadResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->button()->color('primary'),
            Action::make('recordContact')
                ->label(__('Record contact'))
                ->icon(Heroicon::OutlinedPhone)
                ->color('gray')
                ->visible(fn (Lead $record): bool => ! in_array($record->status, ['won', 'lost'], true) && LeadResource::canEdit($record))
                ->modalHeading(__('Record a contact attempt'))
                ->modalSubmitActionLabel(__('Save'))
                ->schema([
                    Select::make('outcome')
                        ->label(__('Result'))
                        ->options(Lang::map(LeadContactService::OUTCOMES))
                        ->default(LeadContactService::OUTCOME_REACHED)
                        ->required()
                        ->native(false)
                        ->infoTip(__('Reached: you spoke to the person. The lead moves from New to Contacted and the count of tries with no answer starts again. No answer: that count goes up by one and nothing else changes.')),
                    Select::make('channel')
                        ->label(__('How'))
                        ->options(Lang::map(LeadContactService::CHANNEL_LABELS))
                        ->default('call')
                        ->required()
                        ->native(false),
                    Textarea::make('note')
                        ->label(__('Note'))
                        ->rows(3)
                        ->maxLength(500),
                    DateTimePicker::make('follow_up_at')
                        ->label(__('Follow up again at'))
                        ->seconds(false)
                        ->infoTip(__('Leave it empty to keep the follow-up date as it is. A new date makes the follow-up reminder fire again.')),
                ])
                ->action(function (array $data, Lead $record): void {
                    app(LeadContactService::class)->record(
                        $record,
                        (string) $data['outcome'],
                        (string) ($data['channel'] ?? 'call'),
                        $data['note'] ?? null,
                        filled($data['follow_up_at'] ?? null) ? Carbon::parse($data['follow_up_at']) : null,
                        auth()->user(),
                    );

                    Notification::make()->title(__('Contact recorded'))->success()->send();
                    $this->refreshFormData(['status', 'last_contacted_at', 'last_contacted_by', 'contact_attempts', 'next_follow_up_at']);
                }),
            Action::make('convertToCustomer')
                ->label(__('Convert to Customer'))
                ->icon(Heroicon::OutlinedUserPlus)
                ->color('success')
                ->visible(fn (Lead $record): bool => ! $record->converted_customer_id)
                ->requiresConfirmation()
                ->action(function (Lead $record): void {
                    $customer = app(LeadConversionService::class)->convertToCustomer($record);
                    Notification::make()
                        ->title(__('Lead converted to customer: :name', ['name' => $customer->name]))
                        ->success()
                        ->send();
                    $this->refreshFormData(['converted_customer_id']);
                }),
        ];
    }
}
