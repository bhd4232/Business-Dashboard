<?php

namespace App\Filament\Resources\TransactionLedgers;

use App\Filament\Clusters\Finance;
use App\Filament\Resources\TransactionLedgers\Pages\ListTransactionLedgers;
use App\Filament\Resources\TransactionLedgers\Pages\ViewTransactionLedger;
use App\Filament\Resources\TransactionLedgers\Schemas\TransactionLedgerInfolist;
use App\Filament\Resources\TransactionLedgers\Tables\TransactionLedgersTable;
use App\Models\TransactionLedger;
use BackedEnum;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class TransactionLedgerResource extends Resource
{
    protected static ?string $model = TransactionLedger::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $cluster = Finance::class;

    protected static ?string $recordTitleAttribute = 'type';

    protected static bool $shouldRegisterNavigation = false;

    public static function getNavigationLabel(): string
    {
        return __('Transaction Ledgers');
    }

    public static function getModelLabel(): string
    {
        return __('transaction ledger');
    }

    public static function getPluralModelLabel(): string
    {
        return __('transaction ledgers');
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        if ($record instanceof TransactionLedger) {
            return __(TransactionLedger::TYPES[$record->type] ?? $record->type);
        }

        return null;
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

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema;
    }

    public static function infolist(Schema $schema): Schema
    {
        return TransactionLedgerInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TransactionLedgersTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTransactionLedgers::route('/'),
            'view' => ViewTransactionLedger::route('/{record}'),
        ];
    }
}
