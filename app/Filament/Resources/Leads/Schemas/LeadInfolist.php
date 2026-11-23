<?php

namespace App\Filament\Resources\Leads\Schemas;

use App\Models\Lead;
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
