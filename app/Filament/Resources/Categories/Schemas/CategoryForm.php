<?php

namespace App\Filament\Resources\Categories\Schemas;

use App\Filament\Concerns\OptimizesUploadedImages;
use App\Filament\Concerns\SelectableFromMediaHub;
use App\Filament\Forms\BanglaCompanion;
use App\Filament\Forms\Components\CategoryIconPicker;
use App\Models\Category;
use App\Support\CompanyMedia;
use App\Support\CompanyScopedUnique;
use App\Support\StorefrontCategoryIcons;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CategoryForm
{
    use OptimizesUploadedImages;
    use SelectableFromMediaHub;

    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Product category'))
                ->icon('heroicon-o-tag')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->schema([
                    ...BanglaCompanion::pair(
                        TextInput::make('name')
                            ->label(__('Name'))
                            ->required(),
                        'name',
                    ),
                    TextInput::make('slug')
                        ->label(__('Slug'))
                        ->required()
                        // A category in Trash still holds its slug, so Restore never collides.
                        ->unique(ignoreRecord: true, modifyRuleUsing: CompanyScopedUnique::rule())
                        ->validationMessages(['unique' => __('This is already used, possibly by an item in Trash. Use another one, or restore or permanently delete the one in Trash.')])
                        ->infoTip(__('The category page\'s address on the website, for example /category/solar-fan. Changing it breaks old links and Google results to this category unless a redirect from the old address is added on the website.')),
                    ...BanglaCompanion::pair(
                        TextInput::make('tagline')
                            ->label(__('Tagline'))
                            ->maxLength(80)
                            ->infoTip(__('A short line (for example "Earbuds · TWS · Headsets") shown under the category name on the Next.js website\'s category cards.'))
                            ->columnSpanFull(),
                        'tagline',
                    ),
                    Toggle::make('is_active')
                        ->label(__('Active'))
                        ->required(),
                    self::parentField(),
                ])->columns(['default' => 1, 'md' => 2]),

            // Tasneem move, step 2a: the short fact and the labels a machine category's card shows on the website.
            Section::make(__('Website card details'))
                ->icon('heroicon-o-rectangle-stack')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->infoTip(__('Optional. A short fact and a few labels the Next.js website can print on the category card. Leave them empty when the website does not use them.'))
                ->schema([
                    ...BanglaCompanion::pair(
                        TextInput::make('key_fact')
                            ->label(__('Key fact'))
                            ->maxLength(120)
                            ->infoTip(__('One short fact about the category, for example the usual gauge range "18G – 32G".'))
                            ->columnSpanFull(),
                        'key_fact',
                    ),
                    ...BanglaCompanion::pair(
                        Textarea::make('tags')
                            ->label(__('Labels'))
                            ->rows(2)
                            ->maxLength(1000)
                            ->infoTip(__('Short labels separated by commas, for example what the machines are used for: "T-shirts, Polo shirts, Sportswear".'))
                            ->columnSpanFull(),
                        'tags',
                    ),
                ])
                ->collapsible()
                ->collapsed(),

            Section::make(__('Description'))
                ->icon('heroicon-o-document-text')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->schema([
                    ...BanglaCompanion::pair(
                        Textarea::make('description')
                            ->label(__('Description'))
                            ->rows(4)
                            ->columnSpanFull(),
                        'description',
                    ),
                ]),

            Section::make(__('Category media'))
                ->icon('heroicon-o-photo')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->schema(self::mediaFields()),
        ]);
    }

    /**
     * The category this one sits under: a main category or a sub-category, up to three levels in all
     * (Category::MAX_DEPTH, owner decision 2026-12-18), never the category itself or one of its own sub-categories.
     */
    public static function parentField(): Select
    {
        return Select::make('parent_id')
            ->label(__('Parent category'))
            ->options(fn (?Category $record): array => Category::parentOptions($record))
            ->rule(fn (?Category $record): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($record): void {
                if (blank($value)) {
                    return;
                }

                if (! array_key_exists((int) $value, Category::parentOptions($record))) {
                    $fail(__('This category cannot go there: categories go at most three levels deep, and never under one of their own sub-categories.'));
                }
            })
            ->searchable()
            ->placeholder(__('None (top level)'))
            ->infoTip(__('Put this category under another one, for example "Fan" under "Gadgets", and "Solar fan" under "Fan". Categories go at most three levels deep. Leave it empty for a main category.'));
    }

    public static function mediaFields(): array
    {
        return [self::imageField(), self::iconField()];
    }

    public static function imageField(): FileUpload
    {
        return FileUpload::make('image')
            ->label(__('Category image'))
            ->infoTip(__('Recommended: square, at least 400×400px. The image is automatically compressed to WebP and takes priority over the selected icon.'))
            ->image()
            ->maxSize(1024)
            ->tap(static::browserCompactImagePrecompression())
            ->disk(fn (): string => CompanyMedia::publicDiskName())
            ->directory(fn ($record): string => CompanyMedia::publicDirectory('categories', $record))
            ->fetchFileInformation(false)
            ->getUploadedFileUsing(CompanyMedia::publicFileMetadataCallback())
            ->getOpenableFileUrlUsing(CompanyMedia::publicFileUrlCallback())
            ->getDownloadableFileUrlUsing(CompanyMedia::publicFileUrlCallback())
            ->disabled(fn ($record): bool => ! CompanyMedia::canResolve($record))
            ->imageEditor()
            ->saveUploadedFileUsing(static::optimizeCompactImageUpload())
            ->hintAction(static::selectFromMediaHubAction())
            ->downloadable()
            ->openable()
            ->columnSpanFull();
    }

    public static function iconField(): CategoryIconPicker
    {
        return CategoryIconPicker::make('icon')
            ->label(__('Category icon'))
            ->live()
            ->dehydrateStateUsing(fn (?string $state): ?string => StorefrontCategoryIcons::normalizeStored($state))
            ->infoTip(__('Used when no category image is uploaded. Leave empty to show the first letter of the category name. In the icon list you can also type the name of one of the Next.js website\'s own icons (sf-wind, sf-headphones …): the website draws it, and the reseller (Blade) store shows a tag icon instead.'))
            ->columnSpanFull();
    }
}
