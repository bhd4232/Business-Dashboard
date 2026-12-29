<?php

namespace App\Filament\Resources\AndroidReleases;

use App\Filament\Clusters\Settings;
use App\Filament\Resources\AndroidReleases\Pages\ListAndroidReleases;
use App\Filament\Support\PhoneCardColumn;
use App\Models\AndroidRelease;
use App\Services\AndroidReleaseService;
use App\Support\BanglaDigits;
use App\Support\LocalTime;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema as SchemaFacade;
use Illuminate\Validation\ValidationException;

/**
 * "App releases" (Settings): the Android app builds the ERP keeps for the in-app update, super admin only (owner request
 * 2026-11-16). CI hands every build over as a draft; Publish sends the notification and makes it the version the app
 * offers. Nothing is deleted from here: a version that should not be offered any more is retired.
 */
class AndroidReleaseResource extends Resource
{
    protected static ?string $model = AndroidRelease::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDevicePhoneMobile;

    protected static ?string $cluster = Settings::class;

    protected static ?int $navigationSort = 11;

    protected static ?string $slug = 'android-releases';

    protected static ?string $recordTitleAttribute = 'version_name';

    public static function getNavigationLabel(): string
    {
        return __('App releases');
    }

    public static function getModelLabel(): string
    {
        return __('App release');
    }

    public static function getPluralModelLabel(): string
    {
        return __('App releases');
    }

    public static function canViewAny(): bool
    {
        return SchemaFacade::hasTable('android_releases') && (Auth::user()?->isSuperAdmin() ?? false);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                PhoneCardColumn::make(fn (AndroidRelease $record): array => [
                    'title' => __('Version').' '.$record->version_name,
                    'sub' => __('Version code').' '.$record->version_code,
                    'badge' => match ($record->status) {
                        AndroidRelease::STATUS_PUBLISHED => __('Published'),
                        AndroidRelease::STATUS_RETIRED => __('Retired'),
                        default => __('Draft'),
                    },
                    'badgeColor' => match ($record->status) {
                        AndroidRelease::STATUS_PUBLISHED => 'success',
                        AndroidRelease::STATUS_RETIRED => 'warning',
                        default => 'gray',
                    },
                    'body' => filled($record->release_notes) ? \Illuminate\Support\Str::limit($record->release_notes, 90) : null,
                    'meta' => [
                        BanglaDigits::numberFormat($record->apk_size / 1048576, 1).' MB',
                        $record->source === AndroidRelease::SOURCE_CI ? 'CI' : __('Manual upload'),
                    ],
                    'note' => LocalTime::dateTime($record->published_at ?? $record->created_at),
                ]),
                TextColumn::make('version_name')
                    ->label(__('Version'))
                    ->description(fn (AndroidRelease $record): ?string => filled($record->release_notes) ? \Illuminate\Support\Str::limit($record->release_notes, 70) : null)
                    ->weight('bold')
                    ->searchable(),
                TextColumn::make('version_code')->label(__('Version code'))->sortable(),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        AndroidRelease::STATUS_PUBLISHED => __('Published'),
                        AndroidRelease::STATUS_RETIRED => __('Retired'),
                        default => __('Draft'),
                    })
                    ->color(fn (string $state): string => match ($state) {
                        AndroidRelease::STATUS_PUBLISHED => 'success',
                        AndroidRelease::STATUS_RETIRED => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('apk_size')
                    ->label(__('Size'))
                    ->formatStateUsing(fn (int $state): string => BanglaDigits::numberFormat($state / 1048576, 1).' MB'),
                TextColumn::make('source')
                    ->label(__('From'))
                    ->formatStateUsing(fn (string $state): string => $state === AndroidRelease::SOURCE_CI ? 'CI' : __('Manual upload'))
                    ->toggleable(),
                TextColumn::make('git_commit')->label(__('Commit'))->limit(8)->placeholder('—')->toggleable(),
                TextColumn::make('created_at')->label(__('Uploaded'))->dateTime()->sortable()->toggleable(),
                TextColumn::make('published_at')->label(__('Published'))->dateTime()->placeholder('—')->toggleable(),
            ])
            ->defaultSort('version_code', 'desc')
            ->recordActions([
                static::publishAction(),
                static::retireAction(),
                static::downloadAction(),
            ]);
    }

    public static function publishAction(): Action
    {
        return Action::make('publish')
            ->label(__('Publish'))
            ->icon(Heroicon::OutlinedRocketLaunch)
            ->color('success')
            ->visible(fn (AndroidRelease $record): bool => ! $record->isPublished() && (Auth::user()?->isSuperAdmin() ?? false))
            ->modalHeading(fn (AndroidRelease $record): string => __('Publish version :version?', ['version' => $record->version_name]))
            ->modalDescription(__('Every phone that is behind gets a notification and an Update button. A published version cannot be taken back, only retired.'))
            ->modalSubmitActionLabel(__('Publish'))
            ->fillForm(fn (AndroidRelease $record): array => ['notes' => $record->release_notes])
            ->schema([
                Textarea::make('notes')
                    ->label(__('What is new'))
                    ->rows(4)
                    ->maxLength(4000)
                    ->infoTip(__('Shown to everyone on the App update page. Write it in plain words.')),
            ])
            ->action(function (AndroidRelease $record, array $data): void {
                abort_unless(Auth::user()?->isSuperAdmin(), 403);

                try {
                    app(AndroidReleaseService::class)->publish($record, Auth::user(), $data['notes'] ?? null);
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title(__('Could not publish'))->body(collect($exception->errors())->flatten()->first())->send();

                    return;
                }

                Notification::make()->success()->title(__('Version :version is published', ['version' => $record->version_name]))->send();
            });
    }

    public static function retireAction(): Action
    {
        return Action::make('retire')
            ->label(__('Retire'))
            ->icon(Heroicon::OutlinedArchiveBox)
            ->color('warning')
            ->visible(fn (AndroidRelease $record): bool => $record->isPublished() && (Auth::user()?->isSuperAdmin() ?? false))
            ->requiresConfirmation()
            ->modalHeading(fn (AndroidRelease $record): string => __('Retire version :version?', ['version' => $record->version_name]))
            ->modalDescription(__('The app stops offering this version. Phones that already have it keep working.'))
            ->action(function (AndroidRelease $record): void {
                abort_unless(Auth::user()?->isSuperAdmin(), 403);

                app(AndroidReleaseService::class)->retire($record);

                Notification::make()->success()->title(__('Version :version is retired', ['version' => $record->version_name]))->send();
            });
    }

    public static function downloadAction(): Action
    {
        return Action::make('download')
            ->label(__('Download'))
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->visible(fn (AndroidRelease $record): bool => $record->fileExists() && (Auth::user()?->isSuperAdmin() ?? false))
            ->url(fn (AndroidRelease $record): string => $record->signedDownloadUrl(), shouldOpenInNewTab: true);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAndroidReleases::route('/'),
        ];
    }
}
