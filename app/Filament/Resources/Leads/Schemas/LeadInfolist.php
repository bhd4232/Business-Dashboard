<?php

namespace App\Filament\Resources\Leads\Schemas;

use App\Models\Lead;
use App\Models\LeadAttachment;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class LeadInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Lead')
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('name'),
                        TextEntry::make('phone'),
                        TextEntry::make('email')->placeholder('-'),
                        TextEntry::make('source')
                            ->badge()
                            ->formatStateUsing(fn (?string $state): string => Lead::SOURCES[$state] ?? (string) $state),
                        TextEntry::make('status')
                            ->badge()
                            ->color(fn (string $state): string => match ($state) {
                                'new' => 'gray',
                                'contacted' => 'warning',
                                'quoted' => 'info',
                                'won' => 'success',
                                'lost' => 'danger',
                                default => 'gray',
                            })
                            ->formatStateUsing(fn (?string $state): string => Lead::STATUSES[$state] ?? (string) $state),
                        TextEntry::make('estimated_value')->moneyWithoutTrailingZeroes('BDT')->placeholder('-'),
                        TextEntry::make('assignedUser.name')->label('Assigned To')->placeholder('-'),
                        TextEntry::make('next_follow_up_at')
                            ->label('Next Follow-up')
                            ->dateTime()
                            ->placeholder('-')
                            ->color(fn ($state) => $state?->isPast() ? 'danger' : null),
                    ])
                    ->columns(2),

                // What a buyer sent through a connected website's quote form (the Next.js site).
                Section::make(__('Website request'))
                    ->columnSpanFull()
                    ->visible(fn (?Lead $record): bool => filled($record?->reference) || (bool) $record?->items->isNotEmpty() || (bool) $record?->attachments->isNotEmpty())
                    ->schema([
                        TextEntry::make('reference')->label(__('Reference'))->copyable()->placeholder('-'),
                        TextEntry::make('company_name')->label(__('Company name'))->placeholder('-'),
                        TextEntry::make('location')->label(__('Location'))->placeholder('-'),
                        TextEntry::make('quantity_note')->label(__('Requested quantity'))->placeholder('-'),
                        TextEntry::make('source_page')->label(__('Page it was sent from'))->placeholder('-'),
                        TextEntry::make('utm_source')->label(__('Campaign source'))->placeholder('-'),
                        TextEntry::make('utm_medium')->label(__('Campaign medium'))->placeholder('-'),
                        TextEntry::make('utm_campaign')->label(__('Campaign name'))->placeholder('-'),
                        RepeatableEntry::make('items')
                            ->label(__('Requested items'))
                            ->columnSpanFull()
                            ->columns(4)
                            ->schema([
                                TextEntry::make('name')->label(__('Item')),
                                TextEntry::make('model')->label(__('Model'))->placeholder('-'),
                                TextEntry::make('quantity')->label(__('Quantity'))->placeholder('-'),
                                TextEntry::make('unit_note')->label(__('Unit note'))->placeholder('-'),
                            ]),
                        // Sent by a stranger: opened only as a download, by staff who may use CRM (LeadAttachmentDownloadController).
                        RepeatableEntry::make('attachments')
                            ->label(__('Attached files'))
                            ->columnSpanFull()
                            ->columns(2)
                            ->visible(fn (?Lead $record): bool => (bool) $record?->attachments->isNotEmpty())
                            ->schema([
                                TextEntry::make('filename')
                                    ->label(__('File'))
                                    ->url(fn (LeadAttachment $record): string => route('lead-attachments.download', $record), shouldOpenInNewTab: true)
                                    ->color('primary'),
                                TextEntry::make('size')
                                    ->label(__('Size'))
                                    ->formatStateUsing(fn (?int $state): string => number_format(((int) $state) / 1024, 0).' KB'),
                            ]),
                    ])
                    ->columns(2),

                Section::make('Conversion')
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('convertedCustomer.name')->label('Converted Customer')->placeholder('Not converted'),
                        TextEntry::make('convertedOrder.order_number')->label('Converted Order')->placeholder('Not converted'),
                    ])
                    ->columns(2),

                Section::make('Details')
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('interest')->label('Interested In')->placeholder('-'),
                        TextEntry::make('note')->placeholder('-'),
                        TextEntry::make('creator.name')->label('Created By')->placeholder('-'),
                        TextEntry::make('created_at')->dateTime(),
                    ])
                    ->columns(2),
            ]);
    }
}
