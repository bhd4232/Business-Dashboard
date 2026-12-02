<?php

namespace App\Filament\Resources\WebsiteFormCaptures\Actions;

use App\Filament\Resources\Leads\LeadResource;
use App\Models\WebsiteFormCapture;
use App\Services\Crm\FormCaptureService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/** What staff do with an unfinished website form: make it a lead, or mark it contacted, dismissed or spam. */
class FormCaptureActions
{
    public static function canHandle(): bool
    {
        return auth()->user()?->hasPermission('crm.manage') ?? false;
    }

    public static function createLead(): Action
    {
        return Action::make('createLead')
            ->label(__('Create lead'))
            ->icon(Heroicon::OutlinedUserPlus)
            ->color('primary')
            ->visible(fn (WebsiteFormCapture $record): bool => $record->lead_id === null
                && ! in_array($record->status, [WebsiteFormCapture::STATUS_SPAM, WebsiteFormCapture::STATUS_DISMISSED], true)
                && self::canHandle())
            ->requiresConfirmation()
            ->modalHeading(__('Create a lead from this form?'))
            ->action(function (WebsiteFormCapture $record): void {
                $lead = app(FormCaptureService::class)->convertToLead($record, auth()->user());

                Notification::make()
                    ->title(__('Lead created: :name', ['name' => $lead->name]))
                    ->success()
                    ->actions([
                        Action::make('open')->label(__('Open the lead'))->url(LeadResource::getUrl('view', ['record' => $lead]))->button(),
                    ])
                    ->send();
            });
    }

    public static function markContacted(): Action
    {
        return Action::make('markContacted')
            ->label(__('Mark contacted'))
            ->icon(Heroicon::OutlinedPhone)
            ->color('gray')
            ->visible(fn (WebsiteFormCapture $record): bool => in_array($record->status, WebsiteFormCapture::OPEN_STATUSES, true) && self::canHandle())
            ->modalHeading(__('Mark this form as contacted'))
            ->schema([
                Textarea::make('note')
                    ->label(__('Note'))
                    ->rows(3)
                    ->maxLength(1000)
                    ->default(fn (WebsiteFormCapture $record): ?string => $record->note),
            ])
            ->action(function (array $data, WebsiteFormCapture $record): void {
                $record->forceFill([
                    'status' => WebsiteFormCapture::STATUS_CONTACTED,
                    'contacted_by' => auth()->user()?->name,
                    'note' => filled($data['note'] ?? null) ? $data['note'] : $record->note,
                ])->save();

                Notification::make()->title(__('Marked as contacted'))->success()->send();
            });
    }

    public static function dismiss(): Action
    {
        return self::close('dismiss', __('Dismiss'), WebsiteFormCapture::STATUS_DISMISSED, Heroicon::OutlinedXMark, __('Dismissed'));
    }

    public static function markSpam(): Action
    {
        return self::close('markSpam', __('Mark as spam'), WebsiteFormCapture::STATUS_SPAM, Heroicon::OutlinedNoSymbol, __('Marked as spam'));
    }

    protected static function close(string $name, string $label, string $status, Heroicon $icon, string $done): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon($icon)
            ->color('gray')
            ->visible(fn (WebsiteFormCapture $record): bool => in_array($record->status, WebsiteFormCapture::OPEN_STATUSES, true) && self::canHandle())
            ->requiresConfirmation()
            ->action(function (WebsiteFormCapture $record) use ($status, $done): void {
                $record->forceFill(['status' => $status, 'contacted_by' => auth()->user()?->name])->save();

                Notification::make()->title($done)->success()->send();
            });
    }
}
