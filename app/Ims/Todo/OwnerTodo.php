<?php

namespace App\Ims\Todo;

use App\Filament\Ims\Office\Pages\PendingMoney;
use App\Filament\Ims\Office\Resources\CapitalReturns\CapitalReturnResource;
use App\Filament\Ims\Office\Resources\KycReviews\KycReviewResource;
use App\Filament\Ims\Office\Resources\ProfitProposals\ProfitProposalResource;
use App\Filament\Ims\Office\Resources\SupportThreads\SupportThreadResource;
use App\Filament\Resources\InvestorRequests\InvestorRequestResource;
use App\Filament\Resources\Investors\InvestorResource;
use App\Filament\Resources\ProjectSettlements\ProjectSettlementResource;
use App\Ims\Capital\MaturityQueue;
use App\Models\Investment;
use App\Models\Investor;
use App\Models\InvestorBankAccount;
use App\Models\InvestorGroupMember;
use App\Models\InvestorRequest;
use App\Models\ProfitProposal;
use App\Models\SettlementPayout;
use App\Models\SupportThread;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * The office's "what to do today" (IMS-V2/PRD.md FR-66): the same list on
 * the office home and in the morning digest. Each line says how many, in
 * plain words, and where to do it (an office page). Lines with nothing to
 * do are left out. For the company in CompanyContext.
 */
class OwnerTodo
{
    public function __construct(private MaturityQueue $maturities) {}

    /**
     * Each line also says since when its oldest item has waited (`oldest_at`,
     * ISO date-time or null), so a screen can show "waiting 4 days" and put
     * the oldest first (owner 2026-12-10: follow the usual ERP approval SLA).
     *
     * @return list<array{key: string, label: string, count: int, page: class-string|null, tone: string, oldest_at: string|null}>
     */
    public function items(): array
    {
        $proposals = fn () => ProfitProposal::query()->where('status', ProfitProposal::STATUS_PENDING);
        $payouts = fn () => SettlementPayout::query()->where('payment_status', 'pending')->whereHas('settlement', fn ($query) => $query->where('status', 'confirmed'));
        $kyc = fn () => Investor::query()->where('kyc_status', Investor::KYC_PENDING);
        $banks = fn () => InvestorBankAccount::query()->where('status', InvestorBankAccount::STATUS_PENDING);
        $requests = fn () => InvestorRequest::query()->where('status', InvestorRequest::STATUS_PENDING)->where('type', '!=', InvestorRequest::TYPE_SUPPORT);
        $support = fn () => SupportThread::query()->where('status', SupportThread::STATUS_OPEN)->where('staff_unread', true);

        $lines = [
            ['proposals', fn (): int => $proposals()->count(), fn () => $proposals()->min('created_at'),
                'Profit proposals to approve', ProfitProposalResource::class, 'warning'],
            ['payouts', fn (): int => $payouts()->count(), fn () => $payouts()->min('created_at'),
                'Payouts still to send', ProjectSettlementResource::class, 'warning'],
            // Capital returns follow their due date, not an age: no oldest_at.
            ['capital_returns', fn (): int => $this->maturities->dueWithin(7)->count(), fn () => null,
                'Capital to pay back (due within 7 days)', CapitalReturnResource::class, 'danger'],
            ['kyc', fn (): int => $kyc()->count(), fn () => $kyc()->min('kyc_submitted_at') ?? $kyc()->min('updated_at'),
                'KYC waiting for review', KycReviewResource::class, 'warning'],
            ['pending_money', fn (): int => Investment::query()->pending()->count() + InvestorGroupMember::query()->pending()->count(),
                fn () => collect([Investment::query()->pending()->min('created_at'), InvestorGroupMember::query()->pending()->min('created_at')])->filter()->min(),
                'Money to confirm (investments waiting)', PendingMoney::class, 'warning'],
            ['bank_accounts', fn (): int => $banks()->count(), fn () => $banks()->min('created_at'),
                'Bank accounts to approve', InvestorResource::class, 'info'],
            ['requests', fn (): int => $requests()->count(), fn () => $requests()->min('created_at'),
                'Investor requests to answer', InvestorRequestResource::class, 'info'],
            ['support', fn (): int => $support()->count(), fn () => $support()->min('last_message_at') ?? $support()->min('created_at'),
                'Support messages to answer', SupportThreadResource::class, 'info'],
        ];

        $items = [];

        foreach ($lines as [$key, $count, $oldest, $label, $page, $tone]) {
            try {
                $n = (int) $count();
            } catch (Throwable $exception) {
                // One broken count never hides the rest of the list.
                report($exception);

                continue;
            }

            if ($n > 0) {
                $since = null;

                try {
                    $value = $oldest();
                    $since = $value ? CarbonImmutable::parse($value)->toIso8601String() : null;
                } catch (Throwable $exception) {
                    // The age is extra: a failure never hides the line.
                    report($exception);
                }

                $items[] = ['key' => $key, 'label' => __($label), 'count' => $n, 'page' => class_exists($page) ? $page : null, 'tone' => $tone, 'oldest_at' => $since];
            }
        }

        return $items;
    }
}
