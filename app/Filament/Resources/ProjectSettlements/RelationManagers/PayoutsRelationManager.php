<?php

namespace App\Filament\Resources\ProjectSettlements\RelationManagers;

use App\Filament\Actions\PayoutProofAction;
use App\Models\InvestorCycleElection;
use App\Models\SettlementPayout;
use App\Models\Voucher;
use App\Services\Investment\CycleElectionService;
use App\Services\Investment\InvestmentTargets;
use App\Services\Investment\PayoutCompletionService;
use App\Support\CompanyMedia;
use App\Support\ImsPanelLinks;
use App\Support\Lang;
use App\Support\MoneyFormatter;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class PayoutsRelationManager extends RelationManager
{
    protected static string $relationship = 'payouts';

    protected static ?string $title = 'Investor Payouts';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Investor Payouts');
    }

    /**
     * `ProjectSettlementResource` has no Edit page by design (settlement
     * figures are immutable once confirmed) — but that leaves this relation
     * manager's own EditAction (recipient bank details, correctable while a
     * payout is still `pending`) with no writable page to fall back to under
     * Filament's ViewRecord-page read-only default, so it silently never
     * mounted (v3 P3 audit — same root cause as
     * SecurityInstrumentsRelationManager::isReadOnly()). Always writable
     * here; the real lock is EditAction's own `visible()` (payoutsUnlocked()
     * + still pending + investments.settle permission).
     */
    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('recipient_name')->required(),
            TextInput::make('recipient_bank_name')->label(__('Bank name')),
            TextInput::make('recipient_branch')->label(__('Branch')),
            TextInput::make('recipient_account_number')->label(__('Account number')),
            Select::make('payment_method')->options(['cash' => __('Cash'), 'bkash' => 'bKash', 'bank' => __('Bank'), 'other' => __('Other')]),
            TextInput::make('payment_reference'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->with('cycleElection'))->columns([
            TextColumn::make('investor.name'),
            TextColumn::make('investment_amount')->moneyWithoutTrailingZeroes('BDT'),
            TextColumn::make('principal_returned')
                ->label(__('Principal returned'))
                ->state(fn (SettlementPayout $record): float => $record->principalReturned())
                ->moneyWithoutTrailingZeroes('BDT')
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('profit_share_amount')->label(__('Profit share'))->moneyWithoutTrailingZeroes('BDT'),
            TextColumn::make('total_payout')->label(__('Total payout'))->moneyWithoutTrailingZeroes('BDT'),
            TextColumn::make('amount_to_send')
                ->label(__('To send'))
                ->state(fn (SettlementPayout $record): float => $record->amountToSend())
                ->weight('bold')
                ->moneyWithoutTrailingZeroes('BDT'),
            TextColumn::make('recipient_name'),
            TextColumn::make('payment_status')->label(__('Payment status'))->badge()
                ->formatStateUsing(fn (?string $state): string => match ($state) {
                    'paid' => __('Paid'),
                    'pending' => __('Pending'),
                    default => (string) $state,
                }),
            TextColumn::make('paid_at')->date()->placeholder('-'),
            TextColumn::make('cycleElection.election')
                ->label(__('Election'))
                ->badge()
                ->formatStateUsing(fn (?string $state): string => $state ? Lang::map(InvestorCycleElection::ELECTIONS)[$state] : '-')
                ->color(fn (?string $state): string => $state ? 'success' : 'gray'),
            TextColumn::make('voucher.status')
                ->label(__('Voucher'))
                ->badge()
                ->formatStateUsing(fn (?string $state): string => Lang::map(Voucher::STATUSES)[$state ?? ''] ?? (string) $state)
                ->placeholder('-')
                ->url(fn (SettlementPayout $record): ?string => $record->voucher_id ? ImsPanelLinks::voucher($record->voucher_id) : null),
            PayoutProofAction::column(),
            ViewColumn::make('phone_card')
                ->view('filament.project-settlements.relation-payout-card')
                ->label('')
                ->hiddenFrom('md'),
        ])->extraAttributes(['class' => 'zz-project-relation'])->recordActions([
            Action::make('report')->label(__('Report'))->icon('heroicon-o-document-text')
                ->url(fn ($record): string => ImsPanelLinks::route('investments.reports.investor-payout', $record))
                ->openUrlInNewTab(),
            EditAction::make()->visible(fn ($record): bool => $this->payoutsUnlocked() && $record->payment_status === 'pending' && (auth()->user()?->hasPermission('investments.settle') ?? false)),
            Action::make('election')
                ->label(__('Record Election'))
                ->icon('heroicon-o-arrow-path-rounded-square')
                ->color('gray')
                ->visible(fn (SettlementPayout $record): bool => ! $record->cycleElection && $this->getOwnerRecord()->status !== 'draft' && (auth()->user()?->hasPermission('investments.settle') ?? false))
                ->schema([
                    Select::make('election')
                        ->options(Lang::map(InvestorCycleElection::ELECTIONS))
                        ->required()
                        ->live(),
                    TextInput::make('reinvest_amount')
                        ->label(__('Reinvest Amount'))
                        ->numeric()->prefix('৳')->minValue(0.01)
                        ->required(fn (Get $get): bool => in_array($get('election'), ['partial_reinvest', 'partial_keep'], true))
                        ->visible(fn (Get $get): bool => in_array($get('election'), ['partial_reinvest', 'partial_keep'], true))
                        // info-tip:keep (live value: the investor total payout)
                        ->helperText(fn (SettlementPayout $record): string => __('Total payout: :amount', ['amount' => MoneyFormatter::screenCurrency((float) $record->total_payout)])),
                    Select::make('next_target')
                        ->label(__('Reinvest into (open group)'))
                        ->options(fn (): array => app(InvestmentTargets::class)->options())
                        ->searchable()
                        ->required(fn (Get $get): bool => in_array($get('election'), ['reinvest', 'partial_reinvest'], true))
                        ->visible(fn (Get $get): bool => in_array($get('election'), ['reinvest', 'partial_reinvest'], true))
                        ->infoTip(__('New money joins a group that is still open; a group that has started takes no new members.')),
                ])
                ->requiresConfirmation()
                ->modalDescription(__('This is a one-time record per payout. A (partial) reinvest also adds the investor to the chosen open group right away, as a new member.'))
                ->action(function (SettlementPayout $record, array $data): void {
                    try {
                        app(CycleElectionService::class)->recordElection(
                            $record,
                            $data['election'],
                            filled($data['reinvest_amount'] ?? null) ? (float) $data['reinvest_amount'] : null,
                            app(InvestmentTargets::class)->find($data['next_target'] ?? null),
                            (int) auth()->id(),
                        );
                    } catch (RuntimeException $exception) {
                        Notification::make()->danger()->title(__('Could not record the election'))->body($exception->getMessage())->send();

                        return;
                    }

                    Notification::make()->success()->title(__('Election recorded'))->send();
                }),
            Action::make('deleteElection')
                ->label(__('Undo Election'))
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->visible(fn (SettlementPayout $record): bool => $record->cycleElection !== null && $record->payment_status === 'pending' && (auth()->user()?->hasPermission('investments.settle') ?? false))
                ->requiresConfirmation()
                ->modalDescription(__('This removes the recorded choice. Kept profit is taken out of the later project again and becomes payable. A reinvest deposit (if one was created) is kept; remove it separately if it was a mistake.'))
                ->action(function (SettlementPayout $record): void {
                    try {
                        app(CycleElectionService::class)->undo($record);
                    } catch (RuntimeException $exception) {
                        Notification::make()->danger()->title(__('Could not undo the choice'))->body($exception->getMessage())->send();

                        return;
                    }

                    Notification::make()->success()->title(__('Election removed'))->send();
                }),
            Action::make('markPaid')->label(__('Mark as Paid'))->icon('heroicon-o-check-circle')->color('success')
                ->visible(fn ($record): bool => $this->payoutsUnlocked() && $record->payment_status === 'pending' && (auth()->user()?->hasPermission('investments.settle') ?? false))
                ->requiresConfirmation()
                ->modalDescription(fn (SettlementPayout $record): string => __('Send :amount to the investor, then confirm. Confirm only after the money has actually been sent.', ['amount' => MoneyFormatter::screenCurrency($record->amountToSend())]))
                ->schema([PayoutProofAction::field(fn () => CompanyMedia::require($this->getOwnerRecord()))])
                ->action(function (SettlementPayout $record, array $data): void {
                    try {
                        app(PayoutCompletionService::class)->markPaid($record, auth()->user());
                    } catch (ValidationException $exception) {
                        PayoutProofAction::discard($data['payment_proof'] ?? null);
                        Notification::make()->danger()->title(__('Could not mark the payout paid'))->body(collect($exception->errors())->flatten()->first())->send();

                        return;
                    }

                    PayoutProofAction::attach($record->fresh(), $data['payment_proof'] ?? null);

                    Notification::make()->success()->title(__('Investor payout marked paid'))->send();
                }),
            PayoutProofAction::uploadAction(fn () => CompanyMedia::require($this->getOwnerRecord())),
        ]);
    }

    /** Payouts can only be edited / paid once the settlement is confirmed. */
    private function payoutsUnlocked(): bool
    {
        return $this->getOwnerRecord()->status === 'confirmed';
    }
}
