<?php

namespace App\Filament\Resources\ResellerPayoutRequests;

use App\Filament\Clusters\Resellers;
use App\Filament\Concerns\HasGuardedNavigationBadge;
use App\Filament\Forms\Components\FundSourceSelect;
use App\Filament\Resources\ResellerPayoutRequests\Pages\ListResellerPayoutRequests;
use App\Filament\Resources\Resellers\ResellerResource;
use App\Filament\Resources\Vouchers\VoucherResource;
use App\Models\ExpenseCategory;
use App\Models\FundSource;
use App\Models\ResellerPayoutRequest;
use App\Models\Voucher;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use App\Services\ResellerPayoutService;
use App\Services\VoucherService;
use App\Support\Lang;
use App\Support\MoneyFormatter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Reseller withdrawal requests (owner's rule: the reseller requests, staff
 * approve and pay). requested -> approved -> paid, or -> rejected, which
 * releases the amount back to the reseller's available balance.
 */
class ResellerPayoutRequestResource extends Resource
{
    use HasGuardedNavigationBadge;

    protected static ?string $model = ResellerPayoutRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static ?string $cluster = Resellers::class;

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'reseller-payout-requests';

    public static function getNavigationLabel(): string
    {
        return __('Withdrawal requests');
    }

    public static function getModelLabel(): string
    {
        return __('Withdrawal request');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Withdrawal requests');
    }

    protected static function navigationBadge(): ?string
    {
        if (! static::canViewAny()) {
            return null;
        }

        $count = ResellerPayoutRequest::query()->where('status', ResellerPayoutRequest::STATUS_REQUESTED)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label(__('Requested'))->dateTime()->sortable(),
                TextColumn::make('reseller.business_name')
                    ->label(__('Reseller'))
                    ->formatStateUsing(fn ($state, ResellerPayoutRequest $record): ?string => $state ?: $record->reseller?->name)
                    ->description(fn (ResellerPayoutRequest $record): ?string => $record->reseller?->phone)
                    ->searchable(),
                TextColumn::make('amount')->label(__('Amount'))->formatStateUsing(fn ($state): string => MoneyFormatter::screenCurrency((float) $state))->sortable(),
                TextColumn::make('method')
                    ->label(__('Payment method'))
                    ->formatStateUsing(fn (?string $state): string => __(Lang::map(ResellerPayoutRequest::METHODS)[$state] ?? (string) $state)),
                TextColumn::make('account_details')->label(__('Account number / details'))->copyable()->wrap(),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => __(Lang::map(ResellerPayoutRequest::STATUSES)[$state] ?? (string) $state))
                    ->color(fn (?string $state): string => match ($state) {
                        ResellerPayoutRequest::STATUS_PAID => 'success',
                        ResellerPayoutRequest::STATUS_APPROVED => 'info',
                        ResellerPayoutRequest::STATUS_REQUESTED => 'warning',
                        default => 'danger',
                    }),
                TextColumn::make('payment_reference')->label(__('Reference'))->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('paid_at')->label(__('Paid at'))->dateTime()->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('voucher.voucher_number')
                    ->label(__('Voucher'))
                    ->description(fn (ResellerPayoutRequest $record): ?string => $record->voucher ? __(Lang::map(Voucher::STATUSES)[$record->voucher->status] ?? $record->voucher->status) : null)
                    ->placeholder('-')
                    ->url(fn (ResellerPayoutRequest $record): ?string => $record->voucher ? VoucherResource::getUrl('view', ['record' => $record->voucher]) : null)
                    ->toggleable(isToggledHiddenByDefault: true),
                ViewColumn::make('phone_card')
                    ->view('filament.reseller-payout-requests.list-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Status'))
                    ->options(fn (): array => collect(ResellerPayoutRequest::STATUSES)->map(fn (string $label): string => __($label))->all()),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                Action::make('approve')
                    ->label(__('Approve'))
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('info')
                    ->button()
                    ->modalSubmitActionLabel(__('Approve'))
                    ->requiresConfirmation()
                    ->visible(fn (ResellerPayoutRequest $record): bool => $record->status === ResellerPayoutRequest::STATUS_REQUESTED && static::canManage() && ! $record->voucher)
                    ->action(fn (ResellerPayoutRequest $record) => $record->update([
                        'status' => ResellerPayoutRequest::STATUS_APPROVED,
                        'approved_at' => now(),
                        'processed_by' => Auth::id(),
                    ])),
                Action::make('markPaid')
                    ->label(__('Mark paid'))
                    ->icon(Heroicon::OutlinedBanknotes)
                    ->color('success')
                    ->button()
                    ->modalSubmitActionLabel(__('Mark paid'))
                    // A request with its payout voucher is paid by verifying and approving that voucher (the two actions below).
                    ->visible(fn (ResellerPayoutRequest $record): bool => in_array($record->status, [ResellerPayoutRequest::STATUS_REQUESTED, ResellerPayoutRequest::STATUS_APPROVED], true) && static::canManage() && ! $record->voucher)
                    ->modalDescription(__('A pending debit voucher is created in Finance for this amount. It is booked as an expense once approved in Vouchers.'))
                    ->schema(fn (ResellerPayoutRequest $record): array => [
                        Section::make(__('Payment'))
                            ->icon('heroicon-o-banknotes')
                            ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                            ->schema([
                                TextInput::make('payment_reference')
                                    ->label(__('Payment reference (transaction ID)'))
                                    ->required()
                                    ->maxLength(255),
                                FundSourceSelect::make('fund_source_id', (int) $record->company_id)
                                    ->label(__('Paid from (fund source)'))
                                    ->default(fn (): ?int => static::lastPaidVoucher((int) $record->company_id)?->fund_source_id)
                                    ->required(),
                                Select::make('expense_category_id')
                                    ->label(__('Expense category'))
                                    ->options(fn (): array => ExpenseCategory::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                                    ->default(fn (): ?int => static::lastPaidVoucher((int) $record->company_id)?->expense_category_id)
                                    ->searchable()
                                    ->required(),
                                Textarea::make('admin_note')->label(__('Note'))->rows(2)->columnSpanFull(),
                            ])->columns(['default' => 1, 'md' => 2]),
                    ])
                    ->action(function (ResellerPayoutRequest $record, array $data): void {
                        $voucher = app(ResellerPayoutService::class)->markPaid($record, $data, Auth::user());

                        Notification::make()
                            ->title(__('Marked paid. Voucher :number is waiting for approval in Finance.', ['number' => $voucher->voucher_number]))
                            ->success()
                            ->send();
                    }),
                // Owner request 2026-11-21: a request with its payout voucher is handled from here -- Verify (the
                // payment is shown by its transaction ID or a screenshot), then Approve (the account is chosen here
                // when the voucher has none), or Reject.
                Action::make('verifyVoucher')
                    ->label(__('Verify'))
                    ->icon(Heroicon::OutlinedMagnifyingGlass)
                    ->color('info')
                    ->visible(fn (ResellerPayoutRequest $record): bool => static::waitingForVoucherStep($record, [Voucher::STATUS_PENDING]) && (Auth::user()?->canVerifyVoucher() ?? false))
                    ->modalHeading(__('Verify the payment'))
                    ->modalDescription(__('Enter the transaction ID or add a screenshot of the payment (or both).'))
                    ->modalSubmitActionLabel(__('Verify'))
                    ->schema([
                        TextInput::make('transaction_id')
                            ->label(__('Transaction / Reference ID'))
                            ->maxLength(255)
                            ->requiredWithout('screenshot'),
                        FileUpload::make('screenshot')
                            ->label(__('Payment Screenshot'))
                            ->disk(fn (): string => app(CompanyStorageService::class)->privateDiskName())
                            ->directory(fn (): string => app(CompanyStorageService::class)->privateDirectory(app(CompanyContext::class)->company(), 'voucher-attachments'))
                            ->visibility('private')
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                            ->maxSize(10240)
                            ->previewable(false)
                            ->openable(false)
                            ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => VoucherResource::storeVoucherAttachment($file))
                            ->requiredWithout('transaction_id'),
                    ])
                    ->action(function (ResellerPayoutRequest $record, array $data): void {
                        try {
                            $voucher = app(ResellerPayoutService::class)->verifyWithEvidence($record, $data['transaction_id'] ?? null, $data['screenshot'] ?? null, Auth::user());
                        } catch (ValidationException $exception) {
                            Notification::make()->title(__('Could not verify voucher'))->body(collect($exception->errors())->flatten()->implode(' '))->danger()->send();

                            return;
                        }

                        Notification::make()->title(__('Voucher :number is verified. It can be approved now.', ['number' => $voucher->voucher_number]))->success()->send();
                    }),
                Action::make('approveVoucher')
                    ->label(__('Approve'))
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->visible(fn (ResellerPayoutRequest $record): bool => static::waitingForVoucherStep($record, [Voucher::STATUS_VERIFIED]) && (Auth::user()?->canApproveVoucher() ?? false))
                    ->requiresConfirmation()
                    ->modalHeading(__('Approve and pay'))
                    ->modalDescription(fn (ResellerPayoutRequest $record): string => blank($record->voucher?->account_id)
                        ? __('This voucher does not say which account the money is paid from yet. Choose it here.')
                        : __('The amount leaves the account chosen below and the reseller sees the request as paid.'))
                    ->schema(fn (ResellerPayoutRequest $record): array => static::approvalDetailFields($record->voucher))
                    ->action(function (ResellerPayoutRequest $record, array $data): void {
                        try {
                            $voucher = app(ResellerPayoutService::class)->approveWithDetails($record, $data, Auth::user());
                        } catch (ValidationException $exception) {
                            Notification::make()->title(__('Could not approve voucher'))->body(collect($exception->errors())->flatten()->implode(' '))->danger()->send();

                            return;
                        }

                        Notification::make()
                            ->title(__('Paid. Voucher :number is approved and the reseller sees the request as paid.', ['number' => $voucher->voucher_number]))
                            ->success()
                            ->send();
                    }),
                ActionGroup::make([
                    Action::make('reject')
                        ->label(__('Reject'))
                        ->icon(Heroicon::OutlinedXCircle)
                        ->color('danger')
                        ->modalWidth('lg')
                        ->modalSubmitActionLabel(__('Reject'))
                        ->requiresConfirmation()
                        ->visible(fn (ResellerPayoutRequest $record): bool => in_array($record->status, [ResellerPayoutRequest::STATUS_REQUESTED, ResellerPayoutRequest::STATUS_APPROVED], true) && static::canManage())
                        ->schema([
                            Section::make(__('Reason'))
                                ->icon('heroicon-o-chat-bubble-left-right')
                                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                                ->schema([
                                    Textarea::make('admin_note')->label(__('Reason'))->required()->rows(2),
                                ]),
                        ])
                        ->action(function (ResellerPayoutRequest $record, array $data): void {
                            // The payout voucher is rejected with the same reason; that turns the request down (VoucherLinkedPayoutsService).
                            if ($record->voucher && in_array($record->voucher->status, [Voucher::STATUS_PENDING, Voucher::STATUS_VERIFIED], true)) {
                                app(VoucherService::class)->reject($record->voucher, $data['admin_note'], Auth::user());

                                return;
                            }

                            $record->update([
                                'status' => ResellerPayoutRequest::STATUS_REJECTED,
                                'admin_note' => $data['admin_note'],
                                'processed_by' => Auth::id(),
                            ]);
                        }),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton()
                    ->visible(fn (ResellerPayoutRequest $record): bool => in_array($record->status, [ResellerPayoutRequest::STATUS_REQUESTED, ResellerPayoutRequest::STATUS_APPROVED], true) && static::canManage()),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListResellerPayoutRequests::route('/'),
        ];
    }

    public static function canViewAny(): bool
    {
        return (Auth::user()?->canPerformModelAbility('viewAny', ResellerPayoutRequest::class) ?? false)
            && ResellerResource::resellerModuleEnabledForCurrentContext();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** A request that is still waiting and whose voucher is at one of the given statuses. */
    protected static function waitingForVoucherStep(ResellerPayoutRequest $record, array $voucherStatuses): bool
    {
        return in_array($record->status, [ResellerPayoutRequest::STATUS_REQUESTED, ResellerPayoutRequest::STATUS_APPROVED], true)
            && static::canManage()
            && $record->voucher !== null
            && in_array($record->voucher->status, $voucherStatuses, true);
    }

    /**
     * The fields shown when a reseller's payout voucher is approved. The account the money leaves is shown every time
     * (owner request 2026-12-27), starting on the voucher's own account or else the last payout's, so the payer can
     * change it; the category is asked only when the voucher has none. Used by this list and by the Vouchers list.
     *
     * @return array<int, \Filament\Schemas\Components\Component>
     */
    public static function approvalDetailFields(?Voucher $voucher): array
    {
        if (! $voucher) {
            return [];
        }

        $fields = [
            FundSourceSelect::make('fund_source_id', (int) $voucher->company_id)
                ->label(__('Paid from (fund source)'))
                // The value in this picker is an account id (see FundSourceSelect).
                ->formatStateUsing(fn (): ?int => static::suggestedAccountId($voucher))
                ->required(),
        ];

        if (blank($voucher->expense_category_id)) {
            $fields[] = Select::make('expense_category_id')
                ->label(__('Expense category'))
                ->options(fn (): array => ExpenseCategory::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->default(fn (): ?int => static::lastPaidVoucher((int) $voucher->company_id)?->expense_category_id)
                ->searchable()
                ->required();
        }

        return $fields;
    }

    /** The account the approve window starts on, when it is still one that money can be paid from. */
    protected static function suggestedAccountId(Voucher $voucher): ?int
    {
        $accountId = (int) ($voucher->account_id ?? static::lastPaidVoucher((int) $voucher->company_id)?->account_id);

        return array_key_exists($accountId, FundSource::moneyAccountOptions((int) $voucher->company_id)) ? $accountId : null;
    }

    /** Pre-fills the fund source/category with whatever was used last time. */
    protected static function lastPaidVoucher(int $companyId): ?Voucher
    {
        return ResellerPayoutRequest::query()
            ->where('company_id', $companyId)
            ->whereNotNull('voucher_id')
            ->latest('paid_at')
            ->first()
            ?->voucher;
    }

    protected static function canManage(): bool
    {
        return Auth::user()?->canPerformModelAbility('update', ResellerPayoutRequest::class) ?? false;
    }
}
