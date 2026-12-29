<?php

namespace App\Filament\Resources\ImsWebReleases;

use App\Filament\Clusters\Settings;
use App\Filament\Resources\ImsWebReleases\Pages\ListImsWebReleases;
use App\Filament\Support\PhoneCardColumn;
use App\Models\ImsWebRelease;
use App\Services\ImsWebReleaseService;
use App\Support\BanglaDigits;
use App\Support\LocalTime;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema as SchemaFacade;
use Illuminate\Validation\ValidationException;

/**
 * "iPhone app" (Settings): the builds of the IMS app's web version (ZamZam One) the ERP serves at /zamzam-one/, super
 * admin only (owner 2026-12-16, docs/mobile-app/WEB-IPHONE-PLAN.md §5b). CI hands every build over after a push to
 * `main` and it goes live at once; "Make live" switches back to an earlier kept build. Nothing is deleted from here.
 */
class ImsWebReleaseResource extends Resource
{
    protected static ?string $model = ImsWebRelease::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static ?string $cluster = Settings::class;

    protected static ?int $navigationSort = 12;

    protected static ?string $slug = 'iphone-app-releases';

    protected static ?string $recordTitleAttribute = 'build_number';

    public static function getNavigationLabel(): string
    {
        return __('iPhone app releases');
    }

    public static function getModelLabel(): string
    {
        return __('iPhone app release');
    }

    public static function getPluralModelLabel(): string
    {
        return __('iPhone app releases');
    }

    public static function canViewAny(): bool
    {
        return SchemaFacade::hasTable('ims_web_releases') && (Auth::user()?->isSuperAdmin() ?? false);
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
                PhoneCardColumn::make(fn (ImsWebRelease $record): array => [
                    'title' => __('Build').' '.$record->build_number,
                    'badge' => $record->isLive() ? __('Live') : __('Kept'),
                    'badgeColor' => $record->isLive() ? 'success' : 'gray',
                    'body' => filled($record->notes) ? \Illuminate\Support\Str::limit($record->notes, 90) : null,
                    'meta' => [
                        BanglaDigits::numberFormat($record->total_size / 1048576, 1).' MB',
                        filled($record->git_commit) ? substr((string) $record->git_commit, 0, 8) : null,
                    ],
                    'note' => LocalTime::dateTime($record->published_at ?? $record->created_at),
                ]),
                TextColumn::make('build_number')->label(__('Build'))->weight('bold')->sortable(),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === ImsWebRelease::STATUS_LIVE ? __('Live') : __('Kept'))
                    ->color(fn (string $state): string => $state === ImsWebRelease::STATUS_LIVE ? 'success' : 'gray'),
                TextColumn::make('notes')->label(__('Change'))->limit(70)->placeholder('—')->wrap(),
                TextColumn::make('total_size')
                    ->label(__('Size'))
                    ->formatStateUsing(fn (int $state): string => BanglaDigits::numberFormat($state / 1048576, 1).' MB'),
                TextColumn::make('file_count')->label(__('Files'))->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('version')->label(__('Fingerprint'))->limit(12)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('git_commit')->label(__('Commit'))->limit(8)->placeholder('—')->toggleable(),
                TextColumn::make('created_at')->label(__('Uploaded'))->dateTime()->sortable()->toggleable(),
                TextColumn::make('published_at')->label(__('Made live'))->dateTime()->placeholder('—')->toggleable(),
            ])
            ->defaultSort('build_number', 'desc')
            ->recordActions([
                static::makeLiveAction(),
            ]);
    }

    public static function makeLiveAction(): Action
    {
        return Action::make('makeLive')
            ->label(__('Make live'))
            ->icon(Heroicon::OutlinedRocketLaunch)
            ->color('success')
            ->visible(fn (ImsWebRelease $record): bool => ! $record->isLive() && (Auth::user()?->isSuperAdmin() ?? false))
            ->requiresConfirmation()
            ->modalHeading(fn (ImsWebRelease $record): string => __('Make build :build live?', ['build' => $record->build_number]))
            ->modalDescription(__('Every iPhone gets this build the next time the app is opened. The next push to main makes its own build live again.'))
            ->modalSubmitActionLabel(__('Make live'))
            ->action(function (ImsWebRelease $record): void {
                abort_unless(Auth::user()?->isSuperAdmin(), 403);

                try {
                    app(ImsWebReleaseService::class)->publish($record, Auth::user());
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title(__('Could not make it live'))->body(collect($exception->errors())->flatten()->first())->send();

                    return;
                }

                Notification::make()->success()->title(__('Build :build is live', ['build' => $record->build_number]))->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListImsWebReleases::route('/'),
        ];
    }
}
