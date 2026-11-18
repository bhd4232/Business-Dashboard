<?php

namespace App\Filament\Resources\Vouchers\Widgets;

use App\Filament\Concerns\GuardsWidgetRendering;
use App\Models\FundTransfer;
use App\Services\FundTransferService;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use App\Support\Lang;

/**
 * The Fund Transfers fold under the Vouchers list.
 *
 * Owner-approved direction (2026-11-14): one folded ledger card below the
 * vouchers, closed with a live pending/month summary. Opening it shows the
 * compact transfer rows; the page keeps one primary action and a ⋯ menu,
 * and the phone draws the same rows as stacked cards instead of a table.
 *
 * The VoucherSummaryWidget's "Fund Transfer" drilldown deep-links here with
 * `?ftStatus=pending|approved|rejected`; that opens the fold and filters it.
 */
class FundTransfersWidget extends Widget implements HasActions, HasSchemas
{
    use GuardsWidgetRendering;
    use InteractsWithActions;
    use InteractsWithSchemas;

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    protected string $view = 'filament.vouchers.fund-transfers';

    #[Url]
    public ?string $ftStatus = null;

    public bool $isOpen = false;

    public bool $showAll = false;

    public function mount(): void
    {
        $this->isOpen = $this->hasStatusFilter();
    }

    public static function canView(): bool
    {
        return (Auth::user()?->canCreateFundTransfer() ?? false)
            || (Auth::user()?->canApproveFundTransfer() ?? false);
    }

    public function toggle(): void
    {
        $this->isOpen = ! $this->isOpen;
    }

    public function clearStatus(): void
    {
        $this->ftStatus = null;
        $this->showAll = false;
        $this->isOpen = true;
    }

    public function showAllTransfers(): void
    {
        $this->showAll = true;
        $this->isOpen = true;
    }

    /**
     * @return Collection<int, FundTransfer>
     */
    public function transfers(): Collection
    {
        $query = $this->visibleQuery()
            ->with(['fromAccount', 'toAccount', 'requester'])
            ->latest('created_at')
            ->latest('id');

        if (! $this->showAll) {
            $query->limit(5);
        }

        return $query->get();
    }

    public function totalTransfers(): int
    {
        return $this->visibleQuery()->count();
    }

    /**
     * @return array{pending: int, pending_amount: float, month: int}
     */
    public function summary(): array
    {
        $pending = FundTransfer::query()->where('status', FundTransfer::STATUS_PENDING);

        return [
            'pending' => (clone $pending)->count(),
            'pending_amount' => (float) (clone $pending)->sum('amount'),
            'month' => FundTransfer::query()
                ->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])
                ->count(),
        ];
    }

    public function hasStatusFilter(): bool
    {
        return filled($this->ftStatus)
            && array_key_exists((string) $this->ftStatus, FundTransfer::STATUSES);
    }

    public function statusLabel(): ?string
    {
        return $this->hasStatusFilter()
            ? __(FundTransfer::STATUSES[(string) $this->ftStatus])
            : null;
    }

    public function canCreateTransfer(): bool
    {
        return Auth::user()?->canCreateFundTransfer() ?? false;
    }

    public function canApproveTransfers(): bool
    {
        return Auth::user()?->canApproveFundTransfer() ?? false;
    }

    public function approveAction(): Action
    {
        return Action::make('approve')
            ->label(__('Approve'))
            ->icon(Heroicon::OutlinedCheck)
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading(__('Approve this fund transfer?'))
            ->modalSubmitActionLabel(__('Approve'))
            ->action(function (array $arguments): void {
                $this->decideTransfer($arguments, approve: true);
            });
    }

    public function rejectAction(): Action
    {
        return Action::make('reject')
            ->label(__('Reject'))
            ->icon(Heroicon::OutlinedXMark)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(__('Reject this fund transfer?'))
            ->modalSubmitActionLabel(__('Reject'))
            ->action(function (array $arguments): void {
                $this->decideTransfer($arguments, approve: false);
            });
    }

    protected function visibleQuery(): Builder
    {
        return FundTransfer::query()
            ->when($this->hasStatusFilter(), fn (Builder $query): Builder => $query->where('status', $this->ftStatus));
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    protected function decideTransfer(array $arguments, bool $approve): void
    {
        $user = Auth::user();
        $transfer = FundTransfer::query()->find($arguments['transfer'] ?? null);

        if (! $user?->canApproveFundTransfer()) {
            Notification::make()
                ->title(__('Could not update the fund transfer'))
                ->body(__('You do not have permission to approve fund transfers.'))
                ->danger()
                ->send();

            return;
        }

        if (! $transfer) {
            Notification::make()
                ->title(__('Could not update the fund transfer'))
                ->body(__('This fund transfer is no longer available.'))
                ->danger()
                ->send();

            return;
        }

        try {
            if ($approve) {
                app(FundTransferService::class)->approve($transfer, $user);
            } else {
                app(FundTransferService::class)->reject($transfer, $user);
            }

            $notification = Notification::make()
                ->title($approve ? __('Fund transfer approved.') : __('Fund transfer rejected.'));

            $approve ? $notification->success() : $notification->warning();
            $notification->send();
        } catch (ValidationException $exception) {
            Notification::make()
                ->title(__('Could not update the fund transfer'))
                ->body(collect($exception->errors())->flatten()->implode(' '))
                ->danger()
                ->send();
        }
    }
}
