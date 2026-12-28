<?php

namespace App\Filament\Resources\ResellerTeamApplications;

use App\Filament\Clusters\Resellers;
use App\Filament\Concerns\HasGuardedNavigationBadge;
use App\Filament\Resources\Resellers\ResellerResource;
use App\Filament\Resources\ResellerTeamApplications\Pages\ListResellerTeamApplications;
use App\Models\ResellerTeamApplication;
use App\Services\ResellerTeamLeaderService;
use App\Services\ResellerTeamReviewService;
use App\Services\ResellerTeamService;
use App\Support\BanglaDigits;
use App\Support\InfoTip;
use App\Support\Lang;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Resellers asking to become team leaders (21_RESELLER_TEAM_REFERRAL_PLAN.md §5). Staff only say yes, or no with a
 * reason; the application itself cannot be written or changed here.
 */
class ResellerTeamApplicationResource extends Resource
{
    use HasGuardedNavigationBadge;

    protected static ?string $model = ResellerTeamApplication::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $cluster = Resellers::class;

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'reseller-team-applications';

    public static function getNavigationLabel(): string
    {
        return __('Team leader applications');
    }

    public static function getModelLabel(): string
    {
        return __('Team leader application');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Team leader applications');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return parent::shouldRegisterNavigation() && ResellerTeamService::usedHere();
    }

    protected static function navigationBadge(): ?string
    {
        if (! static::canViewAny()) {
            return null;
        }

        $count = ResellerTeamApplication::query()->where('status', ResellerTeamApplication::STATUS_PENDING)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['reseller.referrer', 'decidedBy']))
            ->columns([
                TextColumn::make('created_at')->label(__('Applied'))->dateTime()->sortable(),
                TextColumn::make('reseller.name')
                    ->label(__('Reseller'))
                    ->description(fn (ResellerTeamApplication $record): string => (string) $record->reseller?->phone)
                    ->url(fn (ResellerTeamApplication $record): ?string => $record->reseller ? ResellerResource::getUrl('view', ['record' => $record->reseller]) : null)
                    ->searchable(),
                TextColumn::make('delivered_orders')->label(__('Delivered orders'))->formatStateUsing(fn ($state): string => BanglaDigits::number((int) $state))->sortable(),
                TextColumn::make('reseller.referrer.name')->label(__('In the team of'))->placeholder(__('Nobody')),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Lang::map(ResellerTeamApplication::STATUSES)[$state] ?? (string) $state)
                    ->color(fn (?string $state): string => self::color($state)),
                TextColumn::make('reason')->label(__('Reason'))->placeholder('-')->wrap()->toggleable(),
                TextColumn::make('decidedBy.name')->label(__('Decided by'))->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('decided_at')->label(__('Decided at'))->dateTime()->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                ViewColumn::make('phone_card')
                    ->view('filament.reseller-team-applications.list-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Status'))
                    ->options(fn (): array => Lang::map(ResellerTeamApplication::STATUSES)),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                Action::make('approve')
                    ->label(__('Approve'))
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->button()
                    ->visible(fn (ResellerTeamApplication $record): bool => self::canDecide($record))
                    ->requiresConfirmation()
                    ->modalDescription(__('The reseller becomes a team leader and gets their own referral link and code. The code cannot be changed later.'))
                    ->modalSubmitActionLabel(__('Approve'))
                    ->action(fn (ResellerTeamApplication $record) => self::decide(
                        fn () => app(ResellerTeamLeaderService::class)->approve($record, Auth::user()),
                        __('The reseller is a team leader now.'),
                    )),
                Action::make('reject')
                    ->label(__('Reject'))
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('danger')
                    ->visible(fn (ResellerTeamApplication $record): bool => self::canDecide($record))
                    ->modalSubmitActionLabel(__('Reject'))
                    ->schema([
                        Textarea::make('reason')
                            ->label(__('Reason'))
                            ->infoTip(__('The reseller reads this in their portal.'))
                            ->required()
                            ->rows(2)
                            ->maxLength(500),
                    ])
                    ->action(fn (ResellerTeamApplication $record, array $data) => self::decide(
                        fn () => app(ResellerTeamLeaderService::class)->reject($record, $data['reason'], Auth::user()),
                        __('The application was turned down.'),
                    )),
                Action::make('signs')
                    ->label(__('Worth a look'))
                    ->icon(Heroicon::OutlinedExclamationTriangle)
                    ->color('warning')
                    ->visible(fn (ResellerTeamApplication $record): bool => self::signs($record) !== [])
                    ->modalHeading(__('Worth a look'))
                    ->schema(fn (ResellerTeamApplication $record): array => [
                        InfoTip::note(__('Signs that two resellers may be the same person. A family or a shared office looks the same, so ask before you decide. Nothing is refused because of them.')),
                        ...collect(self::signs($record))->map(fn (string $names, string $sign): TextEntry => TextEntry::make('sign-'.md5($sign))->label($sign)->state($names))->values()->all(),
                    ])
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel(__('Close')),
                Action::make('rules')
                    ->label(__('Rules accepted'))
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->color('gray')
                    ->iconButton()
                    ->tooltip(__('Rules accepted'))
                    ->modalHeading(fn (ResellerTeamApplication $record): string => __('Rules accepted (version :version)', ['version' => $record->rules_version]))
                    ->modalContent(fn (ResellerTeamApplication $record): View => view('filament.reseller.pages.partials.team-rules', ['text' => (string) $record->rules_text]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel(__('Close')),
            ]);
    }

    /**
     * Only while the application waits: what to check before saying yes.
     *
     * @return array<string, string>
     */
    protected static function signs(ResellerTeamApplication $record): array
    {
        return $record->status === ResellerTeamApplication::STATUS_PENDING && $record->reseller
            ? once(fn (): array => app(ResellerTeamReviewService::class)->described($record->reseller))
            : [];
    }

    public static function color(?string $status): string
    {
        return match ($status) {
            ResellerTeamApplication::STATUS_APPROVED => 'success',
            ResellerTeamApplication::STATUS_PENDING => 'warning',
            default => 'danger',
        };
    }

    protected static function canDecide(ResellerTeamApplication $record): bool
    {
        return $record->status === ResellerTeamApplication::STATUS_PENDING
            && (Auth::user()?->canPerformModelAbility('update', ResellerTeamApplication::class) ?? false);
    }

    protected static function decide(\Closure $decision, string $done): void
    {
        try {
            $decision();
        } catch (ValidationException $exception) {
            Notification::make()->danger()->persistent()->title(collect($exception->errors())->flatten()->implode(' '))->send();

            return;
        }

        Notification::make()->success()->title($done)->send();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListResellerTeamApplications::route('/'),
        ];
    }

    public static function canViewAny(): bool
    {
        return (Auth::user()?->canPerformModelAbility('viewAny', ResellerTeamApplication::class) ?? false)
            && ResellerResource::resellerModuleEnabledForCurrentContext();
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
