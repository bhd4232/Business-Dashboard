<?php

namespace App\Filament\Resources\StorefrontBlogComments;

use App\Filament\Clusters\Storefront;
use App\Filament\Concerns\ManagesWebsiteContent;
use App\Filament\Resources\StorefrontBlogComments\Pages\ListStorefrontBlogComments;
use App\Filament\Resources\StorefrontBlogComments\Pages\TrashedStorefrontBlogComments;
use App\Filament\Support\PhoneCardColumn;
use App\Models\StorefrontBlogComment;
use App\Support\Lang;
use App\Support\LocalTime;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Site → Website content → Blog comments (Noor Solar move, step 1b): the visitors' comments and replies on the blog
 * posts, sent through `POST /api/v1/storefront/blog/{slug}/comments`. A comment is shown on the website at once (as on
 * the Noor Solar website); staff hide it, put it back to waiting or approve it again here. Settings managers moderate,
 * a Super Admin deletes (Trash). Access is also answered in `Gate::before`.
 */
class StorefrontBlogCommentResource extends Resource
{
    use ManagesWebsiteContent;

    protected static ?string $model = StorefrontBlogComment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftEllipsis;

    protected static ?string $cluster = Storefront::class;

    // Right after the other website lists (Blog posts 10 … Partners 16).
    protected static ?int $navigationSort = 17;

    public static function getNavigationLabel(): string
    {
        return __('Blog comments');
    }

    public static function getModelLabel(): string
    {
        return __('Blog comment');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Blog comments');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function hasRecordTitle(): bool
    {
        return true;
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof StorefrontBlogComment ? $record->author_name : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['post', 'parent']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                PhoneCardColumn::make(fn (StorefrontBlogComment $record): array => [
                    'title' => $record->author_name,
                    'sub' => $record->post?->title,
                    'badge' => Lang::map(StorefrontBlogComment::STATUSES)[$record->status] ?? $record->status,
                    'badgeColor' => match ($record->status) { 'approved' => 'success', 'pending' => 'warning', default => 'gray' },
                    'aside' => LocalTime::date($record->created_at),
                    'body' => Str::limit((string) $record->content, 140),
                ]),
                TextColumn::make('author_name')
                    ->label(__('Name'))
                    ->searchable(['author_name', 'author_email', 'company_name'])
                    ->description(fn (StorefrontBlogComment $record): ?string => collect([$record->company_name, $record->author_email])->filter()->implode(' · ') ?: null),
                TextColumn::make('content')
                    ->label(__('Comment'))
                    ->searchable()
                    ->limit(100)
                    ->wrap()
                    ->description(fn (StorefrontBlogComment $record): ?string => $record->parent ? __('Reply to :name', ['name' => $record->parent->author_name]) : null),
                TextColumn::make('post.title')
                    ->label(__('Blog post'))
                    ->limit(40),
                TextColumn::make('likes_count')
                    ->label(__('Likes'))
                    ->sortable(),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Lang::map(StorefrontBlogComment::STATUSES)[$state] ?? (string) $state)
                    ->color(fn (?string $state): string => match ($state) {
                        StorefrontBlogComment::STATUS_APPROVED => 'success',
                        StorefrontBlogComment::STATUS_HIDDEN => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('created_at')
                    ->label(__('Submitted'))
                    ->since()
                    ->sortable(),
                static::companyColumn(),
            ])
            ->filters([
                SelectFilter::make('storefront_blog_post_id')
                    ->label(__('Blog post'))
                    ->relationship('post', 'title')
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label(__('Approve'))
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->button()
                    ->color('primary')
                    ->visible(fn (StorefrontBlogComment $record): bool => static::canEdit($record) && $record->status !== StorefrontBlogComment::STATUS_APPROVED)
                    ->action(fn (StorefrontBlogComment $record) => static::moderate($record, StorefrontBlogComment::STATUS_APPROVED)),
                ActionGroup::make([
                    Action::make('hide')
                        ->label(__('Hide'))
                        ->icon(Heroicon::OutlinedEyeSlash)
                        ->color('danger')
                        ->visible(fn (StorefrontBlogComment $record): bool => static::canEdit($record) && $record->status !== StorefrontBlogComment::STATUS_HIDDEN)
                        ->action(fn (StorefrontBlogComment $record) => static::moderate($record, StorefrontBlogComment::STATUS_HIDDEN)),
                    Action::make('markPending')
                        ->label(__('Wait for approval'))
                        ->icon(Heroicon::OutlinedClock)
                        ->visible(fn (StorefrontBlogComment $record): bool => static::canEdit($record) && $record->status !== StorefrontBlogComment::STATUS_PENDING)
                        ->action(fn (StorefrontBlogComment $record) => static::moderate($record, StorefrontBlogComment::STATUS_PENDING)),
                    DeleteAction::make(),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('approveSelected')
                        ->label(__('Approve selected'))
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->visible(fn (): bool => static::canViewAny())
                        ->action(function (Collection $records): void {
                            $records->each(fn (StorefrontBlogComment $record) => static::moderate($record, StorefrontBlogComment::STATUS_APPROVED));
                            Notification::make()->title(__('Saved'))->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('hideSelected')
                        ->label(__('Hide selected'))
                        ->icon(Heroicon::OutlinedEyeSlash)
                        ->color('danger')
                        ->visible(fn (): bool => static::canViewAny())
                        ->action(function (Collection $records): void {
                            $records->each(fn (StorefrontBlogComment $record) => static::moderate($record, StorefrontBlogComment::STATUS_HIDDEN));
                            Notification::make()->title(__('Saved'))->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading(__('No blog comments yet'));
    }

    public static function moderate(StorefrontBlogComment $record, string $status): void
    {
        abort_unless(static::canEdit($record) && array_key_exists($status, StorefrontBlogComment::STATUSES), 403);

        $record->update(['status' => $status]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStorefrontBlogComments::route('/'),
            'trash' => TrashedStorefrontBlogComments::route('/trash'),
        ];
    }
}
