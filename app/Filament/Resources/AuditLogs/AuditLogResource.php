<?php

namespace App\Filament\Resources\AuditLogs;

use App\Filament\Clusters\Settings;
use App\Filament\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Filament\Resources\AuditLogs\Pages\ViewAuditLog;
use App\Models\AuditLog;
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
                        TextEntry::make('action')->badge(),
                        TextEntry::make('auditable_type')
                            ->label(__('Model'))
                            ->formatStateUsing(fn (string $state): string => class_basename($state)),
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
                TextColumn::make('summary')
                    ->label(__('Audit'))
                    ->state(fn (AuditLog $record): string => self::summaryHtml($record))
                    ->html()
                    ->hiddenFrom('xl'),

                TextColumn::make('created_at')
                    ->label(__('Date'))
                    ->dateTime('d M, H:i')
                    ->icon(Heroicon::OutlinedClock)
                    ->extraCellAttributes(['class' => 'zz-identity-cell'])
                    ->sortable()
                    ->visibleFrom('xl'),

                TextColumn::make('user.name')
                    ->label(__('User'))
                    ->state(fn (AuditLog $record): ?string => $record->actorLabel())
                    ->placeholder(__('System'))
                    ->searchable()
                    ->visibleFrom('xl'),

                TextColumn::make('action')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::actionLabel($state))
                    ->sortable()
                    ->visibleFrom('xl'),

                TextColumn::make('auditable_type')
                    ->label(__('Model'))
                    ->formatStateUsing(fn (string $state): string => class_basename($state))
                    ->sortable()
                    ->visibleFrom('xl'),

                TextColumn::make('auditable_id')
                    ->label(__('Record ID'))
                    ->sortable()
                    ->visibleFrom('xl'),

                TextColumn::make('ip_address')
                    ->toggleable()
                    ->visibleFrom('xl'),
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

    public static function actionLabel(string $action): string
    {
        return match ($action) {
            'created' => __('Created'),
            'updated' => __('Updated'),
            'deleted' => __('Deleted'),
            default => $action,
        };
    }

    /** The narrow layout below 1280px: when, who, and what changed, in one record cell. */
    public static function summaryHtml(AuditLog $record): string
    {
        $subject = class_basename($record->auditable_type).' #'.$record->auditable_id;

        return '<div class="space-y-1" style="min-width: 15rem">'
            .'<div class="text-xs text-gray-500 dark:text-gray-400">'.e(collect([
                $record->created_at?->localFormat('d M, H:i'),
                $record->actorLabel() ?: __('System'),
            ])->filter()->implode(' · ')).'</div>'
            .'<div class="font-semibold whitespace-normal break-words">'.e(self::actionLabel($record->action).' · '.$subject).'</div>'
            .'</div>';
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAuditLogs::route('/'),
            'view' => ViewAuditLog::route('/{record}'),
        ];
    }
}
