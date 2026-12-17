<?php

namespace App\Filament\Resources\Leads\Pages;

use App\Filament\Resources\Leads\Actions\LeadOutreachActions;
use App\Filament\Resources\Leads\LeadResource;
use App\Models\Lead;
use App\Services\Crm\LeadConversionService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewLead extends ViewRecord
{
    protected static string $resource = LeadResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->button()->color('primary'),
            LeadOutreachActions::logContact(),
            ActionGroup::make([
                LeadOutreachActions::setFollowUp(),
                LeadOutreachActions::clearFollowUp(),
            ])
                ->label(__('Follow-up'))
                ->icon(Heroicon::OutlinedCalendarDays)
                ->color('gray')
                ->button(),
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
