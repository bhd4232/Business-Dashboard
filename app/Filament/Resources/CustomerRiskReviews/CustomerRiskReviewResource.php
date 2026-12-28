<?php

namespace App\Filament\Resources\CustomerRiskReviews;

use App\Filament\Clusters\Courier;
use App\Filament\Resources\CustomerRiskProfiles\CustomerRiskProfileResource;
use App\Filament\Resources\CustomerRiskReviews\Pages\ListCustomerRiskReviews;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\CustomerRiskProfile;
use App\Models\CustomerRiskReview;
use App\Models\User;
use App\Services\CustomerRiskService;
use App\Support\Lang;
use App\Support\MoneyFormatter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class CustomerRiskReviewResource extends Resource
{
    protected static ?string $model = CustomerRiskReview::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?string $cluster = Courier::class;

    protected static ?string $navigationLabel = 'Risk Reviews';

    protected static ?int $navigationSort = 3;

    public static function getModelLabel(): string
    {
        return __('customer risk review');
    }

    public static function getPluralModelLabel(): string
    {
        return __('customer risk reviews');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['order', 'customer']))
            ->defaultSort('created_at', 'desc')
            ->recordUrl(fn (CustomerRiskReview $record): ?string => $record->order && OrderResource::canViewAny()
                ? OrderResource::getUrl('view', ['record' => $record->order])
                : null)
            ->columns([
                TextColumn::make('order.order_number')->label(__('Order'))->searchable()->sortable(),
                TextColumn::make('customer.name')->label(__('Customer'))->searchable()->placeholder('-'),
                TextColumn::make('approval_type')->toggleable(isToggledHiddenByDefault: true)->badge()->formatStateUsing(fn (string $state): string => Lang::map(CustomerRiskReview::TYPES)[$state] ?? $state),
                TextColumn::make('risk_score')->toggleable(isToggledHiddenByDefault: true)->label(__('Score'))->formatStateUsing(fn (mixed $state): string => MoneyFormatter::screenNumber($state))->sortable(),
                TextColumn::make('risk_level')->badge()->formatStateUsing(fn (string $state): string => Lang::map(CustomerRiskProfile::LEVELS)[$state] ?? $state)
                    ->color(fn (string $state): string => CustomerRiskProfileResource::levelColor($state)),
                TextColumn::make('status')->badge()->formatStateUsing(fn (string $state): string => Lang::map(CustomerRiskReview::STATUSES)[$state] ?? $state)
                    ->color(fn (string $state): string => self::statusColor($state)),
                TextColumn::make('reason')->toggleable(isToggledHiddenByDefault: true)->limit(60)->placeholder('-'),
                TextColumn::make('reviewer.name')->toggleable(isToggledHiddenByDefault: true)->label(__('Reviewed By'))->placeholder('-'),
                TextColumn::make('reviewed_at')->toggleable(isToggledHiddenByDefault: true)->dateTime()->sortable()->placeholder('-'),
                TextColumn::make('created_at')->dateTime()->sortable(),
                ViewColumn::make('phone_card')
                    ->view('filament.customer-risk.review-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->filters([
                SelectFilter::make('status')->options(Lang::map(CustomerRiskReview::STATUSES)),
                SelectFilter::make('approval_type')->options(Lang::map(CustomerRiskReview::TYPES)),
                SelectFilter::make('risk_level')->options(Lang::map(CustomerRiskProfile::LEVELS)),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label(__('Approve'))
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->button()
                    ->color('success')
                    ->visible(fn (CustomerRiskReview $record): bool => $record->status === CustomerRiskReview::STATUS_PENDING && self::canReview($record))
                    ->schema([Textarea::make('review_note')->label(__('Approval note'))->rows(3)])
                    ->action(fn (CustomerRiskReview $record, array $data): CustomerRiskReview => app(CustomerRiskService::class)->approveReview($record, $data['review_note'] ?? null)),
                Action::make('reject')
                    ->label(__('Reject'))
                    ->icon(Heroicon::OutlinedXCircle)
                    ->button()
                    ->outlined()
                    ->color('danger')
                    ->visible(fn (CustomerRiskReview $record): bool => $record->status === CustomerRiskReview::STATUS_PENDING && self::canReview($record))
                    ->requiresConfirmation()
                    ->schema([Textarea::make('review_note')->label(__('Reject reason'))->required()->rows(3)])
                    ->action(fn (CustomerRiskReview $record, array $data): CustomerRiskReview => app(CustomerRiskService::class)->rejectReview($record, $data['review_note'] ?? null)),
            ]);
    }

    public static function statusColor(?string $status): string
    {
        return match ($status) {
            CustomerRiskReview::STATUS_APPROVED => 'success',
            CustomerRiskReview::STATUS_REJECTED => 'danger',
            default => 'warning',
        };
    }

    public static function canViewAny(): bool
    {
        return Schema::hasTable('customer_risk_reviews') && (Auth::user()?->hasPermission('sales.view') ?? false);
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

    public static function getPages(): array
    {
        return ['index' => ListCustomerRiskReviews::route('/')];
    }

    protected static function canReview(CustomerRiskReview $review): bool
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return false;
        }

        if ($review->approval_type === CustomerRiskReview::TYPE_OWNER) {
            return $user->isSuperAdmin();
        }

        return $user->isSuperAdmin() || $user->effectiveRole() === 'manager';
    }
}
