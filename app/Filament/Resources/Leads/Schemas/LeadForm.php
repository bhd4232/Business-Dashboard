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

                        TextInput::make('email')
                            ->email()
                            ->maxLength(255),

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

                        TextInput::make('estimated_value')
                            ->label(__('Estimated Value'))
                            ->numeric()
                            ->prefix('৳')
                            ->minValue(0),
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
                    ])
                    ->columns(2),

                Section::make(__('Details'))
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                    ->columnSpanFull()
                    ->schema([
                        Textarea::make('interest')
                            ->label(__('Interested In'))
                            ->rows(2),

                        Textarea::make('note')
                            ->rows(2),
                    ]),
                Section::make(__('Sales qualification'))
                    ->icon('heroicon-o-chart-bar')
                    ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                    ->columnSpanFull()
                    ->schema([
                    Select::make('temperature')->options(['cold' => __('Cold'), 'warm' => __('Warm'), 'hot' => __('Hot')])->required()->default('cold'),
                    Toggle::make('temperature_locked')->label(__('Keep staff-selected temperature'))->infoTip(__('Prevents later AI qualification from changing this rating.')),
                    TextInput::make('qualification_score')->numeric()->disabled()->dehydrated(false),
                    Textarea::make('qualification_summary')->label(__('Confirmed preferences and summary'))->disabled()->dehydrated(false)->rows(5),
                ]),
            ]);
    }
}
