<?php

namespace App\Filament\Resources\Offers\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\Offers\OfferResource;
use App\Jobs\GenerateLandingPageJob;
use App\Models\Offer;
use App\Services\OfferLandingPageAiGenerator;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

class EditOffer extends EditRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = OfferResource::class;

    /** When the AI last wrote the page shown in the form, so a save does not put old sections over a newer page. */
    public ?int $aiPageSeenAt = null;

    protected bool $keptNewerAiPage = false;

    protected function afterFill(): void
    {
        $this->aiPageSeenAt = $this->record->ai_generated_at?->getTimestamp();
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // The AI writes the page in the background: it may have arrived while this form was open.
        if ($this->record->fresh()?->ai_generated_at?->getTimestamp() !== $this->aiPageSeenAt) {
            unset($data['blocks']);
            $this->keptNewerAiPage = true;
        }

        return $data;
    }

    protected function afterSave(): void
    {
        if (! $this->keptNewerAiPage) {
            return;
        }

        $this->record->refresh();
        $this->fillForm();

        Notification::make()
            ->title(__('The AI page arrived while you were editing'))
            ->body(__('Your other changes are saved. The page sections were not replaced: the new AI sections are shown now.'))
            ->warning()
            ->persistent()
            ->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            BanglaCompanion::translateAllAction(),
            $this->getStickySaveFormAction(),
            Action::make('previewLandingPage')
                ->label(__('Preview'))
                ->icon('heroicon-o-eye')
                ->color('gray')
                ->url(fn (): string => OfferResource::previewUrl($this->record))
                ->openUrlInNewTab()
                ->visible(fn (): bool => ! $this->record->isCollection()),
            Action::make('openLandingPage')
                ->label(__('Open page'))
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn (): string => OfferResource::publicUrl($this->record))
                ->openUrlInNewTab()
                ->visible(fn (): bool => ! $this->record->isCollection() && $this->record->status === Offer::STATUS_PUBLISHED && filled($this->record->company?->domain)),
            Action::make('generateLandingPage')
                ->label(__('Generate landing page with AI'))
                ->icon(Heroicon::OutlinedSparkles)
                ->color('gray')
                ->visible(fn (): bool => ! $this->record->isCollection() && $this->record->items()->exists())
                ->requiresConfirmation()
                ->modalDescription(__('This overwrites the current landing page sections below with AI-drafted ones. You can still edit every section afterwards.'))
                ->action(function (): void {
                    if (($problem = app(OfferLandingPageAiGenerator::class)->problem($this->record)) !== null) {
                        Notification::make()
                            ->title(__('Could not generate the landing page'))
                            ->body($problem)
                            ->danger()
                            ->send();

                        return;
                    }

                    $started = GenerateLandingPageJob::start($this->record, Auth::id());

                    Notification::make()
                        ->title($started ? __('The AI is writing the page') : __('Already working on it'))
                        ->body(__('You will get a notification when it is ready. Open the offer again to see the new sections.'))
                        ->info()
                        ->send();

                    // Already written (the queue runs at once on some installs): show it.
                    $this->record->refresh();

                    if ($this->record->ai_generated_at?->getTimestamp() !== $this->aiPageSeenAt) {
                        $this->fillForm();
                    }
                }),
            DeleteAction::make(),
        ];
    }
}
