<?php

namespace App\Filament\Resources\MobileCrashReports;

use App\Filament\Clusters\Settings;
use App\Filament\Resources\MobileCrashReports\Pages\ListMobileCrashReports;
use App\Filament\Resources\MobileCrashReports\Pages\ViewMobileCrashReport;
use App\Models\MobileCrashReport;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema as SchemaFacade;

class MobileCrashReportResource extends Resource
{
    protected static ?string $model = MobileCrashReport::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    protected static ?string $cluster = Settings::class;

    protected static ?string $navigationLabel = 'Mobile Crash Reports';

    /** Reached from Settings → Logs (App\Filament\Pages\Logs), not from the sidebar. */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'exception_class';

    public static function canViewAny(): bool
    {
        return SchemaFacade::hasTable('mobile_crash_reports') && (Auth::user()?->isSuperAdmin() ?? false);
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
        return Auth::user()?->isSuperAdmin() ?? false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('Crash Details'))
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('created_at')->label(__('Received'))->dateTime(),
                        TextEntry::make('occurred_at')->label(__('Occurred (device clock)'))->dateTime()->placeholder('-'),
                        TextEntry::make('exception_class')->label(__('Exception')),
                        TextEntry::make('message')->label(__('Message'))->placeholder('-')->columnSpanFull(),
                        TextEntry::make('app_version_name')->label(__('App Version'))->placeholder('-'),
                        TextEntry::make('app_version_code')->label(__('Version Code'))->placeholder('-'),
                        TextEntry::make('os_version')->label(__('Android Version'))->placeholder('-'),
                        TextEntry::make('device_manufacturer')->label(__('Manufacturer'))->placeholder('-'),
                        TextEntry::make('device_model')->label(__('Model'))->placeholder('-'),
                        TextEntry::make('ip_address')->label(__('IP Address'))->placeholder('-'),
                    ])
                    ->columns(3),

                Section::make(__('Stack Trace'))
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('stack_trace')
                            ->label('')
                            ->fontFamily('mono')
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('exception_class')
                    ->label(__('Exception'))
                    ->icon(Heroicon::OutlinedBugAnt)
                    ->extraCellAttributes(['class' => 'zz-identity-cell'])
                    ->badge()
                    ->color('danger')
                    ->searchable()
                    ->description(fn (MobileCrashReport $record): string => collect([
                        $record->created_at?->localFormat('d M, H:i'),
                        $record->app_version_name,
                        $record->os_version ? 'Android '.$record->os_version : null,
                        $record->device_model,
                    ])->filter()->implode(' · ')),
                TextColumn::make('message')
                    ->limit(90)
                    ->tooltip(fn (MobileCrashReport $record): ?string => $record->message)
                    ->placeholder('-'),
                TextColumn::make('os_version')->label(__('Android'))->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('device_model')->label(__('Device'))->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('ip_address')->label(__('IP'))->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                ViewAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMobileCrashReports::route('/'),
            'view' => ViewMobileCrashReport::route('/{record}'),
        ];
    }
}
