<?php

namespace App\Filament\Resources\AuditLogs;

use App\Filament\Clusters\Settings;
use App\Filament\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Filament\Resources\AuditLogs\Pages\ViewAuditLog;
use App\Filament\Support\PhoneCardColumn;
use App\Models\AuditLog;
use App\Support\AuditLabels;
use App\Support\BanglaDigits;
use App\Support\LocalTime;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?string $cluster = Settings::class;

    /** Reached from Settings → Logs (App\Filament\Pages\Logs), not from the sidebar. */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'action';

    public static function getModelLabel(): string
    {
        return __('audit log');
    }

    public static function getPluralModelLabel(): string
    {
        return __('audit logs');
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

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('Audit Information'))
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('created_at')->label(__('Date'))->dateTime(),
                        TextEntry::make('actor_label')->label(__('User'))->state(fn (AuditLog $record): ?string => $record->actorLabel())->placeholder(__('System')),
                        TextEntry::make('action')->badge()->formatStateUsing(fn (string $state): string => AuditLabels::action($state)),
                        TextEntry::make('auditable_type')
                            ->label(__('Model'))
                            ->formatStateUsing(fn (string $state): string => AuditLabels::model($state)),
                        TextEntry::make('auditable_id')->label(__('Record ID')),
                        TextEntry::make('ip_address')->label(__('IP Address'))->placeholder('-'),
                    ])
                    ->columns(3),

                Section::make(__('Changed Values'))
                    ->columnSpanFull()
                    ->schema([
                        KeyValueEntry::make('old_values')
                            ->label(__('Before'))
                            ->placeholder(__('No previous values')),
                        KeyValueEntry::make('new_values')
                            ->label(__('After'))
                            ->placeholder(__('No new values')),
                    ])
                    ->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                PhoneCardColumn::make(fn (AuditLog $record): array => [
                    'title' => AuditLabels::model($record->auditable_type).($record->auditable_id ? ' #'.BanglaDigits::localize((string) $record->auditable_id) : ''),
                    'sub' => $record->actorLabel() ?? __('System'),
                    'badge' => AuditLabels::action($record->action),
                    'note' => LocalTime::dateTime($record->created_at),
                ]),
                TextColumn::make('created_at')
                    ->label(__('Date'))
                    ->dateTime()
                    ->sortable(),

                TextColumn::make('user.name')
                    ->label(__('User'))
                    ->state(fn (AuditLog $record): ?string => $record->actorLabel())
                    ->placeholder(__('System'))
                    ->searchable(),

                TextColumn::make('action')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => AuditLabels::action($state))
                    ->sortable(),

                TextColumn::make('auditable_type')
                    ->label(__('Model'))
                    ->formatStateUsing(fn (string $state): string => AuditLabels::model($state))
                    ->sortable(),

                TextColumn::make('auditable_id')
                    ->label(__('Record ID'))
                    ->sortable(),

                TextColumn::make('ip_address')
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('action')
                    ->options([
                        'created' => __('Created'),
                        'updated' => __('Updated'),
                        'deleted' => __('Deleted'),
                    ]),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAuditLogs::route('/'),
            'view' => ViewAuditLog::route('/{record}'),
        ];
    }
}
