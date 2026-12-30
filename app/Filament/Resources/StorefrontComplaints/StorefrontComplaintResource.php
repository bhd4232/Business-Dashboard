<?php

namespace App\Filament\Resources\StorefrontComplaints;

use App\Filament\Clusters\Storefront;
use App\Filament\Resources\StorefrontComplaints\Pages\EditStorefrontComplaint;
use App\Filament\Resources\StorefrontComplaints\Pages\ListStorefrontComplaints;
use App\Models\StorefrontComplaint;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema as SchemaFacade;
use App\Support\Lang;

class StorefrontComplaintResource extends Resource
{
    protected static ?string $model = StorefrontComplaint::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?string $cluster = Storefront::class;

    protected static ?string $navigationLabel = 'Complaints';

    protected static ?int $navigationSort = 5;

    protected static ?string $recordTitleAttribute = 'complaint_number';

    public static function getModelLabel(): string
    {
        return __('storefront complaint');
    }

    public static function getPluralModelLabel(): string
    {
        return __('storefront complaints');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Customer complaint'))
                ->icon('heroicon-o-chat-bubble-left-right')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->schema([
                    TextInput::make('complaint_number')->label(__('Complaint number'))->disabled()->dehydrated(false),
                    TextInput::make('order_reference')->label(__('Submitted order / invoice / phone'))->disabled()->dehydrated(false),
                    TextInput::make('order.order_number')->label(__('Matched order'))->disabled()->dehydrated(false),
                    TextInput::make('customer_name')->disabled()->dehydrated(false),
                    TextInput::make('phone')->disabled()->dehydrated(false),
                    Select::make('issue_type')->options(Lang::map(StorefrontComplaint::ISSUE_TYPES))->disabled()->dehydrated(false),
                    Textarea::make('details')->rows(6)->disabled()->dehydrated(false)->columnSpanFull(),
                ])
                ->columns(2),
            Section::make(__('Resolution'))
                ->icon('heroicon-o-check-circle')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->schema([
                    Select::make('status')->options(Lang::map(StorefrontComplaint::STATUSES))->required(),
                    TextInput::make('telegram_status')->label(__('Telegram delivery'))->disabled()->dehydrated(false)
                        ->formatStateUsing(fn (?string $state): string => __(StorefrontComplaint::TELEGRAM_STATUSES[$state] ?? (string) $state)),
                    Textarea::make('internal_note')->rows(4)->maxLength(3000)->columnSpanFull(),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return \App\Filament\Resources\StorefrontComplaints\Tables\StorefrontComplaintsTable::configure($table);
    }

    public static function canViewAny(): bool
    {
        return SchemaFacade::hasTable('storefront_complaints') && (Auth::user()?->canManageSettings() ?? false);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStorefrontComplaints::route('/'),
            'edit' => EditStorefrontComplaint::route('/{record}/edit'),
        ];
    }
}
