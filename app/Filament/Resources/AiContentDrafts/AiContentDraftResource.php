<?php

namespace App\Filament\Resources\AiContentDrafts;

use App\Filament\Clusters\AiTools;
use App\Filament\Concerns\TrashFollowsDelete;
use App\Filament\Pages\CreateMetaAdCampaign;
use App\Filament\Resources\AiContentDrafts\Pages\ListAiContentDrafts;
use App\Filament\Resources\AiContentDrafts\Pages\TrashedAiContentDrafts;
use App\Models\AiContentDraft;
use App\Models\GeneratedImage;
use App\Models\Product;
use App\Services\Ai\AiWritingStyle;
use App\Services\Ai\ProductImageDrafter;
use App\Services\CompanyContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Content Creation (AI Tools): drafts written by AI, each checked and approved by a person, then turned into a
 * picture and a paused ad one step at a time. Nothing here publishes or spends ad money.
 */
class AiContentDraftResource extends Resource
{
    use TrashFollowsDelete;

    protected static ?string $model = AiContentDraft::class;

    protected static ?string $slug = 'content';

    protected static ?string $cluster = AiTools::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?int $navigationSort = 3;

    public static function getNavigationLabel(): string
    {
        return __('Content Creation');
    }

    public static function getModelLabel(): string
    {
        return __('Draft');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Content Creation');
    }

    public static function hasRecordTitle(): bool
    {
        return true;
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof AiContentDraft
            ? __(AiContentDraft::TYPES[$record->type] ?? $record->type).' #'.$record->getKey()
            : static::getModelLabel();
    }

    private static function allowed(): bool
    {
        return Auth::user()?->hasPermission('ai_tools.content_creation') ?? false;
    }

    public static function canAccess(): bool
    {
        return self::allowed();
    }

    public static function canViewAny(): bool
    {
        return self::allowed();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return self::allowed();
    }

    public static function canDelete(Model $record): bool
    {
        return self::allowed();
    }

    public static function canDeleteAny(): bool
    {
        return self::allowed();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['product', 'user', 'generatedImage']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('type')
                    ->label(__('What'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __(AiContentDraft::TYPES[$state] ?? $state))
                    ->description(fn (AiContentDraft $record): ?string => $record->product?->name),
                TextColumn::make('content')
                    ->label(__('Text'))
                    ->wrap()
                    ->lineClamp(4)
                    ->limit(400)
                    ->searchable(['content', 'headline'])
                    ->description(fn (AiContentDraft $record): ?string => $record->headline, position: 'above')
                    ->copyable()
                    ->copyableState(fn (AiContentDraft $record): string => trim($record->headline."\n\n".$record->content))
                    ->copyMessage(__('Copied')),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __(AiContentDraft::STATUSES[$state] ?? $state))
                    ->color(fn (string $state): string => $state === AiContentDraft::STATUS_APPROVED ? 'success' : 'gray'),
                TextColumn::make('next_step')
                    ->label(__('Next step'))
                    ->state(fn (AiContentDraft $record): string => self::nextStep($record))
                    ->wrap(),
                TextColumn::make('language')
                    ->label(__('Language'))
                    ->formatStateUsing(fn (string $state): string => __(AiWritingStyle::LANGUAGES[$state] ?? $state))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('user.name')
                    ->label(__('Written for'))
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label(__('Created'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label(__('What'))
                    ->options(fn (): array => array_map(__(...), AiContentDraft::TYPES)),
                SelectFilter::make('status')
                    ->label(__('Status'))
                    ->options(fn (): array => array_map(__(...), AiContentDraft::STATUSES)),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label(__('Approve'))
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->visible(fn (AiContentDraft $record): bool => ! $record->isApproved() && ! $record->trashed() && self::allowed())
                    ->action(function (AiContentDraft $record): void {
                        $record->approve(Auth::user());

                        Notification::make()->title(__('Text approved'))->success()->send();
                    }),
                Action::make('makePicture')
                    ->label(__('Make a picture'))
                    ->icon(Heroicon::OutlinedPhoto)
                    ->visible(fn (AiContentDraft $record): bool => self::canMakePicture($record))
                    ->requiresConfirmation()
                    ->modalDescription(__('The AI makes one picture of this product. This uses your image provider and may cost money. The picture goes to the Image Library; nothing is added to the product by itself.'))
                    ->action(function (AiContentDraft $record): void {
                        $user = Auth::user();

                        // The draft's own company, also when a Super Admin looks at all companies at once.
                        [$image, $problem] = app(CompanyContext::class)->within($record->company, function () use ($record, $user): array {
                            $drafter = app(ProductImageDrafter::class);
                            $problem = $drafter->problem($record->company, $user);

                            return [$problem === null ? $drafter->queue($record->company, $record->product, $user) : null, $problem];
                        });

                        if ($image === null) {
                            Notification::make()
                                ->title(__('The picture was not started'))
                                ->body($problem ?? __('You have used your monthly image allowance for this company. It resets on the 1st.'))
                                ->danger()
                                ->send();

                            return;
                        }

                        $record->forceFill(['generated_image_id' => $image->getKey()])->save();

                        Notification::make()
                            ->title(__('Generation started'))
                            ->body(__('You will be notified when the picture is ready. Find it in the Image Library.'))
                            ->success()
                            ->send();
                    }),
                Action::make('createAd')
                    ->label(__('Create ad'))
                    ->icon(Heroicon::OutlinedMegaphone)
                    ->visible(fn (AiContentDraft $record): bool => $record->isApproved() && ! $record->trashed()
                        && in_array($record->type, [AiContentDraft::TYPE_CAPTION, AiContentDraft::TYPE_AD_COPY], true)
                        && CreateMetaAdCampaign::canAccess())
                    // A draft written from notes alone can still go to the ad page, where the product is picked.
                    ->disabled(fn (AiContentDraft $record): bool => self::productWithoutPhoto($record))
                    ->tooltip(fn (AiContentDraft $record): ?string => self::productWithoutPhoto($record) ? __('An ad needs a product with a photo.') : null)
                    ->url(fn (AiContentDraft $record): string => CreateMetaAdCampaign::getUrl(['draftId' => $record->getKey()])),
                EditAction::make()
                    ->schema([
                        TextInput::make('headline')
                            ->label(__('Headline'))
                            ->maxLength(255)
                            ->visible(fn (?AiContentDraft $record): bool => $record?->type === AiContentDraft::TYPE_AD_COPY),
                        Textarea::make('content')
                            ->label(__('Text'))
                            ->required()
                            ->rows(10)
                            ->maxLength(5000),
                    ])
                    ->visible(fn (AiContentDraft $record): bool => ! $record->trashed() && self::allowed()),
                DeleteAction::make()
                    ->visible(fn (AiContentDraft $record): bool => ! $record->trashed() && self::allowed()),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading(__('No drafts yet'))
            ->emptyStateDescription(__('Press "Write drafts" to make your first one.'))
            ->emptyStateIcon(Heroicon::OutlinedDocumentText);
    }

    private static function productWithoutPhoto(AiContentDraft $draft): bool
    {
        return $draft->product !== null && blank($draft->product->image);
    }

    /** The single next thing a person does with this draft. */
    public static function nextStep(AiContentDraft $draft): string
    {
        if (! $draft->isApproved()) {
            return __('Read it, change it if needed, then approve it');
        }

        if (! in_array($draft->type, [AiContentDraft::TYPE_CAPTION, AiContentDraft::TYPE_AD_COPY], true)) {
            return __('Copy the text to where you need it');
        }

        $image = $draft->generatedImage;

        if ($image === null) {
            return self::productWithoutPhoto($draft)
                ? __('Make a picture, or add a product photo')
                : __('Copy the text, or create the ad');
        }

        $attached = $image->linked_type === (new Product)->getMorphClass() && (int) $image->linked_id === (int) $draft->product_id;

        return match (true) {
            in_array($image->status, [GeneratedImage::STATUS_QUEUED, GeneratedImage::STATUS_PROCESSING], true) => __('The picture is being made'),
            $image->status === GeneratedImage::STATUS_FAILED => __('The picture failed: make it again'),
            $image->review_status === GeneratedImage::REVIEW_PENDING => __('The picture is waiting for review'),
            $image->review_status === GeneratedImage::REVIEW_REJECTED => __('The picture was rejected: make another'),
            $attached && filled($draft->product?->image) => __('Copy the text, or create the ad'),
            default => __('To use the new picture, set it as the product\'s featured image in the Image Library'),
        };
    }

    public static function canMakePicture(AiContentDraft $draft): bool
    {
        if (! $draft->isApproved() || $draft->trashed() || $draft->product === null || $draft->product->trashed()
            || ! in_array($draft->type, [AiContentDraft::TYPE_CAPTION, AiContentDraft::TYPE_AD_COPY], true)
            || ! (Auth::user()?->hasPermission('ai_tools.image_generation') ?? false)) {
            return false;
        }

        $image = $draft->generatedImage;

        return $image === null
            || $image->status === GeneratedImage::STATUS_FAILED
            || $image->review_status === GeneratedImage::REVIEW_REJECTED;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAiContentDrafts::route('/'),
            'trash' => TrashedAiContentDrafts::route('/trash'),
        ];
    }
}
