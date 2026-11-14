<?php

namespace App\Filament\Resources\Vouchers\Widgets;

use App\Filament\Concerns\GuardsWidgetRendering;
use App\Models\FundTransfer;
use App\Services\FundTransferService;
use App\Support\InfoTip;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;

class FundTransfersWidget extends TableWidget
{
    use GuardsWidgetRendering;

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    /** Deep-linked from a VoucherSummaryWidget "Fund Transfer" card - see its docblock. */
    #[Url]
    public ?string $ftStatus = null;

    public static function canView(): bool
    {
        return (Auth::user()?->canCreateFundTransfer() ?? false)
            || (Auth::user()?->canApproveFundTransfer() ?? false);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(InfoTip::heading(__('Fund Transfers'), __('Move money between company accounts without leaving the Vouchers page.')))
            ->query(fn (): Builder => FundTransfer::query()
                ->when($this->ftStatus, fn (Builder $q, string $status): Builder => $q->where('status', $status))
                ->with(['fromAccount', 'toAccount', 'requester']))
            ->columns([
                TextColumn::make('transfer_number')
                    ->label(__('Transfer'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (FundTransfer $record): string => trim(($record->created_at?->format('d M Y') ?? '').' · '.($record->requester?->name ?? '—'))),
                TextColumn::make('route')
                    ->label(__('From → To'))
                    ->state(fn (FundTransfer $record): string => ($record->fromAccount?->name ?? '—').' → '.($record->toAccount?->name ?? '—')),
                TextColumn::make('amount')
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->sortable()
                    ->description(fn (FundTransfer $record): ?string => (float) $record->transaction_cost > 0
                        ? __('Cost').': '.number_format((float) $record->transaction_cost, 0)
                        : null),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => FundTransfer::STATUSES[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        FundTransfer::STATUS_APPROVED => 'success',
                        FundTransfer::STATUS_REJECTED => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                ViewColumn::make('phone_card')
                    ->view('filament.vouchers.fund-transfer-card')
                    ->label('')
                    ->extraAttributes(['class' => 'zz-fund-transfer-card-cell']),
            ])
            ->filters([
                SelectFilter::make('status')->options(FundTransfer::STATUSES),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('approve')
                        ->label('Approve')
                        ->color('success')
                        ->icon(Heroicon::OutlinedCheck)
                        ->visible(fn (FundTransfer $record): bool => $record->status === FundTransfer::STATUS_PENDING
                            && (Auth::user()?->canApproveFundTransfer() ?? false))
                        ->requiresConfirmation()
                        ->action(function (FundTransfer $record): void {
                            app(FundTransferService::class)->approve($record, Auth::user());
                            Notification::make()->title('Fund transfer approved.')->success()->send();
                        }),
                    Action::make('reject')
                        ->label('Reject')
                        ->color('danger')
                        ->icon(Heroicon::OutlinedXMark)
                        ->visible(fn (FundTransfer $record): bool => $record->status === FundTransfer::STATUS_PENDING
                            && (Auth::user()?->canApproveFundTransfer() ?? false))
                        ->requiresConfirmation()
                        ->action(function (FundTransfer $record): void {
                            app(FundTransferService::class)->reject($record, Auth::user());
                            Notification::make()->title('Fund transfer rejected.')->warning()->send();
                        }),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton(),
            ])
            ->defaultSort('created_at', 'desc')
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5);
    }
}
