<?php

namespace App\Filament\Reseller\Pages;

use App\Filament\Reseller\Concerns\ForApprovedResellers;
use App\Models\ResellerPayoutAccount;
use App\Models\ResellerPayoutRequest;
use App\Services\ResellerCommissionService;
use App\Support\BanglaDigits;
use App\Support\MoneyFormatter;
use App\Support\PayoutAccountMask;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/**
 * Reseller portal Phase 5 (13_RESELLER_PORTAL_PLAN.md §3 row 5): balance
 * cards, the withdrawal request form (the store's minimum and the reseller's
 * available balance enforced, exactly as the old storefront page does), and
 * the full request history with status and transaction reference. The form
 * can fill itself from a saved payout account (see PayoutAccounts).
 */
class Withdrawals extends Page implements HasTable
{
    use ForApprovedResellers;
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static ?int $navigationSort = 7;

    protected string $view = 'filament.reseller.pages.withdrawals';

    public function getTitle(): string
    {
        return __('Withdrawals');
    }

    public static function getNavigationLabel(): string
    {
        return __('Withdrawals');
    }

    /** @return array{pending: float, earned: float, withdrawn: float, in_process: float, available: float} */
    public function balances(): array
    {
        return app(ResellerCommissionService::class)->balances($this->reseller());
    }

    public function minimumWithdrawal(): float
    {
        // The reseller's level may lower the company's minimum (owner decision 2026-10-16).
        return $this->reseller()->resellerMinWithdrawal();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('managePayoutAccounts')
                ->label(__('Saved payout accounts'))
                ->icon(Heroicon::OutlinedCreditCard)
                ->color('gray')
                ->url(fn (): string => PayoutAccounts::getUrl()),

            $this->requestWithdrawalAction(),
        ];
    }

    protected function requestWithdrawalAction(): Action
    {
        $currency = $this->currency();
        $available = $this->balances()['available'];
        $minimum = max(0.01, $this->minimumWithdrawal());

        return Action::make('requestWithdrawal')
            ->label(__('Request withdrawal'))
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->extraAttributes(['data-header-pinned' => true])
            ->modalHeading(__('Withdrawal request'))
            ->modalDescription(__('The money is sent to the account you choose.'))
            ->modalWidth('lg')
            ->modalSubmitActionLabel(__('Request withdrawal'))
            ->disabled($available < $minimum)
            ->tooltip($available < $minimum
                ? __('Your available balance is below the minimum withdrawal of :amount.', ['amount' => MoneyFormatter::screenCurrency($minimum, $currency)])
                : null)
            ->fillForm(function (): array {
                $default = $this->reseller()->resellerPayoutAccounts()->where('is_default', true)->first();

                return [
                    'saved_account_id' => $default ? (string) $default->getKey() : null,
                    'method' => $default?->method,
                    'account_details' => $default?->account_details,
                ];
            })
            ->schema([
                // The balance and the minimum, as on the approved sheet design.
                Html::make(fn (): HtmlString => new HtmlString(
                    '<div class="flex items-center justify-between gap-3 rounded-2xl bg-gradient-to-b from-primary-50 to-white p-3.5 ring-1 ring-gray-950/5 dark:from-primary-500/10 dark:to-transparent dark:ring-white/10" data-withdraw-balance>'
                    .'<div><div class="text-xs text-gray-500 dark:text-gray-400">'.e(__('Available to withdraw')).'</div>'
                    .'<div class="text-xl font-bold tabular-nums text-success-700 dark:text-success-400">'.e(MoneyFormatter::screenCurrency($available, $currency)).'</div></div>'
                    .'<span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-700 dark:bg-white/10 dark:text-gray-200">'.e(__('Minimum :amount', ['amount' => MoneyFormatter::screenCurrency($minimum, $currency)])).'</span>'
                    .'</div>'
                )),

                Section::make()->schema([
                    TextInput::make('amount')
                        ->label(__('Amount'))
                        ->numeric()
                        ->required()
                        ->prefix(MoneyFormatter::symbol($currency))
                        ->extraInputAttributes(['class' => 'rp-amount-input'])
                        ->minValue($minimum)
                        ->maxValue($available)
                        ->suffixAction(
                            Action::make('withdrawAll')
                                ->label(__('All'))
                                ->link()
                                ->action(fn (Set $set) => $set('amount', $available))
                        )
                        ->validationMessages([
                            'min' => __('The minimum withdrawal is :amount.', ['amount' => MoneyFormatter::screenNumber($minimum)]),
                            'max' => __('The amount is more than your available balance.'),
                        ]),

                    // Saved accounts as cards, plus "another account" (shows the fields below).
                    Radio::make('saved_account_id')
                        ->label(__('Which account should get the money'))
                        ->options(fn (): array => $this->reseller()->resellerPayoutAccounts()->get()
                            ->mapWithKeys(fn (ResellerPayoutAccount $account): array => [(string) $account->getKey() => new HtmlString(view('filament.reseller.partials.account-option', ['account' => $account])->render())])
                            ->all() + ['new' => __('Another account')])
                        ->descriptions(['new' => __('Write a new number; you can save it for next time.')])
                        ->extraAttributes(['class' => 'rp-radio-cards'])
                        ->visible(fn (): bool => $this->reseller()->resellerPayoutAccounts()->exists())
                        ->live()
                        ->afterStateUpdated(function ($state, Set $set): void {
                            $account = is_numeric($state) ? $this->reseller()->resellerPayoutAccounts()->find($state) : null;

                            if ($account) {
                                $set('method', $account->method);
                                $set('account_details', $account->account_details);
                            } else {
                                $set('method', null);
                                $set('account_details', null);
                            }
                        }),

                    Select::make('method')
                        ->label(__('Payment method'))
                        ->options(collect(ResellerPayoutRequest::METHODS)->map(fn (string $label): string => __($label))->all())
                        ->visible(fn (Get $get): bool => ! is_numeric($get('saved_account_id')))
                        ->required(),

                    TextInput::make('account_details')
                        ->label(__('Account number / details'))
                        ->visible(fn (Get $get): bool => ! is_numeric($get('saved_account_id')))
                        ->required()
                        ->maxLength(500),

                    Toggle::make('save_account')
                        ->label(__('Save this account for next time'))
                        ->visible(fn (Get $get): bool => ! is_numeric($get('saved_account_id'))),
                ]),
            ])
            ->action(function (array $data): void {
                $reseller = $this->reseller();

                // A saved account fills the method and details itself (the fields are hidden then).
                $saved = is_numeric($data['saved_account_id'] ?? null)
                    ? $reseller->resellerPayoutAccounts()->find($data['saved_account_id'])
                    : null;
                $method = $saved?->method ?? $data['method'];
                $details = $saved?->account_details ?? $data['account_details'];

                $created = app(ResellerCommissionService::class)->requestPayout(
                    $reseller,
                    (float) $data['amount'],
                    $method,
                    $details,
                );

                if (! $created) {
                    Notification::make()
                        ->title(__('The amount is more than your available balance.'))
                        ->danger()
                        ->send();

                    return;
                }

                if (! empty($data['save_account'])) {
                    PayoutAccounts::remember($reseller, $method, $details);
                }

                Notification::make()
                    ->title(__('Your withdrawal request has been sent. The store will review it.'))
                    ->success()
                    ->send();
            });
    }

    public function table(Table $table): Table
    {
        $currency = $this->currency();

        return $table
            ->extraAttributes(['class' => 'rp-card-table rp-list-table'])
            ->header(fn (): View => view('filament.reseller.partials.list-header', [
                'title' => __('Withdrawal history'),
                'count' => trans_choice(':count request|:count requests', ($count = $this->reseller()->resellerPayoutRequests()->count()), ['count' => BanglaDigits::number($count)]),
            ]))
            ->query(fn (): Builder => ResellerPayoutRequest::query()
                ->where('customer_id', $this->reseller()->getKey()))
            ->columns([
                // Phone: one card per request (the other columns show from the md breakpoint up).
                ViewColumn::make('card')
                    ->label('')
                    ->view('filament.reseller.columns.payout-card')
                    ->viewData(['currency' => $currency])
                    ->hiddenFrom('md'),

                TextColumn::make('created_at')
                    ->visibleFrom('md')
                    ->label(__('Date'))
                    ->date()
                    ->sortable(),

                TextColumn::make('amount')
                    ->visibleFrom('md')
                    ->label(__('Amount'))
                    ->state(fn (ResellerPayoutRequest $record): string => MoneyFormatter::screenCurrency($record->amount, $currency))
                    ->sortable(),

                TextColumn::make('method')
                    ->visibleFrom('md')
                    ->label(__('Payment method'))
                    ->formatStateUsing(fn (string $state): string => __(ResellerPayoutRequest::METHODS[$state] ?? $state)),

                TextColumn::make('account_details')
                    ->visibleFrom('md')
                    ->label(__('Account number / details'))
                    ->formatStateUsing(fn (?string $state, ResellerPayoutRequest $record): string => PayoutAccountMask::mask($record->method, $state))
                    ->limit(30),

                TextColumn::make('status')
                    ->visibleFrom('md')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __(ResellerPayoutRequest::STATUSES[$state] ?? $state))
                    ->color(fn (string $state): string => match ($state) {
                        ResellerPayoutRequest::STATUS_PAID => 'success',
                        ResellerPayoutRequest::STATUS_REJECTED => 'danger',
                        ResellerPayoutRequest::STATUS_APPROVED => 'info',
                        default => 'warning',
                    }),

                // Same rule as the storefront page: the transaction reference
                // once paid, or the store's note when a request was rejected.
                // Never the admin note on any other status (internal).
                TextColumn::make('reference')
                    ->visibleFrom('md')
                    ->label(__('Reference'))
                    ->state(fn (ResellerPayoutRequest $record): ?string => $record->payment_reference
                        ?: ($record->status === ResellerPayoutRequest::STATUS_REJECTED ? $record->admin_note : null))
                    ->placeholder('—')
                    ->wrap(),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
