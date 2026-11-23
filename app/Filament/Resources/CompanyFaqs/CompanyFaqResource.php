<?php

namespace App\Filament\Resources\CompanyFaqs;

use App\Filament\Clusters\Crm;
use App\Filament\Concerns\TrashFollowsDelete;
use App\Filament\Resources\CompanyFaqs\Pages\CreateCompanyFaq;
use App\Filament\Resources\CompanyFaqs\Pages\EditCompanyFaq;
use App\Filament\Resources\CompanyFaqs\Pages\ListCompanyFaqs;
use App\Filament\Resources\CompanyFaqs\Pages\TrashedCompanyFaqs;
use App\Models\CompanyFaq;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class CompanyFaqResource extends Resource
{
    use TrashFollowsDelete;

    protected static ?string $model = CompanyFaq::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQuestionMarkCircle;

    protected static ?string $cluster = Crm::class;

    protected static ?int $navigationSort = 5;

    protected static ?string $recordTitleAttribute = 'question';

    public static function getNavigationLabel(): string
    {
        return __('FAQs');
    }

    public static function getModelLabel(): string
    {
        return __('FAQ');
    }

    public static function getPluralModelLabel(): string
    {
        return __('FAQs');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('FAQ'))
                ->icon('heroicon-o-question-mark-circle')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->schema([
                    TextInput::make('question')
                        ->label(__('Question'))
                        ->required()
                        ->maxLength(255),
                    Toggle::make('is_active')
                        ->label(__('Active'))
                        ->default(true),
                    Textarea::make('answer')
                        ->label(__('Answer'))
                        ->required()
                        ->rows(3)
                        ->infoTip(__('Sent to the customer exactly as written when this FAQ matches.'))
                        ->columnSpanFull(),
                ])
                ->columns(['default' => 1, 'md' => 2]),

            Section::make(__('Matching'))
                ->icon('heroicon-o-tag')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->schema([
                    TextInput::make('keywords')
                        ->label(__('Keywords'))
                        ->maxLength(255)
                        ->placeholder(__('ডেলিভারি, delivery charge, কত দিন'))
                        ->infoTip(__('Comma-separated trigger words. If a customer message contains one, this answer is sent instantly (no AI call).'))
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('question')
                ->label(__('Question'))
                ->searchable()
                ->sortable()
                ->description(fn (CompanyFaq $record): ?string => filled($record->answer)
                    ? Str::limit((string) $record->answer, 90)
                    : null),
            TextColumn::make('keywords')
                ->label(__('Keywords'))
                ->placeholder('—')
                ->limit(60)
                ->wrap(),
            TextColumn::make('is_active')
                ->label(__('Active'))
                ->badge()
                ->formatStateUsing(fn (bool $state): string => $state ? __('Active') : __('Inactive'))
                ->color(fn (bool $state): string => $state ? 'success' : 'gray')
                ->sortable(),
            TextColumn::make('updated_at')
                ->label(__('Updated'))
                ->since()
                ->sortable(),

            ViewColumn::make('phone_card')
                ->view('filament.company-faqs.list-card')
                ->label('')
                ->hiddenFrom('md')
                ->extraAttributes(['class' => 'zz-faq-card-cell']),
        ])
            ->filters([
                TernaryFilter::make('is_active')->label(__('Active status')),
            ])
            ->defaultSort('updated_at', 'desc')
            ->recordActions([
                EditAction::make()
                    ->button()
                    ->color('primary'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading(__('No FAQs yet'))
            ->emptyStateDescription(__('Add the questions your team and storefront answer most often.'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCompanyFaqs::route('/'),
            'trash' => TrashedCompanyFaqs::route('/trash'),
            'create' => CreateCompanyFaq::route('/create'),
            'edit' => EditCompanyFaq::route('/{record}/edit'),
        ];
    }
}
