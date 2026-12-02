<?php

namespace App\Filament\Resources\WebsiteFormCaptures;

use App\Filament\Clusters\Crm;
use App\Filament\Concerns\HasGuardedNavigationBadge;
use App\Filament\Resources\Leads\LeadResource;
use App\Filament\Resources\WebsiteFormCaptures\Pages\ListWebsiteFormCaptures;
use App\Filament\Resources\WebsiteFormCaptures\Pages\ViewWebsiteFormCapture;
use App\Filament\Resources\WebsiteFormCaptures\Tables\WebsiteFormCapturesTable;
use App\Models\WebsiteFormCapture;
use App\Support\Lang;
use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Schema as SchemaFacade;

/**
 * Website forms that a visitor started and did not send (Noor Solar move). Staff ring the ones that "need follow-up",
 * turn them into leads, or close them. There is no Delete: the system removes old ones that are not leads by itself.
 */
class WebsiteFormCaptureResource extends Resource
{
    use HasGuardedNavigationBadge;

    protected static ?string $model = WebsiteFormCapture::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPencilSquare;

    protected static ?string $cluster = Crm::class;

    protected static ?int $navigationSort = 6;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationLabel(): string
    {
        return __('Unfinished forms');
    }

    public static function getModelLabel(): string
    {
        return __('Unfinished form');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Unfinished forms');
    }

    public static function canViewAny(): bool
    {
        return SchemaFacade::hasTable('website_form_captures') && (auth()->user()?->hasPermission('crm.view') ?? false);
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

    protected static function navigationBadge(): ?string
    {
        if (! static::canViewAny()) {
            return null;
        }

        $count = WebsiteFormCapture::query()
            ->where('status', WebsiteFormCapture::STATUS_ABANDONED)
            ->where('known_customer', false)
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Visitor'))
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('name')->label(__('Name'))->placeholder('-'),
                    TextEntry::make('phone')->label(__('Phone'))->placeholder('-')->copyable(),
                    TextEntry::make('email')->label(__('Email'))->placeholder('-')->copyable(),
                    TextEntry::make('location')->label(__('Place'))->placeholder('-'),
                ])
                ->columns(2),
            Section::make(__('What they were doing'))
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('form_id')
                        ->label(__('Form'))
                        ->badge()
                        ->formatStateUsing(fn (string $state): string => __(WebsiteFormCapture::FORMS[$state] ?? $state)),
                    TextEntry::make('product_name')->label(__('Product'))->placeholder('-'),
                    TextEntry::make('page_path')->label(__('Page'))->placeholder('-'),
                    TextEntry::make('locale')->label(__('Language'))->placeholder('-'),
                    TextEntry::make('utm_source')->label(__('Campaign source'))->placeholder('-'),
                    TextEntry::make('utm_medium')->label(__('Campaign medium'))->placeholder('-'),
                    TextEntry::make('utm_campaign')->label(__('Campaign name'))->placeholder('-'),
                    TextEntry::make('updated_at')->label(__('Last typed'))->dateTime(),
                ])
                ->columns(2),
            Section::make(__('Follow-up'))
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('status')
                        ->label(__('Status'))
                        ->badge()
                        ->formatStateUsing(fn (string $state): string => Lang::map(WebsiteFormCapture::STATUSES)[$state] ?? $state),
                    TextEntry::make('known_customer')
                        ->label(__('Already a lead or customer'))
                        ->formatStateUsing(fn ($state): string => $state ? __('Yes') : __('No')),
                    TextEntry::make('contacted_by')->label(__('Handled by'))->placeholder('-'),
                    TextEntry::make('lead.name')
                        ->label(__('Lead'))
                        ->placeholder('-')
                        ->url(fn (WebsiteFormCapture $record): ?string => $record->lead_id ? LeadResource::getUrl('view', ['record' => $record->lead_id]) : null),
                    TextEntry::make('note')->label(__('Note'))->placeholder('-')->columnSpanFull(),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return WebsiteFormCapturesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWebsiteFormCaptures::route('/'),
            'view' => ViewWebsiteFormCapture::route('/{record}'),
        ];
    }
}
