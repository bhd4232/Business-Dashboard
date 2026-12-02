<?php

namespace App\Filament\Resources\StorefrontBlogPosts;

use App\Filament\Clusters\Storefront;
use App\Filament\Concerns\ManagesWebsiteContent;
use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontBlogPosts\Pages\CreateStorefrontBlogPost;
use App\Filament\Resources\StorefrontBlogPosts\Pages\EditStorefrontBlogPost;
use App\Filament\Resources\StorefrontBlogPosts\Pages\ListStorefrontBlogPosts;
use App\Filament\Resources\StorefrontBlogPosts\Pages\TrashedStorefrontBlogPosts;
use App\Models\StorefrontBlogPost;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/**
 * Site → Website content → Blog posts (Noor Solar move, step 5c): the articles of the Next.js website's blog, served by
 * `GET /api/v1/storefront/blog` and `/blog/{slug}`. The text is Markdown, and the daily article files are published
 * through `POST /api/v1/blog/articles`.
 */
class StorefrontBlogPostResource extends Resource
{
    use ManagesWebsiteContent;

    protected static ?string $model = StorefrontBlogPost::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    protected static ?string $cluster = Storefront::class;

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'title';

    public static function getNavigationLabel(): string
    {
        return __('Blog posts');
    }

    public static function getModelLabel(): string
    {
        return __('Blog post');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Blog posts');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Blog post'))
                ->columnSpanFull()
                ->infoTip(__('An article of the website\'s blog. The text is written in Markdown: ## for a heading, ** around bold words, - for a list, and a line of | for a table.'))
                ->schema([
                    static::companyField(__('blog post')),
                    ...BanglaCompanion::pair(
                        TextInput::make('title')
                            ->label(__('Title'))
                            ->required()
                            ->maxLength(200)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (Get $get, Set $set, ?string $state, string $operation): void {
                                if ($operation === 'create' && blank($get('slug')) && filled($state)) {
                                    $set('slug', Str::of($state)->slug()->limit(200, '')->toString());
                                }
                            })
                            ->columnSpanFull(),
                        'title',
                    ),
                    static::slugField('storefront_blog_posts', 200, __('The address of the article: /blog/your-slug. English letters, numbers and hyphens only. Changing it later breaks links already shared.')),
                    ...BanglaCompanion::pair(
                        Textarea::make('excerpt')
                            ->label(__('Short summary'))
                            ->rows(3)
                            ->maxLength(500)
                            ->infoTip(__('Two or three sentences shown on the blog list and under the title.'))
                            ->columnSpanFull(),
                        'excerpt',
                    ),
                    ...BanglaCompanion::pair(
                        MarkdownEditor::make('content')
                            ->label(__('Article text'))
                            ->required()
                            ->minLength(10)
                            ->toolbarButtons(BanglaCompanion::markdownToolbar())
                            ->minHeight('24rem')
                            ->columnSpanFull(),
                        'content',
                    ),
                    static::pictureUpload('cover_image', __('Cover picture'), 'storefront/blog', __('The big picture at the top of the article and on its card in the blog list.'))
                        ->columnSpanFull(),
                    ...BanglaCompanion::pair(
                        TextInput::make('cover_alt')
                            ->label(__('Cover picture description'))
                            ->maxLength(255)
                            ->infoTip(__('What the picture shows, for people who cannot see it. When empty, the title is used.'))
                            ->columnSpanFull(),
                        'cover_alt',
                    ),
                    ...BanglaCompanion::pair(
                        TextInput::make('tags')
                            ->label(__('Tags'))
                            ->maxLength(200)
                            ->infoTip(__('Separate tags with commas, for example "inverters, B2B". Visitors can list the articles of one tag.'))
                            ->columnSpanFull(),
                        'tags',
                    ),
                    TextInput::make('author_name')
                        ->label(__('Author'))
                        ->maxLength(100)
                        ->infoTip(__('Shown under the title. When empty, the website prints its own default author.'))
                        ->columnSpanFull(),
                ])
                ->columns(2),
            Section::make(__('Search engines'))
                ->columnSpanFull()
                ->infoTip(__('What Google shows for this article. When a box is empty, the title and the short summary are used.'))
                ->schema([
                    ...BanglaCompanion::pair(
                        TextInput::make('meta_title')
                            ->label(__('SEO title'))
                            ->maxLength(200)
                            ->columnSpanFull(),
                        'meta_title',
                    ),
                    ...BanglaCompanion::pair(
                        Textarea::make('meta_description')
                            ->label(__('SEO description'))
                            ->rows(2)
                            ->maxLength(300)
                            ->columnSpanFull(),
                        'meta_description',
                    ),
                ])
                ->columns(2)
                ->collapsible(),
            Section::make(__('Publishing'))
                ->columnSpanFull()
                ->schema([
                    Toggle::make('is_published')
                        ->label(__('Published'))
                        ->default(false)
                        ->infoTip(__('Turn on to show the article on the website. A draft is only visible here.')),
                    DateTimePicker::make('published_at')
                        ->label(__('Publish date'))
                        ->seconds(false)
                        ->infoTip(__('The date the website prints on the article. When empty, the time you publish is used. A date in the future schedules the article: it appears on the website from that moment.')),
                    TextInput::make('likes_count')
                        ->label(__('Likes'))
                        ->disabled()
                        ->dehydrated(false)
                        ->visibleOn('edit')
                        ->infoTip(__('How many visitors liked the article on the website. It counts by itself.')),
                    TextInput::make('views_count')
                        ->label(__('Views'))
                        ->disabled()
                        ->dehydrated(false)
                        ->visibleOn('edit')
                        ->infoTip(__('How many times the article was opened on the website. It counts by itself.')),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')
                    ->label(__('Title'))
                    ->searchable()
                    ->limit(70)
                    ->sortable(),
                IconColumn::make('is_published')
                    ->label(__('Published'))
                    ->boolean()
                    ->sortable(),
                TextColumn::make('published_at')
                    ->label(__('Publish date'))
                    ->date()
                    ->sortable()
                    ->description(fn (StorefrontBlogPost $record): ?string => $record->isScheduled() ? __('Scheduled: appears on the website on this date') : null),
                TextColumn::make('likes_count')
                    ->label(__('Likes'))
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('views_count')
                    ->label(__('Views'))
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('tags')
                    ->label(__('Tags'))
                    ->limit(40)
                    ->toggleable(),
                TextColumn::make('author_name')
                    ->label(__('Author'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('slug')
                    ->label(__('Slug'))
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                static::companyColumn(),
            ])
            ->defaultSort('published_at', 'desc')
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
            'index' => ListStorefrontBlogPosts::route('/'),
            'trash' => TrashedStorefrontBlogPosts::route('/trash'),
            'create' => CreateStorefrontBlogPost::route('/create'),
            'edit' => EditStorefrontBlogPost::route('/{record}/edit'),
        ];
    }
}
