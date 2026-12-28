<?php

namespace App\Filament\Resources\Leads\Schemas;

use App\Models\Lead;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use App\Support\Lang;

class LeadForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('Lead Information'))
                    ->icon('heroicon-o-user')
                    ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(255),

                        TextInput::make('phone')
                            ->tel()
                            ->required()
                            ->maxLength(30),

                        Select::make('source')
                            ->options(Lang::map(Lead::SOURCES))
                            ->default('other')
                            ->required()
                            ->native(false),

                        Select::make('status')
                            ->options(Lang::map(Lead::STATUSES))
                            ->default('new')
                            ->required()
                            ->native(false),

                        // What the buyer wants is the first thing staff write down, so it sits with the contact details.
                        Textarea::make('interest')
                            ->label(__('Interested In'))
                            ->rows(2)
                            ->columnSpanFull(),

                        TextInput::make('estimated_value')
                            ->label(__('Estimated Value'))
                            ->numeric()
                            ->prefix('৳')
                            ->minValue(0),

                        TextInput::make('email')
                            ->email()
                            ->maxLength(255),
                    ])
                    ->columns(2),

                Section::make(__('Follow-up'))
                    ->icon('heroicon-o-calendar-days')
                    ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                    ->columnSpanFull()
                    ->schema([
                        Select::make('assigned_to')
                            ->label(__('Assigned To'))
                            ->relationship('assignedUser', 'name')
                            ->searchable()
                            ->preload(),

                        DateTimePicker::make('next_follow_up_at')
                            ->label(__('Next Follow-up At'))
                            ->seconds(false),

                        Textarea::make('note')
                            ->label(__('Note'))
                            ->rows(2)
                            ->columnSpanFull(),
                    ])
                    ->columns(2),

                Section::make(__('Sales qualification'))
                    ->icon('heroicon-o-chart-bar')
                    ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                    ->columnSpanFull()
                    // Closed while a lead is first written down; open afterwards.
                    ->collapsible()
                    ->collapsed(fn (string $operation): bool => $operation === 'create')
                    ->schema([
                        Select::make('temperature')->label(__('Temperature'))->options(Lang::map(Lead::TEMPERATURES))->required()->default('cold'),
                        Toggle::make('temperature_locked')->label(__('Keep staff-selected temperature'))->infoTip(__('Prevents later AI qualification from changing this rating.')),
                        // The score and the summary are worked out by the system: nothing to show until there is one.
                        TextInput::make('qualification_score')->label(__('Qualification score'))->numeric()->disabled()->dehydrated(false)
                            ->visible(fn (?Lead $record): bool => (int) $record?->qualification_score > 0),
                        Textarea::make('qualification_summary')->label(__('Confirmed preferences and summary'))->disabled()->dehydrated(false)->rows(5)
                            ->visible(fn (?Lead $record): bool => filled($record?->qualification_summary)),
                    ]),
            ]);
    }
}
