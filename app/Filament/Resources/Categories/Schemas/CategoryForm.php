<?php

namespace App\Filament\Resources\Categories\Schemas;

use App\Filament\Concerns\OptimizesUploadedImages;
use App\Filament\Concerns\SelectableFromMediaHub;
use App\Filament\Forms\BanglaCompanion;
use App\Filament\Forms\Components\CategoryIconPicker;
use App\Support\CompanyMedia;
use App\Support\CompanyScopedUnique;
use App\Support\StorefrontCategoryIcons;
use Filament\Forms\Components\FileUpload;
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
                        ->validationMessages(['unique' => __('This is already used, possibly by an item in Trash. Use another one, or restore or permanently delete the one in Trash.')]),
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
                ])->columns(['default' => 1, 'md' => 2]),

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
            ->dehydrateStateUsing(fn (?string $state): ?string => StorefrontCategoryIcons::normalize($state))
            ->infoTip(__('Used when no category image is uploaded. Leave empty to show the first letter of the category name.'))
            ->columnSpanFull();
    }
}
