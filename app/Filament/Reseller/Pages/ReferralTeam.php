<?php

namespace App\Filament\Reseller\Pages;

use App\Filament\Reseller\Concerns\ForApprovedResellers;
use App\Filament\Reseller\Concerns\LoadsMoreRecords;
use App\Models\Customer;
use App\Models\ResellerTeamApplication;
use App\Models\ResellerTeamCommission;
use App\Services\ResellerReferralService;
use App\Services\ResellerTeamLeaderService;
use App\Services\ResellerTeamOverviewService;
use App\Services\ResellerTeamService;
use App\Support\Lang;
use App\Support\LocalTime;
use App\Support\MoneyFormatter;
use App\Support\QrCodeSvg;
use App\Support\ResellerStaffPreview;
use BackedEnum;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * "Referral team" (21_RESELLER_TEAM_REFERRAL_PLAN.md §5 and §8; "My team" is the reseller's staff logins, Team). A leader sees their link, the way from click to member, the
 * members and their share order by order. Everyone else sees how far they are from becoming a leader and applies here.
 * A leader never sees a member's phone, customers, profit or balance; a member never sees the company's price.
 */
class ReferralTeam extends Page implements HasTable
{
    use ForApprovedResellers {
        canAccess as isApproved;
    }
    use InteractsWithTable;
    use LoadsMoreRecords;

    protected const MEMBERS_STEP = 20;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?int $navigationSort = 22;

    protected string $view = 'filament.reseller.pages.referral-team';

    public int $membersShown = self::MEMBERS_STEP;

    public function getTitle(): string
    {
        return __('Referral team');
    }

    public static function getNavigationLabel(): string
    {
        return __('Referral team');
    }

    /** While the program is off only somebody who already leads a team still sees it (their share and their members). */
    public static function canAccess(array $parameters = []): bool
    {
        $reseller = Filament::auth()->user();

        return static::isApproved($parameters)
            && $reseller instanceof Customer
            && ($reseller->hasLeaderRate() || ResellerTeamService::enabledFor($reseller));
    }

    public function stage(): string
    {
        return once(fn (): string => app(ResellerTeamLeaderService::class)->stage($this->reseller()));
    }

    /** An approved leader, also while blocked: they have a team to look at. */
    public function leads(): bool
    {
        return $this->reseller()->hasLeaderRate();
    }

    /** The name of the team this reseller belongs to, null when they came on their own. */
    public function memberOf(): ?string
    {
        $leader = $this->reseller()->referrer;

        return $leader ? ResellerReferralService::storeName($leader) : null;
    }

    // Becoming a leader

    /** @return array{delivered: int, required: int, percent: int} */
    public function progress(): array
    {
        $service = app(ResellerTeamLeaderService::class);
        $delivered = $service->delivered($this->reseller());
        $required = $service->required($this->reseller());

        return ['delivered' => $delivered, 'required' => $required, 'percent' => $required > 0 ? (int) min(100, floor($delivered / $required * 100)) : 100];
    }

    public function application(): ?ResellerTeamApplication
    {
        return app(ResellerTeamLeaderService::class)->latest($this->reseller());
    }

    public function reapplyFrom(): ?CarbonInterface
    {
        return app(ResellerTeamLeaderService::class)->reapplyFrom($this->reseller());
    }

    public function applyAction(): Action
    {
        $rules = app(ResellerTeamLeaderService::class)->rules(ResellerTeamService::setting($this->reseller()));

        return Action::make('apply')
            ->label(__('Apply to become a team leader'))
            ->icon(Heroicon::OutlinedUserGroup)
            ->visible(fn (): bool => $this->stage() === ResellerTeamLeaderService::STAGE_READY)
            ->modalHeading(__('Rules for team leaders'))
            ->modalWidth('2xl')
            ->modalContent(fn (): View => view('filament.reseller.pages.partials.team-rules', ['text' => $rules['text']]))
            ->modalSubmitActionLabel(__('Send application'))
            ->schema([
                Hidden::make('version')->default($rules['version']),
                Checkbox::make('accepted')
                    ->label(__('I have read these rules and accept them'))
                    ->accepted()
                    ->validationMessages(['accepted' => __('Read the rules and accept them to apply.')]),
            ])
            ->action(function (array $data): void {
                // Accepting the rules is the reseller's own act: staff looking at the portal cannot do it for them.
                if (ResellerStaffPreview::isFor($this->reseller())) {
                    Notification::make()->danger()->title(__('Only the reseller can accept these rules.'))->send();

                    return;
                }

                try {
                    app(ResellerTeamLeaderService::class)->apply($this->reseller(), (bool) $data['accepted'], (int) $data['version'], request());
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title(collect($exception->errors())->flatten()->implode(' '))->send();

                    return;
                }

                Notification::make()->success()->title(__('Your application was sent. The store will review it.'))->send();
                $this->redirect(static::getUrl());
            });
    }

    // Leading a team

    public function joinUrl(): ?string
    {
        return $this->reseller()->isTeamLeader() && ResellerTeamService::enabledFor($this->reseller())
            ? app(ResellerReferralService::class)->joinUrl($this->reseller())
            : null;
    }

    public function joinQrCode(): ?string
    {
        $url = $this->joinUrl();

        return $url ? QrCodeSvg::dataUri($url) : null;
    }

    /** @return array{members: int, active: int, purchases_month: float, pending: float, earned: float, held: float} */
    public function figures(): array
    {
        return app(ResellerTeamOverviewService::class)->figures($this->reseller());
    }

    /** @return array{clicks: int, applied: int, approved: int, selling: int} */
    public function funnel(): array
    {
        return app(ResellerTeamOverviewService::class)->funnel($this->reseller());
    }

    /** @return Collection<int, array<string, mixed>> */
    public function members(): Collection
    {
        // One more than shown, so the page knows whether there is more.
        return app(ResellerTeamOverviewService::class)->memberRows($this->reseller(), $this->membersShown + 1);
    }

    public function showMoreMembers(): void
    {
        $this->membersShown += self::MEMBERS_STEP;
    }

    /** The leader's share, order by order. */
    public function table(Table $table): Table
    {
        $currency = $this->currency();

        return $table
            ->extraAttributes(['class' => 'rp-card-table rp-no-phone-search'])
            ->query(fn (): Builder => ResellerTeamCommission::query()
                ->where('leader_id', $this->reseller()->getKey())
                ->with(['order:id,order_number', 'member']))
            ->columns([
                ViewColumn::make('card')
                    ->label('')
                    ->view('filament.reseller.columns.team-share-card')
                    ->viewData(['currency' => $currency])
                    ->hiddenFrom('md'),
                TextColumn::make('order.order_number')
                    ->visibleFrom('md')
                    ->label(__('Order'))
                    ->formatStateUsing(fn (?string $state): string => '#'.($state ?? '—'))
                    ->weight('semibold')
                    ->searchable(),
                TextColumn::make('member.name')
                    ->visibleFrom('md')
                    ->label(__('Member'))
                    ->placeholder('—'),
                TextColumn::make('created_at')
                    ->visibleFrom('md')
                    ->label(__('Date'))
                    ->date()
                    ->sortable(),
                TextColumn::make('company_amount')
                    ->visibleFrom('md')
                    ->label(__('Team purchase'))
                    ->state(fn (ResellerTeamCommission $record): string => MoneyFormatter::screenCurrency((float) $record->company_amount + (float) $record->amount, $currency)),
                TextColumn::make('amount')
                    ->visibleFrom('md')
                    ->label(__('My share'))
                    ->state(fn (ResellerTeamCommission $record): string => MoneyFormatter::screenCurrency($record->amount, $currency))
                    ->weight('bold')
                    ->sortable(),
                TextColumn::make('status')
                    ->visibleFrom('md')
                    ->label(__('Status'))
                    ->badge()
                    ->state(fn (ResellerTeamCommission $record): string => $record->stateLabel())
                    ->color(fn (ResellerTeamCommission $record): string => ResellerTeamCommission::stateColor($record->state())),
            ])
            ->filters([
                Filter::make('created_at')
                    ->label(__('Date range'))
                    ->schema([
                        DatePicker::make('from')->label(__('From')),
                        DatePicker::make('until')->label(__('Until')),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, string $date): Builder => $q->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, string $date): Builder => $q->whereDate('created_at', '<=', $date))),
                SelectFilter::make('state')
                    ->label(__('Status'))
                    ->options(fn (): array => Lang::map(ResellerTeamCommission::STATES))
                    ->query(fn (Builder $query, array $data): Builder => $query->inState($data['value'] ?? null)),
            ])
            ->filtersTriggerAction(fn (Action $action): Action => $action->button()->color('gray')->label(__('Filter')))
            ->emptyStateHeading(__('No share yet'))
            ->emptyStateDescription(__('Your share appears here when a member of your team places an order.'))
            ->emptyStateIcon(Heroicon::OutlinedBanknotes)
            ->paginationPageOptions($this->loadMoreSteps())
            ->defaultPaginationPageOption(10)
            ->searchPlaceholder(__('Search order number...'))
            ->defaultSort('created_at', 'desc');
    }

    public function joinedOn(mixed $date): string
    {
        return (string) (LocalTime::date($date) ?? '—');
    }
}
