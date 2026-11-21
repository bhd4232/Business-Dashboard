<?php

namespace App\Filament\Resources\ExpenseScans\Schemas;

use App\Filament\Resources\Expenses\ExpenseResource;
use App\Models\ExpenseScan;
use App\Models\ExpenseScanItem;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use App\Support\Lang;

class ExpenseScanInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Scan'))
                ->columnSpanFull()
                ->columns(3)
                ->schema([
                    TextEntry::make('status')
                        ->badge()
                        ->formatStateUsing(fn (string $state): string => Lang::map(ExpenseScan::STATUSES)[$state] ?? $state)
                        ->color(fn (string $state): string => ExpenseScan::statusColor($state)),
                    TextEntry::make('user.name')->label(__('Uploaded by'))->placeholder('—'),
                    TextEntry::make('created_at')->label(__('Uploaded'))->dateTime(),
                    TextEntry::make('publisher.name')->label(__('Published by'))->placeholder('—'),
                    TextEntry::make('published_at')->label(__('Published'))->dateTime()->placeholder('—'),
                    TextEntry::make('model')->label(__('AI model'))->placeholder('—'),
                    TextEntry::make('error_message')->label(__('Message'))->columnSpanFull()
                        ->visible(fn (ExpenseScan $record): bool => filled($record->error_message)),
                ]),
            Section::make(__('Source (photo / pasted text)'))
                ->columnSpanFull()
                ->collapsible()
                ->schema([
                    View::make('filament.expense-scans.images')
                        ->viewData(fn (ExpenseScan $record): array => ['scan' => $record]),
                ]),
            Section::make(__('Expense lines'))
                ->columnSpanFull()
                ->schema([
                    RepeatableEntry::make('items')
                        ->hiddenLabel()
                        ->columns(4)
                        ->schema([
                            TextEntry::make('expense_date')->label(__('Date'))->date()->placeholder('—'),
                            TextEntry::make('amount')->moneyWithoutTrailingZeroes('BDT')->placeholder('—'),
                            TextEntry::make('category.name')->label(__('Category'))
                                ->placeholder(fn (ExpenseScanItem $record): string => filled($record->new_category_name) ? "New: {$record->new_category_name}" : '—'),
                            TextEntry::make('account.name')->label(__('Pay from'))->placeholder('—'),
                            TextEntry::make('description')->columnSpan(3)->placeholder('—'),
                            TextEntry::make('expense.expense_number')->label(__('Expense'))
                                ->placeholder(__('Not published'))
                                ->url(fn (ExpenseScanItem $record): ?string => $record->expense_id
                                    ? ExpenseResource::getUrl('view', ['record' => $record->expense_id])
                                    : null),
                        ]),
                ]),
        ]);
    }
}
