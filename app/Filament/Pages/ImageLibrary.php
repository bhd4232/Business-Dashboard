<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\AiTools;
use App\Models\GeneratedImage;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\ImageGeneration\GeneratedImageAttacher;
use App\Services\ImageGeneration\ImageGovernanceService;
use App\Support\InfoTip;
use App\Support\Lang;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * 11_AI_TOOL_MENU_IMAGE_GENERATION_PLAN.md §11 Phase 4 — the searchable
 * generation library. Every image this company has generated, filterable by
 * context / status / who made it / whether it is favourited, a video
 * reference, or already attached to a record. A starred generation doubles
 * as a reusable prompt template — "Reuse prompt" opens the Image Generation
 * tool prefilled from that row (see ImageGeneration::mount()).
 *
 * Same permission as the tool itself (`ai_tools.image_generation`) — anyone
 * who can generate can browse the shared library. Company isolation is the
 * model's own CompanyScope; nothing here widens it.
 */
class ImageLibrary extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $cluster = AiTools::class;

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Image Library';

    protected static ?string $title = 'Image Library';

    protected string $view = 'filament.pages.image-library';

    public static function canAccess(): bool
    {
        return Auth::user()?->hasPermission('ai_tools.image_generation') ?? false;
    }

    public string $librarySearch = '';

    public ?string $libraryStatus = null;

    public ?string $libraryContext = null;

    public ?string $libraryKind = null;

    public bool $libraryFavorites = false;

    public bool $libraryVideoReferences = false;

    public ?string $libraryReview = null;

    public ?string $libraryAttached = null;

    public ?int $libraryUser = null;

    public function getTitle(): string|Htmlable
    {
        return __('Image Library');
    }

    public static function getNavigationLabel(): string
    {
        return __('Image Library');
    }

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading('Image Library', __('Browse generated images, reuse a prompt, or check review and video-reference state.'));
    }

    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-image-library-page'];
    }

    public function hasSelectedCompany(): bool
    {
        $context = app(CompanyContext::class);

        return $context->hasCompany() && ! $context->isAllCompanies();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => $this->baseQuery())
            ->defaultSort('created_at', 'desc')
            ->columns([
                ImageColumn::make('thumbnail')
                    ->label('')
                    ->state(fn (GeneratedImage $record): ?string => $record->outputUrls()[0] ?? null)
                    ->square()
                    ->size(56),
                TextColumn::make('prompt')
                    ->label(__('Prompt'))
                    ->wrap()
                    ->lineClamp(2)
                    ->limit(180)
                    ->searchable(['prompt', 'original_prompt'])
                    ->description(fn (GeneratedImage $record): ?string => $record->original_prompt
                        ? __('Enhanced from: :prompt', ['prompt' => \Illuminate\Support\Str::limit($record->original_prompt, 90)])
                        : null),
                TextColumn::make('context')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Lang::map(GeneratedImage::CONTEXTS)[$state ?? ''] ?? __('General'))
                    ->color('gray'),
                TextColumn::make('operation')
                    ->label(__('Kind'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Lang::map(GeneratedImage::OPERATIONS)[$state ?? ''] ?? 'Generated')
                    ->color(fn (?string $state): string => $state && $state !== GeneratedImage::OPERATION_GENERATE ? 'info' : 'gray')
                    ->toggleable(),
                TextColumn::make('provider_label')
                    ->label(__('Provider'))
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('user.name')
                    ->label(__('By'))
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('attached_to')
                    ->label(__('Attached to'))
                    ->state(fn (GeneratedImage $record): ?string => $record->linkedLabel())
                    ->placeholder('—')
                    ->toggleable(),
                IconColumn::make('is_favorite')
                    ->label(__('Favourite'))
                    ->boolean()
                    ->trueIcon(Heroicon::Star)
                    ->falseIcon(Heroicon::OutlinedStar)
                    ->sortable(),
                IconColumn::make('is_video_reference')
                    ->label(__('Video ref'))
                    ->boolean()
                    ->toggleable(),
                TextColumn::make('review_status')
                    ->label(__('Review'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Lang::map(GeneratedImage::REVIEW_STATUSES)[$state ?? ''] ?? __('No review needed'))
                    ->color(fn (?string $state): string => match ($state) {
                        GeneratedImage::REVIEW_PENDING => 'warning',
                        GeneratedImage::REVIEW_REJECTED => 'danger',
                        GeneratedImage::REVIEW_APPROVED => 'success',
                        default => 'gray',
                    })
                    ->toggleable(),
                TextColumn::make('estimated_cost')
                    ->label(__('Est. cost'))
                    ->numeric(decimalPlaces: 4)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => \Illuminate\Support\Str::headline((string) $state))
                    ->color(fn (?string $state): string => match ($state) {
                        GeneratedImage::STATUS_COMPLETED => 'success',
                        GeneratedImage::STATUS_FAILED => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('created_at')
                    ->label(__('Created'))
                    ->dateTime()
                    ->sortable(),
                ViewColumn::make('library_card')
                    ->view('filament.image-library.card')
                    ->label(''),
            ])
            ->filters([
                SelectFilter::make('context')
                    ->options(Lang::map(GeneratedImage::CONTEXTS)),
                SelectFilter::make('operation')
                    ->label(__('Kind'))
                    ->options(Lang::map(GeneratedImage::OPERATIONS)),
                SelectFilter::make('status')
                    ->options([
                        GeneratedImage::STATUS_COMPLETED => __('Completed'),
                        GeneratedImage::STATUS_PROCESSING => __('Processing'),
                        GeneratedImage::STATUS_QUEUED => __('Queued'),
                        GeneratedImage::STATUS_FAILED => __('Failed'),
                    ]),
                SelectFilter::make('user_id')
                    ->label(__('Created by'))
                    ->options(fn (): array => $this->creatorOptions()),
                SelectFilter::make('review_status')
                    ->label(__('Review'))
                    ->options(Lang::map(GeneratedImage::REVIEW_STATUSES)),
                TernaryFilter::make('is_favorite')
                    ->label(__('Favourites')),
                TernaryFilter::make('is_video_reference')
                    ->label(__('Video references')),
                TernaryFilter::make('attached')
                    ->label(__('Attached to a record'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('linked_id'),
                        false: fn (Builder $query): Builder => $query->whereNull('linked_id'),
                        blank: fn (Builder $query): Builder => $query,
                    ),
            ])
            ->recordActions([
                Action::make('reusePrompt')
                    ->label(__('Reuse prompt'))
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->url(fn (GeneratedImage $record): string => ImageGeneration::getUrl(['from' => $record->getKey()])),
                Action::make('toggleFavorite')
                    ->label(fn (GeneratedImage $record): string => $record->is_favorite ? __('Remove favourite') : __('Add to favourites'))
                    ->icon(fn (GeneratedImage $record): string => $record->is_favorite ? 'heroicon-o-star' : 'heroicon-s-star')
                    ->action(function (GeneratedImage $record): void {
                        $record->forceFill(['is_favorite' => ! $record->is_favorite])->save();

                        Notification::make()
                            ->title($record->is_favorite ? __('Added to favourites') : __('Removed from favourites'))
                            ->success()
                            ->send();
                    }),
                Action::make('markVideoReference')
                    ->label(__('Mark as video reference'))
                    ->icon(Heroicon::OutlinedFilm)
                    ->visible(fn (GeneratedImage $record): bool => ! $record->is_video_reference && $record->status === GeneratedImage::STATUS_COMPLETED && $record->isAttachable())
                    ->requiresConfirmation()
                    ->action(function (GeneratedImage $record): void {
                        app(GeneratedImageAttacher::class)->markAsVideoReference($record);

                        Notification::make()->title(__('Marked as a video reference'))->success()->send();
                    }),
                Action::make('approveReview')
                    ->label(__('Approve'))
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->visible(fn (GeneratedImage $record): bool => $this->canApprove($record))
                    ->requiresConfirmation()
                    ->modalDescription(__('Approve this image so its creator can attach it to a product or offer.'))
                    ->action(function (GeneratedImage $record): void {
                        app(ImageGovernanceService::class)->review($record, Auth::user(), approved: true);

                        Notification::make()->title(__('Image approved'))->success()->send();
                    }),
                Action::make('rejectReview')
                    ->label(__('Reject'))
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('danger')
                    ->visible(fn (GeneratedImage $record): bool => $this->canReview() && $record->review_status === GeneratedImage::REVIEW_PENDING)
                    ->schema([
                        Textarea::make('note')
                            ->label(__('Reason (shown to the creator)'))
                            ->rows(3)
                            ->maxLength(500),
                    ])
                    ->action(function (GeneratedImage $record, array $data): void {
                        app(ImageGovernanceService::class)->review($record, Auth::user(), approved: false, note: $data['note'] ?? null);

                        Notification::make()->title(__('Image rejected'))->success()->send();
                    }),
            ])
            ->emptyStateHeading(fn (): string => $this->hasLibraryFilters() ? __('No images match these filters') : __('No generations yet'))
            ->emptyStateDescription(fn (): string => $this->hasLibraryFilters()
                ? __('Try clearing the search or filters.')
                : __('Images you create in the Image Generation tool are collected here.'))
            ->emptyStateIcon(Heroicon::OutlinedPhoto);
    }

    public function canApprove(GeneratedImage $record): bool
    {
        return $this->canReview()
            && $record->review_status === GeneratedImage::REVIEW_PENDING
            && app(ImageGovernanceService::class)->mayApprove(app(CompanyContext::class)->company(), $record, Auth::user());
    }

    public function canReview(): bool
    {
        return Auth::user()?->hasPermission('ai_tools.image_generation.review') ?? false;
    }

    protected function baseQuery(): Builder
    {
        $query = GeneratedImage::query()
            ->where('tool', GeneratedImage::TOOL_IMAGE_GENERATION)
            ->with(['user', 'linked']);

        // The blade already hides the table unless one company is selected;
        // this keeps an all-companies super admin from ever reading across
        // companies even if the table renders.
        if (! $this->hasSelectedCompany()) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->when(filled($this->librarySearch), function (Builder $query): void {
                $term = '%'.trim($this->librarySearch).'%';

                $query->where(fn (Builder $query): Builder => $query
                    ->where('prompt', 'like', $term)
                    ->orWhere('original_prompt', 'like', $term));
            })
            ->when($this->libraryStatus === 'processing', fn (Builder $query): Builder => $query->whereIn('status', [GeneratedImage::STATUS_PROCESSING, GeneratedImage::STATUS_QUEUED]))
            ->when(filled($this->libraryStatus) && $this->libraryStatus !== 'processing', fn (Builder $query): Builder => $query->where('status', $this->libraryStatus))
            ->when($this->libraryContext, fn (Builder $query): Builder => $query->where('context', $this->libraryContext))
            ->when($this->libraryKind, fn (Builder $query): Builder => $query->where('operation', $this->libraryKind))
            ->when($this->libraryFavorites, fn (Builder $query): Builder => $query->where('is_favorite', true))
            ->when($this->libraryVideoReferences, fn (Builder $query): Builder => $query->where('is_video_reference', true))
            ->when($this->libraryReview, fn (Builder $query): Builder => $query->where('review_status', $this->libraryReview))
            ->when($this->libraryAttached === 'yes', fn (Builder $query): Builder => $query->whereNotNull('linked_id'))
            ->when($this->libraryAttached === 'no', fn (Builder $query): Builder => $query->whereNull('linked_id'))
            ->when($this->libraryUser, fn (Builder $query): Builder => $query->where('user_id', $this->libraryUser));
    }

    /** @return array{all:int, completed:int, processing:int, failed:int} */
    public function libraryStatusCounts(): array
    {
        if (! $this->hasSelectedCompany()) {
            return ['all' => 0, 'completed' => 0, 'processing' => 0, 'failed' => 0];
        }

        $counts = GeneratedImage::query()
            ->where('tool', GeneratedImage::TOOL_IMAGE_GENERATION)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'all' => (int) $counts->sum(),
            'completed' => (int) ($counts[GeneratedImage::STATUS_COMPLETED] ?? 0),
            'processing' => (int) (($counts[GeneratedImage::STATUS_PROCESSING] ?? 0) + ($counts[GeneratedImage::STATUS_QUEUED] ?? 0)),
            'failed' => (int) ($counts[GeneratedImage::STATUS_FAILED] ?? 0),
        ];
    }

    public function setLibraryStatus(?string $status): void
    {
        $this->libraryStatus = $status;
        $this->resetTable();
    }

    public function hasLibraryFilters(): bool
    {
        return filled($this->librarySearch)
            || $this->libraryStatus !== null
            || $this->libraryContext !== null
            || $this->libraryKind !== null
            || $this->libraryFavorites
            || $this->libraryVideoReferences
            || $this->libraryReview !== null
            || $this->libraryAttached !== null
            || $this->libraryUser !== null;
    }

    public function clearLibraryFilters(): void
    {
        $this->reset(
            'librarySearch',
            'libraryStatus',
            'libraryContext',
            'libraryKind',
            'libraryFavorites',
            'libraryVideoReferences',
            'libraryReview',
            'libraryAttached',
            'libraryUser',
        );
        $this->resetTable();
    }

    /** @return array<int, string> */
    public function creatorOptions(): array
    {
        if (! $this->hasSelectedCompany()) {
            return [];
        }

        $userIds = GeneratedImage::query()
            ->whereNotNull('user_id')
            ->distinct()
            ->pluck('user_id');

        return User::query()
            ->whereIn('id', $userIds)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }
}
