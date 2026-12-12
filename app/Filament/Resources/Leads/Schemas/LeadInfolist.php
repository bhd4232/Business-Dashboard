<?php

namespace App\Filament\Resources\Leads\Schemas;

use App\Models\Lead;
use App\Models\LeadAttachment;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use App\Support\Lang;

class LeadInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                View::make('filament.leads.view-head')->columnSpanFull(),
                View::make('filament.leads.view-facts')->columnSpanFull(),

                Section::make(__('Lead'))
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('name'),
                        TextEntry::make('phone'),
                        TextEntry::make('email')->placeholder('-'),
                        TextEntry::make('source')
                            ->badge()
                            ->formatStateUsing(fn (?string $state): string => Lang::map(Lead::SOURCES)[$state] ?? (string) $state),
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
                            ->formatStateUsing(fn (?string $state): string => Lang::map(Lead::STATUSES)[$state] ?? (string) $state),
                        TextEntry::make('estimated_value')->moneyWithoutTrailingZeroes('BDT')->placeholder('-'),
                        TextEntry::make('assignedUser.name')->label(__('Assigned To'))->placeholder('-'),
                        TextEntry::make('next_follow_up_at')
                            ->label(__('Next Follow-up'))
                            ->dateTime()
                            ->placeholder('-')
                            ->color(fn ($state) => $state?->isPast() ? 'danger' : null),
                        // Outreach (Log contact): when someone last reached the buyer, and the calls not answered since.
                        TextEntry::make('last_contacted_at')
                            ->label(__('Last reached'))
                            ->dateTime()
                            ->placeholder(__('Not yet')),
                        TextEntry::make('contact_attempts')
                            ->label(__('Unanswered attempts'))
                            ->placeholder('0'),
                    ])
                    ->columns(2),

                // What a buyer sent through a connected website's quote form (the Next.js site).
                Section::make(__('Website request'))
                    ->columnSpanFull()
                    ->visible(fn (?Lead $record): bool => filled($record?->reference) || (bool) $record?->items->isNotEmpty() || (bool) $record?->attachments->isNotEmpty() || filled($record?->request_details))
                    ->schema([
                        TextEntry::make('reference')->label(__('Reference'))->copyable()->placeholder('-'),
                        TextEntry::make('company_name')->label(__('Company name'))->placeholder('-'),
                        TextEntry::make('location')->label(__('Location'))->placeholder('-'),
                        TextEntry::make('quantity_note')->label(__('Requested quantity'))->placeholder('-'),
                        TextEntry::make('source_page')->label(__('Page it was sent from'))->placeholder('-'),
                        TextEntry::make('utm_source')->label(__('Campaign source'))->placeholder('-'),
                        TextEntry::make('utm_medium')->label(__('Campaign medium'))->placeholder('-'),
                        TextEntry::make('utm_campaign')->label(__('Campaign name'))->placeholder('-'),
                        // The first-response clock of Needs attention: when staff first answered, and by when they should.
                        TextEntry::make('attentionItem.first_response_at')
                            ->label(__('First response'))
                            ->visible(fn (?Lead $record): bool => $record?->attentionItem !== null)
                            ->dateTime()
                            ->placeholder(fn (Lead $record): string => $record->attentionItem?->due_at?->isPast() ? __('Waiting: overdue') : __('Waiting for the first answer')),
                        TextEntry::make('attentionItem.due_at')
                            ->label(__('Answer due by'))
                            ->visible(fn (?Lead $record): bool => $record?->attentionItem?->due_at !== null)
                            ->dateTime()
                            ->color(fn (Lead $record): ?string => $record->attentionItem?->first_response_at === null && $record->attentionItem?->due_at?->isPast() ? 'danger' : null),
                        // Tasneem move, step 2a: the form's other answers (machine type, gauge, cylinder diameter …).
                        RepeatableEntry::make('request_details')
                            ->label(__('Other answers'))
                            ->columnSpanFull()
                            ->columns(2)
                            ->visible(fn (?Lead $record): bool => filled($record?->request_details))
                            ->schema([
                                TextEntry::make('label')->label(__('Question')),
                                TextEntry::make('value')->label(__('Answer')),
                            ]),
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

                Section::make(__('Conversion'))
                    ->icon('heroicon-o-arrow-path')
                    ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('convertedCustomer.name')->label(__('Converted Customer'))->placeholder(__('Not converted')),
                        TextEntry::make('convertedOrder.order_number')->label(__('Converted Order'))->placeholder(__('Not converted')),
                    ])
                    ->columns(2),

                Section::make(__('Details'))
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('interest')->label(__('Interested In'))->placeholder('-'),
                        TextEntry::make('note')->placeholder('-'),
                        TextEntry::make('creator.name')->label(__('Created By'))->placeholder('-'),
                        TextEntry::make('created_at')->dateTime(),
                    ])
                    ->columns(2),
            ]);
    }
}
