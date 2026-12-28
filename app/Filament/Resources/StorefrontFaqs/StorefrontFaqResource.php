<?php

namespace App\Filament\Resources\StorefrontFaqs;

use App\Filament\Clusters\Storefront;
use App\Filament\Concerns\ManagesWebsiteContent;
use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontFaqs\Pages\CreateStorefrontFaq;
use App\Filament\Resources\StorefrontFaqs\Pages\EditStorefrontFaq;
use App\Filament\Resources\StorefrontFaqs\Pages\ListStorefrontFaqs;
use App\Filament\Resources\StorefrontFaqs\Pages\TrashedStorefrontFaqs;
use App\Filament\Support\PhoneCardColumn;
use App\Models\StorefrontFaq;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/**
 * Site → Website content → FAQ (Noor Solar move, step 5a): the questions and answers of the Next.js website's FAQ,
 * served by `GET /api/v1/storefront/faqs`. Not the support chat's keyword answers (CRM → FAQ), which are never shown
 * on a page.
 */
class StorefrontFaqResource extends Resource
{
    use ManagesWebsiteContent;

    protected static ?string $model = StorefrontFaq::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQuestionMarkCircle;

    protected static ?string $cluster = Storefront::class;

    protected static ?int $navigationSort = 13;

    protected static ?string $recordTitleAttribute = 'question';

    public static function getNavigationLabel(): string
    {
        return __('FAQ');
    }

    public static function getModelLabel(): string
    {
        return __('Question');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Questions');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Question and answer'))
                ->columnSpanFull()
                ->infoTip(__('A question visitors ask often, with its answer. The website lists them on its FAQ section and tells search engines about them.'))
                ->schema([
                    static::companyField(__('question')),
                    ...static::listingFields(),
                    ...BanglaCompanion::pair(
                        TextInput::make('question')
                            ->label(__('Question'))
                            ->required()
                            ->maxLength(500)
                            ->columnSpanFull(),
                        'question',
                    ),
                    ...BanglaCompanion::pair(
                        Textarea::make('answer')
                            ->label(__('Answer text'))
                            ->required()
                            ->rows(5)
                            ->maxLength(3000)
                            ->columnSpanFull(),
                        'answer',
                    ),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                PhoneCardColumn::make(fn (StorefrontFaq $record): array => [
                    'title' => $record->question,
                    'badge' => $record->is_active ? null : __('Inactive'),
                    'body' => Str::limit(strip_tags((string) $record->answer), 140),
                ]),
                TextColumn::make('question')
                    ->label(__('Question'))
                    ->searchable()
                    ->limit(80)
                    ->sortable(),
                TextColumn::make('answer')
                    ->label(__('Answer text'))
                    ->limit(60)
                    ->toggleable(),
                static::companyColumn(),
                static::activeColumn(),
                static::sortOrderColumn(),
            ])
            ->defaultSort('sort_order')
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStorefrontFaqs::route('/'),
            'trash' => TrashedStorefrontFaqs::route('/trash'),
            'create' => CreateStorefrontFaq::route('/create'),
            'edit' => EditStorefrontFaq::route('/{record}/edit'),
        ];
    }
}
