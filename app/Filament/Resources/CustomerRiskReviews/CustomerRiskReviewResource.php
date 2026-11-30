<?php

namespace App\Filament\Resources\CustomerRiskReviews;

use App\Filament\Clusters\Courier;
use App\Filament\Resources\CustomerRiskReviews\Pages\ListCustomerRiskReviews;
use App\Models\CustomerRiskProfile;
use App\Models\CustomerRiskReview;
use App\Models\User;
use App\Services\CustomerRiskService;
use App\Support\Lang;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class CustomerRiskReviewResource extends Resource
{
    protected static ?string $model = CustomerRiskReview::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?string $cluster = Courier::class;

    protected static ?string $navigationLabel = 'Risk Reviews';

    protected static ?int $navigationSort = 3;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('order.order_number')
                    ->label(__('Order'))
                    ->searchable()
                    ->sortable()
                    ->icon(Heroicon::OutlinedClipboardDocumentCheck)
                    ->extraCellAttributes(['class' => 'zz-identity-cell'])
                    ->description(fn (CustomerRiskReview $record): string => $record->customer?->name ?: __('Customer')),
                TextColumn::make('customer.name')
                    ->label(__('Customer'))
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('approval_type')
                    ->label(__('Approval'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __(Lang::map(CustomerRiskReview::TYPES)[$state] ?? $state)),
                TextColumn::make('risk_level')
                    ->label(__('Risk level'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __(Lang::map(CustomerRiskProfile::LEVELS)[$state] ?? $state))
                    ->color(fn (string $state): string => match ($state) {
                        CustomerRiskProfile::LEVEL_LOW => 'success',
                        CustomerRiskProfile::LEVEL_MEDIUM => 'warning',
                        default => 'danger',
                    }),
                TextColumn::make('risk_score')
                    ->label(__('Score'))
                    ->sortable(),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __(Lang::map(CustomerRiskReview::STATUSES)[$state] ?? $state))
                    ->color(fn (string $state): string => match ($state) {
                        CustomerRiskReview::STATUS_APPROVED => 'success',
                        CustomerRiskReview::STATUS_REJECTED => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('reason')
                    ->limit(40)
                    ->wrap()
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('reviewer.name')
                    ->label(__('Reviewed by'))
                    ->placeholder('—')
                    ->description(fn (CustomerRiskReview $record): string => $record->reviewed_at?->localFormat('d M Y, H:i')
                        ?: $record->created_at?->localFormat('d M Y, H:i')
                        ?: ''),
                ViewColumn::make('phone_card')
                    ->view('filament.courier.risk-review-card')
                    ->label('')
                    ->hiddenFrom('lg')
                    ->extraAttributes(['class' => 'zz-cl-card-cell']),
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
                    ->color('primary')
                    ->button()
                    ->visible(fn (CustomerRiskReview $record): bool => $record->status === CustomerRiskReview::STATUS_PENDING && self::canReview($record))
                    ->schema([Textarea::make('review_note')->label(__('Approval note'))->rows(3)])
                    ->action(fn (CustomerRiskReview $record, array $data): CustomerRiskReview => app(CustomerRiskService::class)->approveReview($record, $data['review_note'] ?? null)),
                ActionGroup::make([
                    Action::make('reject')
                        ->label(__('Reject'))
                        ->icon(Heroicon::OutlinedXCircle)
                        ->color('danger')
                        ->visible(fn (CustomerRiskReview $record): bool => $record->status === CustomerRiskReview::STATUS_PENDING && self::canReview($record))
                        ->requiresConfirmation()
                        ->schema([Textarea::make('review_note')->label(__('Reject reason'))->required()->rows(3)])
                        ->action(fn (CustomerRiskReview $record, array $data): CustomerRiskReview => app(CustomerRiskService::class)->rejectReview($record, $data['review_note'] ?? null)),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton(),
            ]);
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
