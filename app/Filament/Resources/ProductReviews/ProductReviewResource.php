<?php

namespace App\Filament\Resources\ProductReviews;

use App\Filament\Clusters\Storefront;
use App\Filament\Concerns\TrashFollowsDelete;
use App\Filament\Resources\ProductReviews\Pages\ListProductReviews;
use App\Filament\Resources\ProductReviews\Pages\TrashedProductReviews;
use App\Models\ProductReview;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use App\Support\Lang;

class ProductReviewResource extends Resource
{
    use TrashFollowsDelete;

    protected static ?string $model = ProductReview::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static ?string $cluster = Storefront::class;

    protected static ?int $navigationSort = 5;

    protected static ?string $recordTitleAttribute = 'customer_name';

    public static function getNavigationLabel(): string
    {
        return __('Reviews');
    }

    public static function getModelLabel(): string
    {
        return __('Product review');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Product Reviews');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['product', 'order']))
            ->columns([
                TextColumn::make('product.name')
                    ->label(__('Product'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('customer_name')
                    ->label(__('Customer'))
                    ->searchable()
                    // The order number (shop reviews) and the reviewer's role and company (website reviews, Noor Solar move).
                    ->description(fn (ProductReview $record): ?string => collect([
                        collect([$record->author_role, $record->company_name])->filter()->implode(', ') ?: null,
                        $record->order?->order_number ? __('Order').' #'.$record->order->order_number : null,
                    ])->filter()->implode(' · ') ?: null),
                TextColumn::make('title')
                    ->label(__('Review title'))
                    ->limit(40)
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('rating')
                    ->label(__('Rating'))
                    ->formatStateUsing(fn (int $state): string => str_repeat('★', $state).str_repeat('☆', 5 - $state))
                    ->color('warning')
                    ->sortable(),
                TextColumn::make('comment')
                    ->label(__('Comment'))
                    ->limit(80)
                    ->placeholder('—')
                    ->wrap(),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Lang::map(ProductReview::STATUSES)[$state] ?? (string) $state)
                    ->color(fn (?string $state): string => match ($state) {
                        ProductReview::STATUS_APPROVED => 'success',
                        ProductReview::STATUS_REJECTED => 'danger',
                        default => 'warning',
                    })
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label(__('Submitted'))
                    ->since()
                    ->sortable(),

                ViewColumn::make('phone_card')
                    ->view('filament.product-reviews.list-card')
                    ->label('')
                    ->hiddenFrom('md')
                    ->extraAttributes(['class' => 'zz-review-card-cell']),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Status'))
                    ->options(Lang::map(ProductReview::STATUSES)),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                Action::make('approve')
                    ->label(__('Approve'))
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('primary')
                    ->button()
                    ->visible(fn (ProductReview $record): bool => $record->status !== ProductReview::STATUS_APPROVED)
                    ->action(fn (ProductReview $record) => $record->update(['status' => ProductReview::STATUS_APPROVED])),
                ActionGroup::make([
                    Action::make('reject')
                        ->label(__('Reject'))
                        ->icon(Heroicon::OutlinedXCircle)
                        ->color('danger')
                        ->visible(fn (ProductReview $record): bool => $record->status !== ProductReview::STATUS_REJECTED)
                        ->requiresConfirmation()
                        ->action(fn (ProductReview $record) => $record->update(['status' => ProductReview::STATUS_REJECTED])),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton()
                    ->visible(fn (ProductReview $record): bool => $record->status !== ProductReview::STATUS_REJECTED),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('approveSelected')
                        ->label(__('Approve selected'))
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->color('success')
                        ->action(function (Collection $records): void {
                            $records->each->update(['status' => ProductReview::STATUS_APPROVED]);

                            Notification::make()->title(__('Reviews approved'))->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('rejectSelected')
                        ->label(__('Reject selected'))
                        ->icon(Heroicon::OutlinedXCircle)
                        ->color('danger')
                        ->requiresConfirmation()
                        ->action(function (Collection $records): void {
                            $records->each->update(['status' => ProductReview::STATUS_REJECTED]);

                            Notification::make()->title(__('Reviews rejected'))->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading(__('No product reviews yet'))
            ->emptyStateDescription(__('Customer reviews from completed orders appear here for approval.'));
    }

    public static function canViewAny(): bool
    {
        return Auth::user()?->canManageSettings() ?? false;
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
        return Auth::user()?->isSuperAdmin() ?? false;
    }

    public static function canDeleteAny(): bool
    {
        return Auth::user()?->isSuperAdmin() ?? false;
    }

    /** Several reviews share a customer name, so the Delete prompt names the review by customer and product. */
    public static function hasRecordTitle(): bool
    {
        return true;
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        if (! $record instanceof ProductReview) {
            return null;
        }

        $product = $record->product?->name ?? __('Review').' #'.$record->getKey();

        return filled($record->customer_name) ? $record->customer_name.' — '.$product : $product;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProductReviews::route('/'),
            'trash' => TrashedProductReviews::route('/trash'),
        ];
    }
}
