<?php

namespace App\Filament\Resources\Leads\Pages;

use App\Filament\Resources\Leads\Actions\LeadOutreachActions;
use App\Filament\Resources\Leads\LeadResource;
use App\Models\Lead;
use App\Services\Crm\LeadConversionService;
use App\Support\ListHeaderActions;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class ViewLead extends ViewRecord
{
    protected static string $resource = LeadResource::class;

    /** The buyer's name alone: the breadcrumb already says this is the view page. */
    public function getTitle(): string|Htmlable
    {
        return $this->getRecord()->name;
    }

    protected function getHeaderActions(): array
    {
        return [
            LeadOutreachActions::logContact(),
            ActionGroup::make([
                LeadOutreachActions::setFollowUp(),
                LeadOutreachActions::clearFollowUp(),
            ])
                ->label(__('Follow-up'))
                ->icon(Heroicon::OutlinedCalendarDays)
                ->color('gray')
                ->button(),
            ListHeaderActions::menu([
                EditAction::make(),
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
            ]),
        ];
    }
}
