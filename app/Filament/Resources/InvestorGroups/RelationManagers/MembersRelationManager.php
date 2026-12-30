<?php

namespace App\Filament\Resources\InvestorGroups\RelationManagers;

use App\Filament\Concerns\HasTrashView;
use App\Filament\Forms\Components\FundSourceSelect;
use App\Filament\Resources\InvestorGroups\InvestorGroupResource;
use App\Models\Investment;
use App\Models\Investor;
use App\Models\InvestorGroup;
use App\Models\InvestorGroupMember;
use App\Models\Voucher;
use App\Services\Investment\GroupDepositCorrectionService;
use App\Services\Investment\InvestmentWithdrawalService;
use App\Services\Investment\InvestorGroupService;
use App\Support\ImsPanelLinks;
use App\Support\TypeToConfirmDelete;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;
use App\Support\Lang;

/**
 * The deposits of a group (one row per deposit). New deposits are accepted only
 * while the group is Open; the actions below enforce it, and so does the model.
 */
class MembersRelationManager extends RelationManager
{
    use HasTrashView;

    protected static string $relationship = 'members';

    public function isReadOnly(): bool
    {
        return false;
    }

    public static function getTitle($ownerRecord, string $pageClass): string
    {
        return __('Members');
    }

    private function group(): InvestorGroup
    {
        return $this->getOwnerRecord();
    }

    private function mayAdd(): bool
    {
        return $this->group()->isOpen() && InvestorGroupResource::canManage();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('investor_id')
                ->label(__('Investor'))
                ->relationship('investor', 'name')
                ->searchable(['name', 'phone'])
                ->preload()
                ->disabledOn('edit')
                ->required(),
            Select::make('co_investor_id')
                ->label(__('Joint investor (optional)'))
                ->relationship('coInvestor', 'name')
                ->searchable(['name', 'phone'])
                ->preload()
                ->different('investor_id')
                ->infoTip(__('Fill this when two investors hold this deposit together. It is one amount and one payout, paid to the main investor above; the joint investor\'s name is printed beside theirs.')),
            TextInput::make('amount')->label(__('Amount'))->numeric()->prefix('৳')->minValue(0.01)->required(),
            Select::make('payment_method')->label(__('Payment Method'))
                ->options(collect(Investment::PAYMENT_METHODS)->map(fn (string $label): string => __($label))->all())->required(),
            TextInput::make('payment_reference')->label(__('Payment reference (transaction ID)'))->maxLength(255),
            DatePicker::make('invested_at')->label(__('Invested on'))->default(now())->maxDate(now())->required(),
            // IMS v2 (PRD FR-23): an optional tenor; the maturity date follows from it.
            TextInput::make('tenor_months')->label(__('Tenor in months (optional)'))->numeric()->integer()->minValue(1)->maxValue(240)
                ->infoTip(__('Leave empty for no fixed term: the money then leaves with a 60-day notice.')),
            // IMS v2 (PRD FR-22): "waiting for the money" until someone confirms it.
            Toggle::make('pending')->label(__('The money has not arrived yet'))
                ->infoTip(__('It waits on "Money to confirm" and joins nothing until it is confirmed. While IMS is on, a new investor\'s money also waits for a verified KYC.'))
                ->default(false)
                ->hiddenOn('edit')
                ->dehydrated(),
            Textarea::make('notes')->label(__('Notes'))->rows(2),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $this->trashQuery($query)->with(['investor', 'coInvestor', 'voucher'])->withCount('investments'))
            // A member has no name of its own: the Delete confirmation asks for the investor's name.
            ->recordTitle(fn (InvestorGroupMember $record): string => $record->investor?->name ?? __('Member').' #'.$record->getKey())
            ->defaultSort('id')
            ->columns([
                TextColumn::make('investor.name')->label(__('Investor'))->searchable(),
                TextColumn::make('coInvestor.name')->label(__('Joint investor'))->placeholder('-')->toggleable(),
                TextColumn::make('amount')->label(__('Amount'))->moneyWithoutTrailingZeroes('BDT')
                    ->summarize(Sum::make()->label(__('Total'))->moneyWithoutTrailingZeroes('BDT')),
                TextColumn::make('invested_at')->label(__('Invested on'))->date(),
                TextColumn::make('payment_method')->label(__('Payment Method'))->badge()
                    ->formatStateUsing(fn (?string $state): string => __(Lang::map(Investment::PAYMENT_METHODS)[$state] ?? (string) $state)),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (string $state): string => __(Lang::map(InvestorGroupMember::STATUSES)[$state] ?? $state))
                    ->color(fn (string $state): string => match ($state) {
                        InvestorGroupMember::STATUS_WITHDRAWN => 'gray',
                        InvestorGroupMember::STATUS_PENDING => 'warning',
                        default => 'success',
                    }),
                TextColumn::make('maturity_date')->label(__('Matures on'))->date()->placeholder('-')->toggleable(),
                TextColumn::make('investments_count')->label(__('Projects joined')),
                TextColumn::make('leaves_after_sequence')->label(__('Left after project'))->formatStateUsing(fn ($state): string => 'P'.$state)->placeholder('-'),
                TextColumn::make('voucher.status')->label(__('Voucher'))->badge()->placeholder('-')
                    ->formatStateUsing(fn (?string $state): string => Lang::map(Voucher::STATUSES)[$state ?? ''] ?? (string) $state)
                    ->url(fn (InvestorGroupMember $record): ?string => $record->voucher_id ? ImsPanelLinks::voucher($record->voucher_id) : null),
                ViewColumn::make('phone_card')
                    ->view('filament.investor-groups.relation-member-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->extraAttributes(['class' => 'zz-project-relation'])
            ->headerActions([
                $this->trashToggleAction(),
                CreateAction::make()
                    ->label(__('Add member'))
                    ->visible(fn (): bool => ! $this->showTrash && $this->mayAdd())
                    ->using(function (array $data): InvestorGroupMember {
                        abort_unless($this->mayAdd(), 403);

                        return app(InvestorGroupService::class)->addMember(
                            $this->group(),
                            Investor::query()->findOrFail($data['investor_id']),
                            $data,
                            auth()->user(),
                        );
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->visible(fn (InvestorGroupMember $record): bool => ! $this->showTrash && $this->mayAdd() && ! $record->isWithdrawn()),
                $this->withdrawAction(),
                DeleteAction::make()
                    ->visible(fn (InvestorGroupMember $record): bool => $this->mayAdd() && ! $record->isWithdrawn() && blank($record->voucher_id)),
                $this->removeWrongDepositAction(),
                ...$this->trashRecordActions(),
            ]);
    }

    /** A deposit entered by mistake in a group that is already running: Trash it and reverse its money. */
    private function removeWrongDepositAction(): Action
    {
        return TypeToConfirmDelete::apply(Action::make('removeWrongDeposit'), permanent: false)
            ->label(__('Remove wrong deposit'))
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->visible(fn (InvestorGroupMember $record): bool => ! $this->showTrash
                && InvestorGroupResource::canManage()
                && $this->group()->isRunning()
                && ! $record->isWithdrawn())
            ->modalHeading(__('Remove this deposit'))
            ->modalDescription(__('The deposit and its rows in the group\'s projects go to Trash. If its money was already booked, an opposite voucher of the same amount is made and approved so the account balance is right again. Not possible once a project it is part of has been settled.'))
            ->schema(fn (Action $action): array => [
                ...TypeToConfirmDelete::fields(TypeToConfirmDelete::nameOf($action), isCount: false),
                Textarea::make('reason')->label(__('Reason'))->rows(2)->required(),
            ])
            ->action(function (InvestorGroupMember $record, array $data, Action $action): void {
                abort_unless(InvestorGroupResource::canManage(), 403);

                try {
                    $reversal = app(GroupDepositCorrectionService::class)->remove($record, (string) $data['reason'], auth()->user());
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();
                    $action->halt();

                    return;
                }

                Notification::make()->success()
                    ->title($reversal ? __('Deposit removed. Reversal voucher :number made.', ['number' => $reversal->voucher_number]) : __('Deposit removed.'))
                    ->send();
            });
    }

    private function withdrawAction(): Action
    {
        return Action::make('withdrawDeposit')
            ->label(__('Withdraw deposit'))
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('warning')
            ->visible(fn (InvestorGroupMember $record): bool => ! $this->showTrash && $this->mayAdd() && ! $record->isWithdrawn())
            ->modalDescription(__('Use this when the investor takes the deposit back before the group starts. A pending debit voucher (Investor Payout) is created in Finance for the full amount, and only then is the member marked withdrawn. The record is kept.'))
            ->schema([
                DatePicker::make('withdrawn_at')->label(__('Withdrawn on'))->default(now())->maxDate(now())->required(),
                FundSourceSelect::make('fund_source_id')->label(__('Paid from (fund source)'))
                    ->default(fn (): ?int => $this->group()->payout_fund_source_id)
                    ->required(),
                Select::make('payment_method')->label(__('Payment Method'))
                    ->options(collect(Investment::PAYMENT_METHODS)->map(fn (string $label): string => __($label))->all())
                    ->default(fn (InvestorGroupMember $record): ?string => $record->payment_method)
                    ->required(),
                TextInput::make('payment_reference')->label(__('Payment reference (transaction ID)'))->maxLength(255),
                Textarea::make('note')->label(__('Note'))->rows(2),
            ])
            ->action(function (InvestorGroupMember $record, array $data, Action $action): void {
                abort_unless($this->mayAdd(), 403);

                try {
                    $voucher = app(InvestmentWithdrawalService::class)->withdrawGroupMember($record, $data, auth()->user());
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();
                    $action->halt();

                    return;
                }

                Notification::make()->success()
                    ->title(__('Member marked withdrawn. Voucher :number is waiting for approval in Finance.', ['number' => $voucher->voucher_number]))
                    ->send();
            });
    }
}
