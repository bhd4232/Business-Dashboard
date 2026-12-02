<?php

namespace App\Filament\Resources\StorefrontBlogComments;

use App\Filament\Clusters\Storefront;
use App\Filament\Resources\StorefrontBlogComments\Pages\ListStorefrontBlogComments;
use App\Models\StorefrontBlogComment;
use App\Support\Lang;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema as SchemaFacade;

/**
 * Site → Website content → Blog comments (Noor Solar move): what visitors wrote under the blog's articles. A comment is
 * shown on the website as soon as it is sent (the old website's rule); staff hide the ones that should not stay and
 * can show them again. There is no Delete and no Edit: a hidden comment is out of sight and kept.
 */
class StorefrontBlogCommentResource extends Resource
{
    protected static ?string $model = StorefrontBlogComment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleBottomCenterText;

    protected static ?string $cluster = Storefront::class;

    protected static ?int $navigationSort = 11;

    protected static ?string $recordTitleAttribute = 'author_name';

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

    public static function canViewAny(): bool
    {
        return SchemaFacade::hasTable('storefront_blog_comments') && (auth()->user()?->canManageSettings() ?? false);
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

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['post', 'parent']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('author_name')
                    ->label(__('Author'))
                    ->searchable()
                    ->description(fn (StorefrontBlogComment $record): string => collect([$record->company_name, $record->author_email])->filter()->implode(' · ')),
                TextColumn::make('content')
                    ->label(__('Comment'))
                    ->searchable()
                    ->limit(90)
                    ->wrap()
                    ->description(fn (StorefrontBlogComment $record): ?string => $record->parent_id ? __('A reply to :name', ['name' => $record->parent?->author_name ?? '?']) : null),
                TextColumn::make('post.title')
                    ->label(__('Article'))
                    ->limit(40)
                    ->toggleable(),
                TextColumn::make('likes_count')
                    ->label(__('Likes'))
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Lang::map(StorefrontBlogComment::STATUSES)[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        StorefrontBlogComment::STATUS_APPROVED => 'success',
                        StorefrontBlogComment::STATUS_PENDING => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('created_at')
                    ->label(__('Sent'))
                    ->since()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->options(Lang::map(StorefrontBlogComment::STATUSES)),
            ])
            ->recordActions([
                Action::make('hide')
                    ->label(__('Hide'))
                    ->icon(Heroicon::OutlinedEyeSlash)
                    ->color('gray')
                    ->visible(fn (StorefrontBlogComment $record): bool => $record->status !== StorefrontBlogComment::STATUS_HIDDEN && static::canModerate())
                    ->requiresConfirmation()
                    ->modalHeading(__('Hide this comment?'))
                    ->action(function (StorefrontBlogComment $record): void {
                        $record->forceFill(['status' => StorefrontBlogComment::STATUS_HIDDEN])->save();
                        Notification::make()->title(__('Comment hidden'))->success()->send();
                    }),
                Action::make('show')
                    ->label(__('Show on the website'))
                    ->icon(Heroicon::OutlinedEye)
                    ->color('primary')
                    ->visible(fn (StorefrontBlogComment $record): bool => $record->status !== StorefrontBlogComment::STATUS_APPROVED && static::canModerate())
                    ->action(function (StorefrontBlogComment $record): void {
                        $record->forceFill(['status' => StorefrontBlogComment::STATUS_APPROVED])->save();
                        Notification::make()->title(__('Comment shown'))->success()->send();
                    }),
            ]);
    }

    protected static function canModerate(): bool
    {
        return auth()->user()?->canManageSettings() ?? false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStorefrontBlogComments::route('/'),
        ];
    }
}
