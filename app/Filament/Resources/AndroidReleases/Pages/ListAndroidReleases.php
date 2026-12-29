<?php

namespace App\Filament\Resources\AndroidReleases\Pages;

use App\Filament\Concerns\HasCardListPage;
use App\Filament\Resources\AndroidReleases\AndroidReleaseResource;
use App\Services\AndroidReleaseService;
use App\Support\AndroidReleaseUploadToken;
use App\Support\InfoTip;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ListAndroidReleases extends ListRecords
{
    use HasCardListPage;

    protected static string $resource = AndroidReleaseResource::class;

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('App releases'),
            __('Every build of the Android app that CI makes is kept here as a draft. Publish one to send the notification and let the app update itself to it. Without CI, upload an APK by hand.'),
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->uploadAction(),
            $this->tokenAction(),
        ];
    }

    protected function uploadAction(): Action
    {
        return Action::make('uploadApk')
            ->label(__('Upload APK'))
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->color('gray')
            ->visible(fn (): bool => Auth::user()?->isSuperAdmin() ?? false)
            ->modalHeading(__('Upload an APK'))
            ->modalSubmitActionLabel(__('Upload'))
            ->schema([
                FileUpload::make('apk')
                    ->label(__('APK file'))
                    ->disk('local')
                    ->directory('android-releases-incoming')
                    ->maxSize(12288)
                    ->required()
                    ->infoTip(__('The file the build made, usually app-erp-debug.apk. It must be signed with the same key as the app on the phones, or Android refuses to update.')),
                TextInput::make('version_code')
                    ->label(__('Version code'))
                    ->numeric()
                    ->minValue(1)
                    ->required()
                    ->infoTip(__('The build number inside the app. It must be higher than the one on the phones; CI uses its run number.')),
                TextInput::make('version_name')
                    ->label(__('Version name'))
                    ->maxLength(32)
                    ->infoTip(__('What people see, for example 1.2. Leave empty to use the version code.')),
                Textarea::make('notes')->label(__('What is new'))->rows(3)->maxLength(4000),
            ])
            ->action(function (array $data, AndroidReleaseService $releases): void {
                abort_unless(Auth::user()?->isSuperAdmin(), 403);

                $file = is_array($data['apk'] ?? null) ? reset($data['apk']) : ($data['apk'] ?? null);

                if (! $file) {
                    return;
                }

                try {
                    $releases->store(
                        Storage::disk('local')->path((string) $file),
                        (int) $data['version_code'],
                        (string) ($data['version_name'] ?? ''),
                        $data['notes'] ?? null,
                        null,
                        'manual',
                    );
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title(__('The APK was not saved'))->body(collect($exception->errors())->flatten()->first())->send();

                    return;
                } finally {
                    Storage::disk('local')->delete((string) $file);
                }

                Notification::make()->success()->title(__('The APK is saved as a draft'))->send();
            });
    }

    protected function tokenAction(): Action
    {
        return Action::make('uploadToken')
            ->label(fn (): string => AndroidReleaseUploadToken::exists() ? __('New CI upload token') : __('CI upload token'))
            ->icon(Heroicon::OutlinedKey)
            ->color('gray')
            ->visible(fn (): bool => (Auth::user()?->isSuperAdmin() ?? false) && AndroidReleaseUploadToken::schemaIsReady())
            ->requiresConfirmation()
            ->modalHeading(__('Make a CI upload token?'))
            ->modalDescription(fn (): string => AndroidReleaseUploadToken::exists()
                ? __('The token is shown once. The old token stops working at once, so put the new one into the GitHub secret ERP_APK_UPLOAD_TOKEN.')
                : __('The token is shown once. Put it into the GitHub secret ERP_APK_UPLOAD_TOKEN so CI can hand every build to the ERP.'))
            ->modalSubmitActionLabel(__('Make the token'))
            ->action(function (): void {
                abort_unless(Auth::user()?->isSuperAdmin(), 403);

                $token = AndroidReleaseUploadToken::generate();

                Notification::make()
                    ->success()
                    ->title(__('Your CI upload token'))
                    ->body($token)
                    ->persistent()
                    ->send();
            });
    }
}
